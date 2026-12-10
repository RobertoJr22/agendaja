<?php

namespace Tests\Feature\Owner;

use App\Actions\CreateStay;
use App\Actions\CreateWalkInStay;
use App\Actions\ManageBooking;
use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Unit;
use App\Models\UnitType;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;
use Tests\TestCase;

/**
 * Fase D, parte 3 (docs/PLANO-NEGOCIOS.md): pagar no início, extra na devolução,
 * prolongar e reservas ao balcão por horas ou meses.
 */
class RentReturnsTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private UnitType $double;

    private Unit $room1;

    private Unit $room2;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-12-04 10:00:00'); // sexta
        Carbon::setTestNow('2026-12-04 10:00:00');

        $this->business = Business::factory()->create([
            'name' => 'Residencial Kianda', 'slug' => 'kianda', 'category' => 'residencial', 'mode' => 'quarto',
            'municipality' => 'Talatona', 'neighborhood' => 'Talatona', 'accepts_reservations' => true,
            'max_active_bookings_per_phone' => 5, 'rent_hours' => true, 'rent_days' => true, 'rent_months' => true,
            'prep_minutes' => 30,
        ]);

        $this->double = $this->business->unitTypes()->create([
            'name' => 'Quarto duplo', 'price' => 25000, 'price_hour' => 5000, 'price_month' => 500000, 'max_guests' => 2, 'position' => 1,
        ]);
        $this->room1 = $this->business->units()->create(['unit_type_id' => $this->double->id, 'name' => 'Quarto 1', 'position' => 1]);
        $this->room2 = $this->business->units()->create(['unit_type_id' => $this->double->id, 'name' => 'Quarto 2', 'position' => 2]);

        $this->actingAs($this->business->owner);
    }

    private function nights(string $in, string $out): Booking
    {
        return app(CreateStay::class)->handle(
            $this->business->fresh(), $this->double->id, CarbonImmutable::parse($in), CarbonImmutable::parse($out), 2,
            ['name' => 'Maria Kiala', 'phone' => '92345678'.random_int(0, 9), 'email' => null], true,
        );
    }

    private function walkIn(string $period, string $in, int $qty, ?string $time = null, ?int $unitId = null): Booking
    {
        return app(CreateWalkInStay::class)->handle(
            $this->business->fresh(), CarbonImmutable::parse($in), CarbonImmutable::parse($in), 2,
            ['name' => 'João Balcão', 'phone' => '92311122'.random_int(0, 9)], $unitId, $period, $qty, $time,
        );
    }

    public function test_pays_at_arrival_and_returns_with_an_extra(): void
    {
        $booking = $this->nights('2026-12-04', '2026-12-06');

        Volt::test('stays.index')
            ->call('openArrival', $booking->id)
            ->assertSet('amount', 50000)
            ->set('method', 'tpa')
            ->call('confirmArrival')
            ->assertSee('Aluguer: 50.000 Kz');

        $booking->refresh();
        $this->assertNotNull($booking->arrived_at);
        $this->assertEquals(0, $booking->rentDue());
        $this->assertEquals(50000, (float) $booking->amount_paid);

        Volt::test('stays.index')
            ->call('openCheckout', $booking->id)
            ->set('extra', 3500)
            ->set('extraNote', 'Minibar')
            ->set('method', 'cash')
            ->call('checkOut');

        $booking->refresh();
        $this->assertSame(BookingStatus::Completed, $booking->status);
        $this->assertEquals(53500, (float) $booking->amount_paid);
        $this->assertSame(['rent', 'extra'], $booking->payments->pluck('kind')->all());
        $this->assertSame('Minibar', $booking->payments->last()->label());
        $this->assertSame(PaymentMethod::Cash, $booking->payments->last()->method);
    }

    public function test_checkout_collects_what_is_still_due(): void
    {
        $booking = $this->nights('2026-12-04', '2026-12-06');
        app(ManageBooking::class)->arrive($booking);

        app(ManageBooking::class)->checkOut($booking->fresh(), PaymentMethod::Transfer);

        $booking->refresh();
        $this->assertEquals(50000, (float) $booking->amount_paid);
        $this->assertSame(['rent'], $booking->payments->pluck('kind')->all());
    }

    public function test_extend_nights_when_the_room_is_free(): void
    {
        $booking = $this->nights('2026-12-04', '2026-12-06');

        Volt::test('stays.index')
            ->call('openExtend', $booking->id)
            ->set('extQty', 2)
            ->assertSet('extAmount', 50000)
            ->call('extend')
            ->assertHasNoErrors();

        $booking->refresh();
        $this->assertSame('2026-12-08', $booking->stay_to->toDateString());
        $this->assertSame(4, (int) $booking->nights);
        $this->assertEquals(100000, (float) $booking->total_price);
        $this->assertSame(['extension'], $booking->payments->pluck('kind')->all());
        $this->assertSame('2026-12-08 12:00', $booking->ends_at->format('Y-m-d H:i'));
    }

    public function test_cannot_extend_over_the_next_guest_even_by_the_hour(): void
    {
        $booking = $this->nights('2026-12-04', '2026-12-06');
        // O Quarto 1 está alugado à hora no dia da saída, entre a saída (12:00) e a entrada (14:00).
        $this->walkIn('hour', '2026-12-06', 1, '12:30', $booking->unit_id);

        $this->expectException(ValidationException::class);
        app(ManageBooking::class)->extend($booking->fresh(), 1);
    }

    public function test_extend_hours_and_months(): void
    {
        $hourly = $this->walkIn('hour', '2026-12-04', 2, '11:00');
        app(ManageBooking::class)->extend($hourly, 1, PaymentMethod::Cash, 5000);

        $hourly->refresh();
        $this->assertSame('14:00', $hourly->ends_at->format('H:i'));
        $this->assertSame('14:30', $hourly->occupied_until->format('H:i'));
        $this->assertEquals(15000, (float) $hourly->total_price);
        $this->assertSame('3 horas', $hourly->rentAmount());

        $monthly = $this->walkIn('month', '2027-01-31', 1, unitId: $this->room2->id);
        $this->assertSame('2027-02-28', $monthly->stay_to->toDateString());

        app(ManageBooking::class)->extend($monthly, 2);
        $monthly->refresh();
        $this->assertSame('2027-04-30', $monthly->stay_to->toDateString());
        $this->assertSame(3, (int) $monthly->nights);
        $this->assertEquals(1500000, (float) $monthly->total_price);
    }

    public function test_walk_in_by_hours_and_by_months(): void
    {
        Volt::test('stays.index')
            ->call('openWalkIn')
            ->call('setWiPeriod', 'hour')
            ->set('wiIn', '2026-12-05')
            ->set('wiTime', '09:00')
            ->set('wiQty', 3)
            ->set('wiName', 'Ana Hora')
            ->set('wiPhone', '923456700')
            ->call('createWalkIn')
            ->assertHasNoErrors();

        $hourly = Booking::query()->where('rent_period', 'hour')->firstOrFail();
        $this->assertSame('2026-12-05 09:00', $hourly->starts_at->format('Y-m-d H:i'));
        $this->assertSame('12:00', $hourly->ends_at->format('H:i'));
        $this->assertEquals(15000, (float) $hourly->total_price);

        Volt::test('stays.index')
            ->call('openWalkIn')
            ->call('setWiPeriod', 'month')
            ->set('wiIn', '2026-12-10')
            ->set('wiQty', 2)
            ->set('wiName', 'Rui Mês')
            ->set('wiPhone', '923456701')
            ->call('createWalkIn')
            ->assertHasNoErrors();

        $monthly = Booking::query()->where('rent_period', 'month')->firstOrFail();
        $this->assertSame('2027-02-10', $monthly->stay_to->toDateString());
        $this->assertEquals(1000000, (float) $monthly->total_price);
    }

    public function test_returning_an_hourly_rental_early_frees_the_rest(): void
    {
        $hourly = $this->walkIn('hour', '2026-12-04', 3, '09:30');
        app(ManageBooking::class)->arrive($hourly);
        app(ManageBooking::class)->checkOut($hourly->fresh(), PaymentMethod::Cash);

        $hourly->refresh();
        $this->assertSame('10:00', $hourly->ends_at->format('H:i'));
        $this->assertSame('10:30', $hourly->occupied_until->format('H:i'));
        $this->assertEquals(15000, (float) $hourly->amount_paid);

        $next = $this->walkIn('hour', '2026-12-04', 1, '10:30', $hourly->unit_id);
        $this->assertSame($hourly->unit_id, $next->unit_id);
    }
}
