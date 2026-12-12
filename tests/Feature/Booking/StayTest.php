<?php

namespace Tests\Feature\Booking;

use App\Actions\CreateStay;
use App\Actions\ManageBooking;
use App\Models\Booking;
use App\Models\Business;
use App\Models\UnitType;
use App\Models\User;
use App\Services\StayAvailability;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;
use Tests\TestCase;

/** Fase C (docs/PLANO-NEGOCIOS.md): o cliente reserva datas na página do negócio. */
class StayTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private UnitType $double;

    private UnitType $suite;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-12-04 10:00:00'); // sexta
        Carbon::setTestNow('2026-12-04 10:00:00');

        $this->business = Business::factory()->create([
            'name' => 'Residencial Kianda', 'slug' => 'kianda', 'category' => 'residencial', 'mode' => 'quarto',
            'municipality' => 'Talatona', 'neighborhood' => 'Talatona', 'whatsapp' => '923111222',
            'max_active_bookings_per_phone' => 5,
        ]);

        $this->double = $this->business->unitTypes()->create(['name' => 'Quarto duplo', 'price' => 25000, 'max_guests' => 2, 'amenities' => ['Wi-Fi'], 'position' => 1]);
        $this->suite = $this->business->unitTypes()->create(['name' => 'Suite', 'price' => 40000, 'max_guests' => 4, 'position' => 2]);

        foreach (['Quarto 1', 'Quarto 2'] as $name) {
            $this->business->units()->create(['unit_type_id' => $this->double->id, 'name' => $name]);
        }
        $this->business->units()->create(['unit_type_id' => $this->suite->id, 'name' => 'Suite 1']);
    }

    private function stay(int $typeId, string $in, string $out, int $guests = 2, string $phone = '923456789'): Booking
    {
        return app(CreateStay::class)->handle(
            $this->business->fresh(), $typeId, CarbonImmutable::parse($in), CarbonImmutable::parse($out), $guests,
            ['name' => 'Maria', 'phone' => $phone, 'email' => null], true,
        );
    }

    private function free(UnitType $type, string $in, string $out): int
    {
        $availability = new StayAvailability($this->business->fresh());
        [$from, $to] = $availability->range(CarbonImmutable::parse($in), CarbonImmutable::parse($out));

        return $availability->freeUnits($type, $from, $to)->count();
    }

    public function test_a_room_is_taken_only_on_its_nights(): void
    {
        $booking = $this->stay($this->double->id, '2026-12-10', '2026-12-13');

        $this->assertSame(3, $booking->nights);
        $this->assertEquals(75000, (float) $booking->total_price);
        $this->assertSame('2026-12-10 14:00', $booking->starts_at->format('Y-m-d H:i'));
        $this->assertSame('2026-12-13 12:00', $booking->ends_at->format('Y-m-d H:i'));
        $this->assertNull($booking->staff_member_id);

        $this->assertSame(1, $this->free($this->double, '2026-12-12', '2026-12-14')); // a noite de 12 ocupa um
        $this->assertSame(2, $this->free($this->double, '2026-12-13', '2026-12-15')); // sai a 13, outro entra a 13
        $this->assertSame(2, $this->free($this->double, '2026-12-08', '2026-12-10'));

        // Os dois quartos duplos ocupados: o terceiro pedido falha.
        $this->stay($this->double->id, '2026-12-11', '2026-12-12', phone: '923000001');

        $this->expectException(ValidationException::class);
        $this->stay($this->double->id, '2026-12-11', '2026-12-12', phone: '923000002');
    }

    public function test_blocked_dates_guests_and_minimum_nights(): void
    {
        $suite = $this->business->units()->where('name', 'Suite 1')->sole();
        $this->business->unitBlocks()->create(['unit_id' => $suite->id, 'starts_on' => '2026-12-20', 'ends_on' => '2026-12-21']);

        $this->assertSame(0, $this->free($this->suite, '2026-12-21', '2026-12-23'));
        $this->assertSame(1, $this->free($this->suite, '2026-12-22', '2026-12-24'));

        try {
            $this->stay($this->double->id, '2026-12-10', '2026-12-11', guests: 3);
            $this->fail('3 pessoas não cabem no quarto duplo.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('guests', $e->errors());
        }

        $this->business->update(['min_nights' => 2]);

        try {
            $this->stay($this->double->id, '2026-12-10', '2026-12-11');
            $this->fail('O mínimo é 2 noites.');
        } catch (ValidationException $e) {
            $this->assertSame('O mínimo é 2 noites.', $e->errors()['dates'][0]);
        }
    }

    public function test_car_rental_counts_the_last_day(): void
    {
        $this->business->update(['category' => 'rent-a-car', 'checkin_time' => '08:00', 'checkout_time' => '18:00']);

        $booking = $this->stay($this->suite->id, '2026-12-10', '2026-12-10', guests: 4); // um dia

        $this->assertSame(1, $booking->nights);
        $this->assertSame('2026-12-11', $booking->stay_to->toDateString());
        $this->assertSame('2026-12-10 18:00', $booking->ends_at->format('Y-m-d H:i'));
        $this->assertSame('Suite · 1 dia · 4 pessoas', $booking->summary());
    }

    public function test_customer_cancels_until_the_deadline_and_cannot_reschedule(): void
    {
        $this->business->update(['stay_cancel_days' => 2]);
        $booking = $this->stay($this->double->id, '2026-12-10', '2026-12-12');
        $manage = app(ManageBooking::class);

        $this->assertTrue($booking->cannotReschedule());
        $this->assertTrue($manage->customerCanChange($booking));

        Carbon::setTestNow('2026-12-08 00:01');
        $this->assertFalse($manage->customerCanChange($booking->fresh()));
    }

    public function test_public_page_full_flow(): void
    {
        $client = User::factory()->client()->create(['name' => 'Joana Mateus', 'phone' => '923777888']);
        $this->actingAs($client);

        $page = Volt::test('booking.create', ['business' => $this->business->fresh()])
            ->assertSee('Quantas pessoas?')
            ->set('stayIn', '2026-12-10')
            ->set('stayOut', '2026-12-12')
            ->call('setGuests', 3)
            ->call('goToSchedule')
            ->assertSet('step', 2)
            ->assertSee('Suite')
            ->assertDontSee('Quarto duplo') // não leva 3 pessoas
            ->assertSee('80.000');

        $page->call('selectUnitType', $this->suite->id)
            ->call('goToDetails')
            ->assertSet('step', 3)
            ->assertSee('Entrada a partir das 14:00')
            ->set('accept', true)
            ->call('confirm')
            ->assertHasNoErrors();

        $booking = $this->business->bookings()->sole();
        $this->assertTrue($booking->isStay());
        $this->assertSame(3, $booking->guests);
        $this->assertSame($client->id, $booking->user_id);

        auth()->logout(); // com sessão, o cliente vai para «Marcações»; aqui vê-se a página pelo link
        $this->get(route('booking.show', $booking->manage_token))
            ->assertOk()
            ->assertSee('Suite · 2 noites · 3 pessoas')
            ->assertSee('Cancelar reserva')
            ->assertDontSee('Remarcar');
    }

    public function test_page_shows_contacts_when_stays_are_off(): void
    {
        $this->business->update(['accepts_reservations' => false]);

        Volt::test('booking.create', ['business' => $this->business->fresh()])
            ->assertDontSee('Quantas pessoas?')
            ->assertSee('wa.me', false);
    }
}
