<?php

namespace Tests\Feature\Booking;

use App\Actions\CreateBooking;
use App\Actions\CreateWalkInBooking;
use App\Actions\ManageBooking;
use App\Actions\RescheduleBooking;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Service;
use App\Models\StaffMember;
use App\Models\User;
use App\Notifications\BookingStaffChanged;
use App\Services\Availability;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Equipa: uma agenda por funcionário (docs/PLANO-EQUIPA.md, Fase 1). */
class StaffTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;
    private Service $haircut;
    private Service $braids;
    private StaffMember $ana;
    private StaffMember $bruno;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-12-04 10:00:00'); // sexta-feira
        Carbon::setTestNow('2026-12-04 10:00:00');
        Notification::fake();

        $this->business = Business::factory()->create();
        $this->business->workingHours()->create(['weekday' => 1, 'opens_at' => '08:00', 'closes_at' => '17:00']);

        $this->ana = $this->business->staffMembers()->first();
        $this->ana->update(['name' => 'Ana Costa']);
        $this->bruno = $this->business->staffMembers()->create(['name' => 'Bruno Lopes', 'sort_order' => 1]);

        $this->haircut = Service::factory()->for($this->business)->create(['name' => 'Corte', 'duration_minutes' => 30, 'price' => 3000]);
        $this->braids = Service::factory()->for($this->business)->create(['name' => 'Tranças', 'duration_minutes' => 120, 'price' => 15000]);
        $this->bruno->services()->detach($this->braids); // só a Ana faz tranças
    }

    private function book(array $services, string $at, ?StaffMember $staff = null, string $phone = '923111222'): Booking
    {
        return (new CreateBooking)->handle(
            $this->business,
            array_map(fn ($s) => $s->id, $services),
            CarbonImmutable::parse($at),
            ['name' => 'Cliente '.$phone, 'phone' => $phone, 'email' => "c{$phone}@exemplo.test"],
            true,
            $staff?->id,
        );
    }

    private function assertFailsOn(string $field, callable $callback): void
    {
        try {
            $callback();
            $this->fail("Era esperado um erro em '{$field}'.");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());
        }
    }

    public function test_new_business_starts_with_one_staff_member_named_after_the_owner(): void
    {
        $owner = User::factory()->create(['name' => 'Carlos Mendes']);
        $business = Business::factory()->for($owner, 'owner')->create();

        $this->assertSame(['Carlos Mendes'], $business->staffMembers()->pluck('name')->all());
    }

    public function test_new_service_is_assigned_to_all_active_staff(): void
    {
        $this->bruno->update(['is_active' => false]);
        $nails = Service::factory()->for($this->business)->create();

        $this->assertSame([$this->ana->id], $nails->staffMembers()->pluck('staff_members.id')->all());
    }

    public function test_two_customers_can_book_the_same_time_with_different_staff(): void
    {
        $first = $this->book([$this->haircut], '2026-12-07 09:00', phone: '923000001');
        $second = $this->book([$this->haircut], '2026-12-07 09:00', phone: '923000002');

        $this->assertNotSame($first->staff_member_id, $second->staff_member_id);

        // Os dois estão ocupados: um terceiro cliente já não consegue.
        $this->assertFailsOn('slot', fn () => $this->book([$this->haircut], '2026-12-07 09:00', phone: '923000003'));
    }

    public function test_customer_can_choose_a_staff_member(): void
    {
        $booking = $this->book([$this->haircut], '2026-12-07 09:00', $this->bruno);

        $this->assertSame($this->bruno->id, $booking->staff_member_id);
        $this->assertTrue($booking->staff_requested);

        // A Ana continua livre às 09:00, mas o Bruno não.
        $this->assertFailsOn('slot', fn () => $this->book([$this->haircut], '2026-12-07 09:00', $this->bruno, '923000009'));
        $this->assertSame($this->ana->id, $this->book([$this->haircut], '2026-12-07 09:00', $this->ana, '923000008')->staff_member_id);
    }

    public function test_any_available_picks_the_least_busy_staff_member(): void
    {
        $this->book([$this->haircut], '2026-12-07 08:00', $this->ana, '923000001');
        $this->book([$this->haircut], '2026-12-07 08:30', $this->ana, '923000002');

        $booking = $this->book([$this->haircut], '2026-12-07 11:00', phone: '923000003');

        $this->assertSame($this->bruno->id, $booking->staff_member_id);
        $this->assertFalse($booking->staff_requested);
    }

    public function test_only_staff_who_do_the_service_are_eligible(): void
    {
        $this->assertSame([$this->ana->id], $this->business->eligibleStaff([$this->braids->id])->pluck('id')->all());
        $this->assertSame([$this->ana->id], $this->business->eligibleStaff([$this->haircut->id, $this->braids->id])->pluck('id')->all());

        $this->assertFailsOn('staff', fn () => $this->book([$this->braids], '2026-12-07 09:00', $this->bruno));

        // A Ana está ocupada: as tranças não podem ir para o Bruno.
        $this->book([$this->braids], '2026-12-07 09:00', phone: '923000001');
        $this->assertFailsOn('slot', fn () => $this->book([$this->braids], '2026-12-07 09:00', phone: '923000002'));
    }

    public function test_inactive_staff_get_no_bookings(): void
    {
        $this->bruno->update(['is_active' => false]);

        $this->book([$this->haircut], '2026-12-07 09:00', phone: '923000001');
        $this->assertFailsOn('slot', fn () => $this->book([$this->haircut], '2026-12-07 09:00', phone: '923000002'));
    }

    public function test_own_hours_are_cut_by_business_hours(): void
    {
        $this->bruno->update(['uses_business_hours' => false]);
        $this->bruno->workingHours()->create(['weekday' => 1, 'starts_at' => '06:00', 'ends_at' => '10:00']);

        $slots = (new Availability($this->business))->staffSlots($this->bruno, CarbonImmutable::parse('2026-12-07'), 30);

        $this->assertSame('08:00', $slots->first()->format('H:i'));
        $this->assertSame('09:30', $slots->last()->format('H:i'));
    }

    public function test_staff_day_off_only_closes_that_staff_member(): void
    {
        $this->business->blockedPeriods()->create([
            'staff_member_id' => $this->ana->id,
            'starts_at' => '2026-12-07 00:00:00', 'ends_at' => '2026-12-07 23:59:59',
        ]);

        $availability = new Availability($this->business);
        $monday = CarbonImmutable::parse('2026-12-07');

        $this->assertTrue($availability->staffSlots($this->ana, $monday, 30)->isEmpty());
        $this->assertTrue($availability->staffSlots($this->bruno, $monday, 30)->isNotEmpty());

        // Folga do negócio fecha toda a gente.
        $this->business->blockedPeriods()->create(['starts_at' => '2026-12-07 00:00:00', 'ends_at' => '2026-12-07 23:59:59']);
        $this->assertTrue($availability->slotsFor($monday, 30)->isEmpty());
    }

    public function test_reschedule_keeps_the_chosen_staff_member(): void
    {
        $booking = $this->book([$this->haircut], '2026-12-07 09:00', $this->bruno);
        $this->book([$this->haircut], '2026-12-07 11:00', $this->bruno, '923000002');

        $this->assertFailsOn('reschedule', fn () => (new RescheduleBooking)->handle($booking, CarbonImmutable::parse('2026-12-07 11:00')));

        (new RescheduleBooking)->handle($booking, CarbonImmutable::parse('2026-12-07 14:00'));
        $this->assertSame($this->bruno->id, $booking->fresh()->staff_member_id);
    }

    public function test_reschedule_with_any_available_can_move_to_another_staff_member(): void
    {
        $booking = $this->book([$this->haircut], '2026-12-07 09:00');
        $taken = $booking->staff_member_id;
        $this->book([$this->haircut], '2026-12-07 11:00', $taken === $this->ana->id ? $this->ana : $this->bruno, '923000002');

        (new RescheduleBooking)->handle($booking, CarbonImmutable::parse('2026-12-07 11:00'));

        $this->assertNotSame($taken, $booking->fresh()->staff_member_id);
    }

    public function test_owner_can_move_a_booking_to_another_free_staff_member(): void
    {
        $booking = $this->book([$this->haircut], '2026-12-07 09:00', $this->ana);

        (new ManageBooking)->changeStaff($booking, $this->bruno);

        $this->assertSame($this->bruno->id, $booking->fresh()->staff_member_id);
        Notification::assertSentTo($booking->customer, BookingStaffChanged::class);
    }

    public function test_owner_cannot_move_a_booking_to_a_busy_or_unqualified_staff_member(): void
    {
        $booking = $this->book([$this->haircut], '2026-12-07 09:00', $this->ana);
        $this->book([$this->haircut], '2026-12-07 09:15', $this->bruno, '923000002');

        $this->assertFailsOn('staff', fn () => (new ManageBooking)->changeStaff($booking, $this->bruno));

        $braids = $this->book([$this->braids], '2026-12-07 13:00', phone: '923000003');
        $this->assertFailsOn('staff', fn () => (new ManageBooking)->changeStaff($braids, $this->bruno));

        $this->assertSame($this->ana->id, $booking->fresh()->staff_member_id);
    }

    public function test_owner_cannot_move_a_booking_to_staff_of_another_business(): void
    {
        $booking = $this->book([$this->haircut], '2026-12-07 09:00');
        $stranger = Business::factory()->create()->staffMembers()->first();

        $this->expectException(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);
        (new ManageBooking)->changeStaff($booking, $stranger);
    }

    public function test_walk_in_only_conflicts_with_the_same_staff_member(): void
    {
        $this->book([$this->haircut], '2026-12-07 09:00', $this->ana);
        $walkIn = fn (?StaffMember $staff, string $phone) => (new CreateWalkInBooking)->handle(
            $this->business, [$this->haircut->id], CarbonImmutable::parse('2026-12-07 09:00'), ['name' => 'Balcão', 'phone' => $phone], $staff?->id,
        );

        $this->assertFailsOn('slot', fn () => $walkIn($this->ana, '923000010'));
        $this->assertSame($this->bruno->id, $walkIn(null, '923000011')->staff_member_id);
        $this->assertFailsOn('slot', fn () => $walkIn(null, '923000012'));
    }
}
