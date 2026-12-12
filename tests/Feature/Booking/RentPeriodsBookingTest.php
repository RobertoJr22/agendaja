<?php

namespace Tests\Feature\Booking;

use App\Actions\CreateStay;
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

/** Fase D, parte 2 (docs/PLANO-NEGOCIOS.md): o cliente aluga por horas, dias ou meses. */
class RentPeriodsBookingTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private UnitType $car;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-12-04 10:00:00'); // sexta
        Carbon::setTestNow('2026-12-04 10:00:00');

        $this->business = Business::factory()->create([
            'name' => 'Kianda Rent', 'slug' => 'kianda-rent', 'category' => 'rent-a-car', 'mode' => 'quarto',
            'accepts_reservations' => true, 'max_active_bookings_per_phone' => 10,
            'rent_hours' => true, 'rent_days' => true, 'rent_months' => true, 'min_hours' => 2, 'prep_minutes' => 30,
            'checkin_time' => '08:00', 'checkout_time' => '18:00',
        ]);
        $this->business->workingHours()->delete();
        foreach (range(0, 6) as $day) {
            $this->business->workingHours()->create(['weekday' => $day, 'opens_at' => '08:00', 'closes_at' => '18:00']);
        }

        $this->car = $this->business->unitTypes()->create(['name' => 'Toyota Hilux', 'price_hour' => 5000, 'price' => 40000, 'price_month' => 900000, 'max_guests' => 5]);
        $this->business->units()->create(['unit_type_id' => $this->car->id, 'name' => 'Hilux 1']);
    }

    private function rent(string $period, string $in, int $qty = 0, ?string $time = null, ?string $out = null): Booking
    {
        return app(CreateStay::class)->handle(
            $this->business->fresh(), $this->car->id, CarbonImmutable::parse($in), CarbonImmutable::parse($out ?? $in), 2,
            ['name' => 'Maria', 'phone' => '923456789', 'email' => null], true, null, $period, $qty, $time,
        );
    }

    private function fails(callable $fn, string $key = 'dates'): void
    {
        try {
            $fn();
            $this->fail('Devia ter falhado.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($key, $e->errors());
        }
    }

    public function test_rent_by_hours_with_preparation_time(): void
    {
        $booking = $this->rent('hour', '2026-12-10', 3, '10:00');

        $this->assertSame('hour', $booking->rentPeriod());
        $this->assertSame(3, $booking->nights);
        $this->assertEquals(15000, (float) $booking->total_price);
        $this->assertSame('2026-12-10 13:00', $booking->ends_at->format('Y-m-d H:i'));
        $this->assertSame('2026-12-10 13:30', $booking->occupied_until->format('Y-m-d H:i'));
        $this->assertSame('Toyota Hilux · 3 horas · 2 pessoas', $booking->summary());
        $this->assertStringContainsString('10:00 – 13:00', $booking->timeLine());

        // 13:00 ainda é tempo de preparação; 13:30 já serve.
        $this->fails(fn () => $this->rent('hour', '2026-12-10', 2, '13:00'), 'unitType');
        $this->assertSame('13:30', $this->rent('hour', '2026-12-10', 2, '13:30')->starts_at->format('H:i'));

        // E nesse dia já não se aluga por dia.
        $this->fails(fn () => $this->rent('day', '2026-12-10', out: '2026-12-10'), 'unitType');
    }

    public function test_hours_follow_the_schedule_and_the_minimum(): void
    {
        $availability = new StayAvailability($this->business->fresh());
        $starts = $availability->hourStarts(CarbonImmutable::parse('2026-12-10'), 3);
        $this->assertSame('08:00', $starts[0]);
        $this->assertSame('15:00', end($starts)); // acaba às 18:00, quando fecha
        $this->assertNotContains('15:30', $starts);

        $this->fails(fn () => $this->rent('hour', '2026-12-10', 1, '10:00')); // mínimo 2 horas
        $this->fails(fn () => $this->rent('hour', '2026-12-10', 3, '16:00')); // passa da hora de fecho
        $this->fails(fn () => $this->rent('hour', '2026-12-04', 2, '09:00')); // já passou
    }

    public function test_hours_and_nights_share_a_room_by_the_clock(): void
    {
        $hotel = Business::factory()->create(['category' => 'hotel', 'mode' => 'quarto', 'accepts_reservations' => true,
            'rent_hours' => true, 'checkin_time' => '14:00', 'checkout_time' => '12:00', 'max_active_bookings_per_phone' => 10]);
        $hotel->workingHours()->delete();
        foreach (range(0, 6) as $day) {
            $hotel->workingHours()->create(['weekday' => $day, 'opens_at' => '08:00', 'closes_at' => '22:00']);
        }
        $room = $hotel->unitTypes()->create(['name' => 'Duplo', 'price' => 25000, 'price_hour' => 4000, 'max_guests' => 2]);
        $hotel->units()->create(['unit_type_id' => $room->id, 'name' => 'Quarto 1']);

        $book = fn (string $period, string $in, int $qty = 0, ?string $time = null, ?string $out = null) => app(CreateStay::class)->handle(
            $hotel->fresh(), $room->id, CarbonImmutable::parse($in), CarbonImmutable::parse($out ?? $in), 2,
            ['name' => 'Ana', 'phone' => '924'.random_int(100000, 999999), 'email' => null], true, null, $period, $qty, $time);

        $book('day', '2026-12-10', out: '2026-12-11'); // noite de 10 para 11: 14:00 → 12:00

        $book('hour', '2026-12-10', 3, '09:00');                                  // de manhã, antes da entrada: serve
        $this->fails(fn () => $book('hour', '2026-12-10', 2, '13:00'), 'unitType'); // já é a hora da entrada
        $this->fails(fn () => $book('hour', '2026-12-11', 2, '10:00'), 'unitType'); // o hóspede ainda não saiu
        $book('hour', '2026-12-11', 2, '12:00');                                  // depois da saída: serve
    }

    public function test_rent_by_months_uses_calendar_months(): void
    {
        $booking = $this->rent('month', '2026-12-10', 3);

        $this->assertSame('month', $booking->rentPeriod());
        $this->assertSame('2027-03-10', $booking->stay_to->toDateString());
        $this->assertEquals(2700000, (float) $booking->total_price);
        $this->assertSame('Toyota Hilux · 3 meses · 2 pessoas', $booking->summary());

        $this->fails(fn () => $this->rent('day', '2027-01-05', out: '2027-01-06'), 'unitType');
        $this->fails(fn () => $this->rent('hour', '2027-02-01', 2, '10:00'), 'unitType');
        $this->assertSame('2027-03-10', $this->rent('day', '2027-03-10', out: '2027-03-11')->stay_from->toDateString());

        $this->fails(fn () => $this->rent('month', '2027-06-01', 7)); // mais de 6 meses: falar com o negócio

        $quote = (new StayAvailability($this->business->fresh()))->quote('month', CarbonImmutable::parse('2027-01-31'), qty: 1);
        $this->assertSame('2027-02-28', $quote['to']->toDateString()); // fevereiro não tem dia 31
    }

    public function test_only_periods_the_owner_turned_on(): void
    {
        $this->business->update(['rent_hours' => false]);
        $this->fails(fn () => $this->rent('hour', '2026-12-10', 2, '10:00'));

        // Um tipo sem preço por mês não se aluga por mês.
        $this->car->update(['price_month' => null]);
        $this->fails(fn () => $this->rent('month', '2026-12-10', 1), 'unitType');
    }

    public function test_public_page_rent_by_hours(): void
    {
        $client = User::factory()->client()->create(['name' => 'Joana', 'phone' => '923777888']);
        $this->actingAs($client);

        $page = Volt::test('booking.create', ['business' => $this->business->fresh()])
            ->assertSee('Por horas')->assertSee('Por dias')->assertSee('Por meses')
            ->assertSet('rentPeriod', 'day')
            ->call('setPeriod', 'hour')
            ->assertSet('rentQty', 2)
            ->set('stayIn', '2026-12-10')
            ->assertSee('15:30')
            ->call('setQty', 3)
            ->assertDontSee('15:30')
            ->call('setTime', '09:00')
            ->call('goToSchedule')
            ->assertSet('step', 2)
            ->assertSee('Toyota Hilux')
            ->assertSee('15.000');

        $page->call('selectUnitType', $this->car->id)
            ->call('goToDetails')
            ->assertSet('step', 3)
            ->assertSee('Chegue à hora marcada')
            ->set('accept', true)
            ->call('confirm')
            ->assertHasNoErrors();

        $booking = $this->business->bookings()->sole();
        $this->assertSame('hour', $booking->rentPeriod());
        $this->assertSame('2026-12-10 09:00', $booking->starts_at->format('Y-m-d H:i'));

        auth()->logout(); // com sessão, o cliente vai para «Marcações»; aqui vê-se a página pelo link
        $this->get(route('booking.show', $booking->manage_token))->assertOk()->assertSee('Toyota Hilux · 3 horas · 2 pessoas');
    }

    public function test_public_page_rent_by_months_and_contact_for_longer(): void
    {
        $client = User::factory()->client()->create(['name' => 'Joana', 'phone' => '923777888']);
        $this->actingAs($client);
        $this->business->update(['whatsapp' => '923111222']);

        $page = Volt::test('booking.create', ['business' => $this->business->fresh()])
            ->call('setPeriod', 'month')
            ->set('stayIn', '2026-12-15')
            ->call('setQty', 6)
            ->assertSee('Para mais de 6 meses')
            ->call('setQty', 9)
            ->assertSet('rentQty', 6)
            ->call('setQty', 2)
            ->call('goToSchedule')
            ->assertSee('1.800.000');

        $page->call('selectUnitType', $this->car->id)->call('goToDetails')->set('accept', true)->call('confirm')->assertHasNoErrors();

        $booking = $this->business->bookings()->sole();
        $this->assertSame('2027-02-15', $booking->stay_to->toDateString());
    }

    public function test_explore_shows_the_price_of_the_first_period(): void
    {
        $this->business->update(['municipality' => 'Talatona', 'neighborhood' => 'Talatona', 'rent_days' => false]);

        $this->get(route('explore'))->assertOk()->assertSee('Kianda Rent')->assertSee('5.000 Kz')->assertSee('por hora');
    }
}
