<?php

namespace Tests\Feature\Owner;

use App\Actions\CreateStay;
use App\Actions\CreateWalkInStay;
use App\Actions\ManageBooking;
use App\Enums\BookingStatus;
use App\Enums\BusinessCategory;
use App\Enums\BusinessMode;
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

/** Fase C, parte 3 (docs/PLANO-NEGOCIOS.md): as estadias na agenda do dono. */
class StayAgendaTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private UnitType $double;

    private UnitType $suite;

    private Unit $room1;

    private Unit $room2;

    private Unit $suite1;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-12-04 10:00:00'); // sexta
        Carbon::setTestNow('2026-12-04 10:00:00');

        $this->business = Business::factory()->create([
            'name' => 'Residencial Kianda', 'slug' => 'kianda', 'category' => 'residencial', 'mode' => 'quarto',
            'municipality' => 'Talatona', 'neighborhood' => 'Talatona', 'accepts_reservations' => true,
            'max_active_bookings_per_phone' => 5,
        ]);

        $this->double = $this->business->unitTypes()->create(['name' => 'Quarto duplo', 'price' => 25000, 'max_guests' => 2, 'position' => 1]);
        $this->suite = $this->business->unitTypes()->create(['name' => 'Suite', 'price' => 40000, 'max_guests' => 4, 'position' => 2]);
        $this->room1 = $this->business->units()->create(['unit_type_id' => $this->double->id, 'name' => 'Quarto 1', 'position' => 1]);
        $this->room2 = $this->business->units()->create(['unit_type_id' => $this->double->id, 'name' => 'Quarto 2', 'position' => 2]);
        $this->suite1 = $this->business->units()->create(['unit_type_id' => $this->suite->id, 'name' => 'Suite 1', 'position' => 1]);

        $this->actingAs($this->business->owner);
    }

    /** Estadias que começaram antes de hoje são criadas "no passado". */
    private function stay(string $in, string $out, ?UnitType $type = null): Booking
    {
        $now = CarbonImmutable::now();
        $travel = $in < $now->toDateString();

        if ($travel) {
            CarbonImmutable::setTestNow($in.' 08:00:00');
            Carbon::setTestNow($in.' 08:00:00');
        }

        $booking = app(CreateStay::class)->handle(
            $this->business->fresh(), ($type ?? $this->double)->id, CarbonImmutable::parse($in), CarbonImmutable::parse($out), 2,
            ['name' => 'Maria Kiala', 'phone' => '92345678'.random_int(0, 9), 'email' => null], true,
        );

        if ($travel) {
            CarbonImmutable::setTestNow($now);
            Carbon::setTestNow($now);
        }

        return $booking;
    }

    public function test_agenda_shows_who_enters_stays_and_leaves(): void
    {
        $this->stay('2026-12-04', '2026-12-06');
        $leaving = $this->stay('2026-12-02', '2026-12-04');

        $this->get(route('stays.index'))->assertOk()
            ->assertSee('Entra')->assertSee('Sai')->assertSee('Quarto 1')->assertSee('Quarto 2')
            ->assertSee('Ocupação nos próximos 14 dias');

        Volt::test('stays.index', ['date' => '2026-12-05'])
            ->assertSee('Hospedado')->assertDontSee($leaving->code);
    }

    public function test_arrive_and_check_out_with_payment(): void
    {
        $booking = $this->stay('2026-12-04', '2026-12-06');

        Volt::test('stays.index')
            ->call('arrive', $booking->id)
            ->call('openCheckout', $booking->id)
            ->assertSet('amount', 50000)
            ->set('method', 'tpa')
            ->call('checkOut');

        $booking->refresh();
        $this->assertSame(BookingStatus::Completed, $booking->status);
        $this->assertSame(PaymentMethod::Tpa, $booking->payment_method);
        $this->assertEquals(50000, (float) $booking->amount_paid);
        $this->assertEquals(0, (float) $booking->late_fee);
    }

    public function test_leaving_early_frees_the_remaining_nights(): void
    {
        $booking = $this->stay('2026-12-03', '2026-12-08');
        app(ManageBooking::class)->arrive($booking);

        app(ManageBooking::class)->checkOut($booking->fresh(), PaymentMethod::Cash, 25000);

        $this->assertSame('2026-12-04', $booking->fresh()->stay_to->toDateString());
        $walkIn = app(CreateWalkInStay::class)->handle($this->business->fresh(), CarbonImmutable::parse('2026-12-04'), CarbonImmutable::parse('2026-12-08'), 2,
            ['name' => 'João', 'phone' => '924000000'], $this->room1->id);
        $this->assertSame($this->room1->id, $walkIn->unit_id);
    }

    public function test_no_show_frees_the_nights(): void
    {
        $booking = $this->stay('2026-12-03', '2026-12-05');

        Volt::test('stays.index')->call('noShow', $booking->id);

        $this->assertSame(BookingStatus::NoShow, $booking->fresh()->status);
        $next = $this->stay('2026-12-04', '2026-12-05');
        $this->assertSame($this->room1->id, $next->unit_id); // o quarto voltou a ficar livre
    }

    public function test_move_to_another_free_unit(): void
    {
        $booking = $this->stay('2026-12-05', '2026-12-07');
        $other = $this->stay('2026-12-06', '2026-12-08');
        $this->assertSame($this->room1->id, $booking->unit_id);
        $this->assertSame($this->room2->id, $other->unit_id);

        Volt::test('stays.index')
            ->call('openMove', $booking->id)
            ->assertSee('Suite 1')
            ->call('moveTo', $this->suite1->id);

        $this->assertSame($this->suite1->id, $booking->fresh()->unit_id);
        $this->assertEquals(50000, (float) $booking->fresh()->total_price);

        $this->expectException(ValidationException::class);
        app(ManageBooking::class)->changeUnit($booking->fresh(), $this->room2);
    }

    public function test_walk_in_stay_from_the_counter(): void
    {
        Volt::test('stays.index')
            ->call('openWalkIn')
            ->set('wiIn', '2026-12-10')
            ->set('wiOut', '2026-12-12')
            ->set('wiGuests', 3)
            ->set('wiName', 'Paulo Neto')
            ->set('wiPhone', '925 111 222')
            ->call('createWalkIn')
            ->assertHasNoErrors()
            ->assertSet('date', '2026-12-10');

        $booking = $this->business->bookings()->sole();
        $this->assertSame($this->suite1->id, $booking->unit_id); // só a suite tem lugar para 3
        $this->assertTrue((bool) $booking->is_walk_in);
        $this->assertEquals(80000, (float) $booking->total_price);
        $this->assertSame(2, $booking->nights);

        // A suite já está ocupada nessas noites.
        Volt::test('stays.index')->call('openWalkIn')
            ->set('wiIn', '2026-12-11')->set('wiOut', '2026-12-12')->set('wiGuests', 3)
            ->set('wiName', 'Ana')->set('wiPhone', '926000000')
            ->call('createWalkIn')
            ->assertHasErrors('wiUnit');
    }

    public function test_other_business_stays_are_not_reachable(): void
    {
        $other = Business::factory()->create(['mode' => 'quarto', 'category' => 'residencial']);
        $type = $other->unitTypes()->create(['name' => 'X', 'price' => 1000, 'max_guests' => 2]);
        $other->units()->create(['unit_type_id' => $type->id, 'name' => 'X1']);
        $foreign = app(CreateStay::class)->handle($other->fresh(), $type->id, CarbonImmutable::parse('2026-12-05'), CarbonImmutable::parse('2026-12-06'), 1,
            ['name' => 'Z', 'phone' => '923999999', 'email' => null], true);

        Volt::test('stays.index')->call('arrive', $foreign->id)->assertStatus(404);
    }

    public function test_stay_mode_is_available_and_listed(): void
    {
        $this->assertTrue(BusinessMode::Stay->isAvailable());
        $this->assertNull(BusinessCategory::Hotel->awaitsMode());

        $this->assertTrue(Business::query()->takingBookings()->whereKey($this->business->id)->exists());
        $this->business->update(['accepts_reservations' => false]);
        $this->assertFalse(Business::query()->takingBookings()->whereKey($this->business->id)->exists());

        $this->business->update(['accepts_reservations' => true]);
        $this->get(route('explore'))->assertOk()->assertSee('Residencial Kianda')->assertSee('25.000')->assertSee('Ver quartos');
        $this->get(route('dashboard'))->assertOk()->assertSee('Entradas hoje')->assertSee('Ocupados esta noite');
    }
}
