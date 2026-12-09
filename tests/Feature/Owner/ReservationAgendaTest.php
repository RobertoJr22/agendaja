<?php

namespace Tests\Feature\Owner;

use App\Actions\CreateReservation;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Spot;
use App\Models\User;
use App\Models\Zone;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Volt\Volt;
use Tests\TestCase;

/** Fase B, parte 3 (docs/PLANO-NEGOCIOS.md): as reservas na agenda do dono. */
class ReservationAgendaTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private Zone $hall;

    private Spot $small;

    private Spot $big;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-12-04 10:00:00'); // sexta
        Carbon::setTestNow('2026-12-04 10:00:00');

        $this->business = Business::factory()->create([
            'name' => 'Restaurante Muxima', 'slug' => 'muxima', 'category' => 'restaurante', 'mode' => 'mesa',
            'municipality' => 'Belas', 'neighborhood' => 'Morro Bento',
        ]);
        $this->business->createDefaultSchedule(); // todos os dias 11:00–22:00

        $this->hall = $this->business->zones()->create(['name' => 'Sala principal', 'position' => 1]);
        $this->small = $this->business->spots()->create(['zone_id' => $this->hall->id, 'name' => 'Mesa 1', 'max_seats' => 2, 'position' => 1]);
        $this->big = $this->business->spots()->create(['zone_id' => $this->hall->id, 'name' => 'Mesa 2', 'max_seats' => 6, 'position' => 2]);

        $this->actingAs($this->business->owner);
    }

    private function reserve(int $people, string $at): Booking
    {
        return app(CreateReservation::class)->handle(
            $this->business->fresh(), $people, CarbonImmutable::parse($at),
            ['name' => 'Maria Kiala', 'phone' => '923456789', 'email' => null], true, null,
            User::factory()->create(['account_type' => 'client']),
        );
    }

    public function test_agenda_shows_party_table_and_zone(): void
    {
        $this->reserve(4, '2026-12-05 20:00');

        $this->get(route('reservations.index', ['dia' => '2026-12-05']))
            ->assertOk()
            ->assertSee('Maria Kiala')
            ->assertSee('4 pessoas')
            ->assertSee('Mesa 2')
            ->assertSee('Sala principal');

        // A agenda de serviços não é para este modelo.
        $this->get(route('bookings.index'))->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertOk()->assertSee('Reservas hoje')->assertSee('Próximas reservas');
    }

    public function test_arrive_finish_and_no_show(): void
    {
        $booking = $this->reserve(2, '2026-12-04 12:00');

        Carbon::setTestNow('2026-12-04 12:20');
        CarbonImmutable::setTestNow('2026-12-04 12:20');

        $page = Volt::test('reservations.index')->call('arrive', $booking->id);
        $booking->refresh();
        $this->assertNotNull($booking->arrived_at);
        $this->assertEquals(0, (float) $booking->late_fee); // reserva: sem multa por atraso

        Carbon::setTestNow('2026-12-04 13:30');
        CarbonImmutable::setTestNow('2026-12-04 13:30');
        $page->call('finish', $booking->id);
        $booking->refresh();
        $this->assertSame(BookingStatus::Completed, $booking->status);
        $this->assertSame('13:30', $booking->occupied_until->format('H:i')); // a mesa fica livre mais cedo

        // Falta: só depois da tolerância.
        $late = $this->reserve(2, '2026-12-04 19:00');
        Carbon::setTestNow('2026-12-04 19:40');
        CarbonImmutable::setTestNow('2026-12-04 19:40');
        Volt::test('reservations.index')->call('noShow', $late->id);
        $this->assertSame(BookingStatus::NoShow, $late->fresh()->status);
        $this->assertSame(1, $late->customer->fresh()->no_show_count);
    }

    public function test_walk_in_reservation_and_change_table(): void
    {
        Volt::test('reservations.index')
            ->call('openWalkIn')
            ->set('wiParty', 2)->set('wiDate', '2026-12-05')->set('wiTime', '21:30') // fora das regras online (acaba às 23:30)
            ->set('wiName', 'João Balcão')->set('wiPhone', '923000111')
            ->call('createWalkIn')
            ->assertHasNoErrors();

        $booking = $this->business->bookings()->firstOrFail();
        $this->assertTrue($booking->is_walk_in);
        $this->assertSame(2, $booking->party_size);
        $this->assertSame($this->small->id, $booking->spot_id); // a mais pequena onde cabem
        $this->assertNull($booking->staff_member_id);

        // A mesa pequena já está ocupada a essa hora.
        Volt::test('reservations.index')
            ->set('wiParty', 2)->set('wiDate', '2026-12-05')->set('wiTime', '22:00')
            ->set('wiSpot', (string) $this->small->id)
            ->set('wiName', 'Ana')->set('wiPhone', '923000222')
            ->call('createWalkIn')
            ->assertHasErrors('wiSpot');

        // Mudar para a mesa grande.
        Volt::test('reservations.index', ['date' => '2026-12-05'])
            ->call('openMove', $booking->id)
            ->call('moveTo', $this->big->id)
            ->assertHasNoErrors();
        $this->assertSame($this->big->id, $booking->fresh()->spot_id);
    }

    public function test_owner_cannot_touch_another_business_reservations(): void
    {
        $booking = $this->reserve(2, '2026-12-05 20:00');

        $this->actingAs(Business::factory()->create(['category' => 'restaurante', 'mode' => 'mesa'])->owner);

        Volt::test('reservations.index')->call('arrive', $booking->id)->assertStatus(404);
        $this->assertNull($booking->fresh()->arrived_at);
    }

    public function test_restaurant_with_tables_is_listed_and_bookable(): void
    {
        $this->assertTrue($this->business->fresh()->isListed());
        $this->assertTrue(Business::query()->listed()->takingBookings()->whereKey($this->business->id)->exists());

        $this->business->update(['accepts_reservations' => false]);
        $this->assertTrue(Business::query()->listed()->whereKey($this->business->id)->exists());
        $this->assertFalse(Business::query()->takingBookings()->whereKey($this->business->id)->exists());
    }
}
