<?php

namespace Tests\Feature;

use App\Actions\CreateBooking;
use App\Actions\CreateReservation;
use App\Actions\CreateStay;
use App\Actions\HandleDeposit;
use App\Actions\ManageBooking;
use App\Enums\BookingStatus;
use App\Enums\Party;
use App\Enums\PaymentMethod;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Service;
use App\Notifications\BookingConfirmed;
use App\Notifications\DepositNotice;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use Tests\TestCase;

/** Sinal para confirmar, com comprovativo (App\Actions\HandleDeposit). */
class DepositTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private Service $haircut;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-12-04 10:00:00'); // sexta
        Carbon::setTestNow('2026-12-04 10:00:00');
        Storage::fake('local');
        Notification::fake();

        $this->business = Business::factory()->create([
            'deposit_enabled' => true, 'deposit_type' => 'percent', 'deposit_value' => 20, 'deposit_hours' => 2,
            'pay_holder' => 'Barbearia Estilo', 'pay_express' => '923000111', 'pay_iban' => 'AO06000000000000000000000',
            'cancel_deadline_minutes' => 120, 'max_active_bookings_per_phone' => 5,
        ]);
        $this->business->workingHours()->create(['weekday' => 1, 'opens_at' => '08:00', 'closes_at' => '17:00']);
        $this->haircut = Service::factory()->for($this->business)->create(['name' => 'Corte', 'duration_minutes' => 30, 'price' => 5000]);
    }

    private function book(string $at = '2026-12-07 09:00'): Booking
    {
        return (new CreateBooking)->handle(
            $this->business->fresh(), [$this->haircut->id], CarbonImmutable::parse($at),
            ['name' => 'João', 'phone' => '923111222', 'email' => 'joao@exemplo.test'], true,
        );
    }

    public function test_online_booking_asks_for_the_deposit(): void
    {
        $booking = $this->book();

        $this->assertSame('awaiting', $booking->deposit_status);
        $this->assertEquals(1000, (float) $booking->deposit_amount); // 20% de 5.000 Kz
        $this->assertSame('2026-12-04 12:00', $booking->deposit_due_at->format('Y-m-d H:i'));
        $this->assertSame(BookingStatus::Confirmed, $booking->status); // a vaga fica guardada

        Notification::assertSentTo($booking->customer, BookingConfirmed::class, fn ($n) => str_contains($n->toText($booking->customer), 'sinal de 1.000'));

        // O cliente vê a regra antes de marcar.
        $this->assertStringContainsString('Sinal de 1.000', collect($this->business->fresh()->publicRules(5000))->pluck('text')->implode(' '));
    }

    public function test_no_deposit_without_payment_details_or_when_off(): void
    {
        $this->business->update(['pay_iban' => null, 'pay_express' => null]);
        $this->assertNull($this->book()->deposit_status);

        $this->business->update(['pay_express' => '923000111', 'deposit_enabled' => false]);
        $this->assertNull($this->book('2026-12-07 10:00')->deposit_status);
    }

    public function test_deadline_never_passes_the_booking_time(): void
    {
        $this->business->update(['deposit_hours' => 24, 'min_notice_minutes' => 0]);
        $this->business->workingHours()->create(['weekday' => 5, 'opens_at' => '08:00', 'closes_at' => '17:00']);

        $booking = $this->book('2026-12-04 14:00');

        $this->assertSame('2026-12-04 14:00', $booking->deposit_due_at->format('Y-m-d H:i'));
    }

    public function test_customer_sends_proof_and_owner_confirms(): void
    {
        $booking = $this->book();

        Volt::test('booking.show', ['token' => $booking->manage_token])
            ->assertSee('Falta pagar o sinal')
            ->assertSee('923 000 111')
            ->set('depositProof', UploadedFile::fake()->create('comprovativo.pdf', 100, 'application/pdf'))
            ->call('sendDepositProof')
            ->assertHasNoErrors()
            ->assertSee('Comprovativo enviado');

        $booking->refresh();
        $this->assertSame('sent', $booking->deposit_status);
        Storage::disk('local')->assertExists($booking->deposit_proof_path);
        Notification::assertSentTo($this->business->owner, DepositNotice::class, fn ($n) => $n->event === 'sent');

        // O comprovativo só abre com o link assinado.
        $this->get(route('deposit.proof', $booking))->assertForbidden();
        $this->get($booking->depositProofUrl())->assertOk();

        $this->actingAs($this->business->owner);
        Volt::test('deposits.pending')
            ->assertSee('Enviou o comprovativo')
            ->call('accept', $booking->id)
            ->assertDispatched('deposit-changed')
            ->assertDontSee('Enviou o comprovativo');

        $booking->refresh();
        $this->assertSame('received', $booking->deposit_status);
        $this->assertEquals(4000, $booking->leftToPay());
        Notification::assertSentTo($booking->customer, DepositNotice::class, fn ($n) => $n->event === 'received');

        // No fim, paga só o resto; o total recebido inclui o sinal.
        app(ManageBooking::class)->complete($booking, PaymentMethod::Cash, 4000);
        $this->assertEquals(5000, (float) $booking->fresh()->amount_paid);
    }

    public function test_without_proof_in_time_the_booking_is_cancelled_and_the_slot_freed(): void
    {
        $booking = $this->book();

        $this->travelTo(now()->addHour());
        $this->artisan('bookings:expire-deposits')->assertSuccessful();
        $this->assertSame(BookingStatus::Confirmed, $booking->fresh()->status);

        $this->travelTo(now()->addHours(2));
        $this->artisan('bookings:expire-deposits')->expectsOutputToContain('1')->assertSuccessful();

        $booking->refresh();
        $this->assertSame(BookingStatus::Cancelled, $booking->status);
        $this->assertSame('expired', $booking->deposit_status);
        Notification::assertSentTo($booking->customer, DepositNotice::class, fn ($n) => $n->event === 'expired');

        // A vaga ficou livre: outra pessoa já marca a essa hora.
        $this->assertNotNull($this->book()->id);
    }

    public function test_proof_sent_is_not_expired_and_owner_can_reject(): void
    {
        $booking = $this->book();
        app(HandleDeposit::class)->sendProof($booking, UploadedFile::fake()->image('talao.jpg'));

        $this->travelTo(now()->addHours(5));
        $this->artisan('bookings:expire-deposits');
        $this->assertSame(BookingStatus::Confirmed, $booking->fresh()->status);

        app(HandleDeposit::class)->reject($booking->fresh());

        $booking->refresh();
        $this->assertSame(BookingStatus::Cancelled, $booking->status);
        $this->assertSame('rejected', $booking->deposit_status);
        Notification::assertSentTo($booking->customer, DepositNotice::class, fn ($n) => $n->event === 'rejected');
    }

    public function test_cancelling_in_time_means_refund_and_no_show_means_kept(): void
    {
        $deposits = app(HandleDeposit::class);
        $manage = app(ManageBooking::class);

        // Cancelou dentro do prazo, depois de pagar: o negócio devolve.
        $booking = $this->book();
        $deposits->accept($booking);
        $manage->cancelByCustomer($booking->fresh());
        $this->assertSame('to_refund', $booking->fresh()->deposit_status);

        Volt::test('booking.show', ['token' => $booking->manage_token])
            ->set('refundTo', '923 555 666')
            ->call('saveRefundTo')
            ->assertSee('923 555 666');
        Notification::assertSentTo($this->business->owner, DepositNotice::class, fn ($n) => $n->event === 'refund_to');

        $deposits->refunded($booking->fresh());
        $this->assertSame('refunded', $booking->fresh()->deposit_status);

        // Cancelou antes de pagar: não há nada a devolver.
        $unpaid = $this->book('2026-12-07 10:00');
        $manage->cancelByCustomer($unpaid);
        $this->assertSame('void', $unpaid->fresh()->deposit_status);

        // Faltou: o negócio fica com o sinal.
        $missed = $this->book('2026-12-07 11:00');
        $deposits->accept($missed);
        $this->travelTo('2026-12-07 12:00');
        $manage->markNoShow($missed->fresh());
        $this->assertSame('kept', $missed->fresh()->deposit_status);

        // O dono cancela: devolve sempre.
        $this->travelTo('2026-12-04 10:00');
        $byOwner = $this->book('2026-12-07 12:00');
        $deposits->accept($byOwner);
        $manage->cancelByOwner($byOwner->fresh());
        $this->assertSame('to_refund', $byOwner->fresh()->deposit_status);
        $this->assertSame(Party::Owner, $byOwner->fresh()->cancelled_by);
    }

    public function test_table_reservation_uses_a_fixed_deposit(): void
    {
        $restaurant = Business::factory()->create([
            'category' => 'restaurante', 'mode' => 'mesa', 'reservation_minutes' => 120, 'reservation_step_minutes' => 30, 'max_party_online' => 10,
            'deposit_enabled' => true, 'deposit_type' => 'fixed', 'deposit_value' => 5000, 'pay_holder' => 'Muxima', 'pay_express' => '923000222',
        ]);
        $restaurant->createDefaultSchedule();
        $zone = $restaurant->zones()->create(['name' => 'Sala', 'position' => 1]);
        $restaurant->spots()->create(['zone_id' => $zone->id, 'name' => 'Mesa 1', 'max_seats' => 4, 'position' => 1]);

        $booking = app(CreateReservation::class)->handle($restaurant->fresh(), 4, CarbonImmutable::parse('2026-12-05 20:00'), ['name' => 'Maria', 'phone' => '923456789', 'email' => null], true);

        $this->assertEquals(5000, (float) $booking->deposit_amount);
        $this->assertSame('awaiting', $booking->deposit_status);
    }

    public function test_stay_deposit_counts_towards_the_rent(): void
    {
        $hotel = Business::factory()->create([
            'category' => 'rent-a-car', 'mode' => 'quarto', 'accepts_reservations' => true, 'rent_days' => true,
            'checkin_time' => '08:00', 'checkout_time' => '18:00',
            'deposit_enabled' => true, 'deposit_type' => 'percent', 'deposit_value' => 50, 'pay_holder' => 'Kianda', 'pay_iban' => 'AO06000000000000000000001',
        ]);
        $hotel->workingHours()->delete();
        foreach (range(0, 6) as $day) {
            $hotel->workingHours()->create(['weekday' => $day, 'opens_at' => '08:00', 'closes_at' => '18:00']);
        }
        $car = $hotel->unitTypes()->create(['name' => 'Hilux', 'price' => 40000, 'max_guests' => 5]);
        $hotel->units()->create(['unit_type_id' => $car->id, 'name' => 'Hilux 1']);

        $booking = app(CreateStay::class)->handle(
            $hotel->fresh(), $car->id, CarbonImmutable::parse('2026-12-10'), CarbonImmutable::parse('2026-12-12'), 2,
            ['name' => 'Maria', 'phone' => '923456789', 'email' => null], true, null, 'day', 2,
        );

        $half = (float) $booking->total_price / 2;
        $this->assertGreaterThan(0, $half);
        $this->assertEquals($half, (float) $booking->deposit_amount); // 50% do aluguer

        app(HandleDeposit::class)->accept($booking);
        $this->assertEquals($half, $booking->fresh()->rentDue());
        $this->assertSame('Sinal', $booking->fresh()->payments->first()->label());
    }

    public function test_owner_settings_validate_payment_details(): void
    {
        $this->actingAs($this->business->owner);

        Volt::test('business.deposit')
            ->set('on', true)->set('holder', 'Barbearia')->set('iban', '')->set('express', '')
            ->call('save')->assertHasErrors('iban');

        Volt::test('business.deposit')
            ->set('on', true)->set('holder', 'Barbearia')->set('iban', 'AO06 1234')->call('save')->assertHasErrors('iban');

        Volt::test('business.deposit')
            ->set('on', true)->set('type', 'fixed')->set('value', 2500)->set('hours', 6)->set('holder', 'Barbearia')
            ->set('iban', 'AO06 0040 0000 1234 5678 9012 3')->set('express', '923 000 999')
            ->call('save')->assertHasNoErrors();

        $b = $this->business->fresh();
        $this->assertSame('AO06004000001234567890123', $b->pay_iban);
        $this->assertSame('923000999', $b->pay_express);
        $this->assertEquals(2500, $b->depositFor(8000));
        $this->assertEquals(2500, $b->depositFor(0));
        $this->assertSame(6, $b->deposit_hours);
    }
}
