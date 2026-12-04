<?php

namespace Tests\Feature\Owner;

use App\Models\Booking;
use App\Models\Business;
use App\Models\Service;
use App\Models\StaffMember;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Volt\Volt;
use Tests\TestCase;

class TeamScreenTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;
    private Service $haircut;
    private Service $braids;
    private StaffMember $first;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-12-04 10:00:00');
        Carbon::setTestNow('2026-12-04 10:00:00');

        $this->business = Business::factory()->create();
        $this->business->workingHours()->create(['weekday' => 1, 'opens_at' => '08:00', 'closes_at' => '12:00']);
        $this->business->workingHours()->create(['weekday' => 1, 'opens_at' => '13:00', 'closes_at' => '17:00']);
        $this->haircut = Service::factory()->for($this->business)->create(['name' => 'Corte', 'duration_minutes' => 30]);
        $this->braids = Service::factory()->for($this->business)->create(['name' => 'Tranças', 'duration_minutes' => 120]);
        $this->first = $this->business->staffMembers()->first();

        $this->actingAs($this->business->owner);
    }

    private function booking(StaffMember $staff, string $start = '2026-12-07 09:00', string $code = 'AJ-1'): Booking
    {
        $customer = $this->business->customers()->firstOrCreate(['phone' => '923111222'], ['name' => 'Maria Costa']);
        $booking = $this->business->bookings()->create([
            'customer_id' => $customer->id, 'staff_member_id' => $staff->id, 'code' => $code, 'manage_token' => str_pad($code, 48, 'x'),
            'starts_at' => $start, 'ends_at' => CarbonImmutable::parse($start)->addMinutes(30), 'occupied_until' => CarbonImmutable::parse($start)->addMinutes(30),
            'total_price' => 3000,
        ]);
        $booking->items()->create(['service_id' => $this->haircut->id, 'name' => 'Corte', 'duration_minutes' => 30, 'price' => 3000]);

        return $booking;
    }

    public function test_team_page_lists_staff(): void
    {
        $this->get(route('team.index'))
            ->assertOk()
            ->assertSee($this->first->name)
            ->assertSee('Novo profissional');
    }

    public function test_owner_adds_a_professional_with_services_and_own_hours(): void
    {
        Volt::test('team.index')
            ->call('create')
            ->assertSet('serviceIds', [$this->haircut->id, $this->braids->id])
            ->set('name', 'Bruno Lopes')
            ->set('serviceIds', [$this->haircut->id])
            ->set('usesBusinessHours', false)
            ->assertSet('hours.1.from', '08:00')
            ->assertSet('hours.1.to', '17:00')
            ->set('hours.1.from', '13:00')
            ->call('save')
            ->assertHasNoErrors();

        $bruno = $this->business->staffMembers()->where('name', 'Bruno Lopes')->sole();
        $this->assertSame([$this->haircut->id], $bruno->services()->pluck('services.id')->all());
        $this->assertFalse($bruno->uses_business_hours);
        $this->assertSame([['13:00', '17:00']], $bruno->workingHours->map(fn ($h) => [substr($h->starts_at, 0, 5), substr($h->ends_at, 0, 5)])->all());
        $this->assertNotSame($this->first->color, $bruno->color); // escolhe uma cor ainda livre
    }

    public function test_own_hours_must_be_valid(): void
    {
        Volt::test('team.index')
            ->call('create')
            ->set('name', 'Bruno')
            ->set('usesBusinessHours', false)
            ->set('hours.1.from', '15:00')
            ->set('hours.1.to', '10:00')
            ->call('save')
            ->assertHasErrors('hours.1');

        $this->assertSame(1, $this->business->staffMembers()->count());
    }

    public function test_cannot_deactivate_the_last_active_professional(): void
    {
        Volt::test('team.index')->call('toggle', $this->first->id);

        $this->assertTrue($this->first->fresh()->is_active);
    }

    public function test_cannot_deactivate_with_future_bookings_until_they_are_moved(): void
    {
        $bruno = $this->business->staffMembers()->create(['name' => 'Bruno Lopes']);
        $bruno->services()->attach($this->haircut);
        $booking = $this->booking($bruno);

        Volt::test('team.index')->call('toggle', $bruno->id);
        $this->assertTrue($bruno->fresh()->is_active);

        // Depois de passar a marcação para outro profissional, já pode.
        Volt::test('bookings.index', ['date' => '2026-12-07'])
            ->set('date', '2026-12-07')
            ->call('openChangeStaff', $booking->id)
            ->call('changeStaff', $this->first->id)
            ->assertHasNoErrors();

        $this->assertSame($this->first->id, $booking->fresh()->staff_member_id);

        Volt::test('team.index')->call('toggle', $bruno->id);
        $this->assertFalse($bruno->fresh()->is_active);
    }

    public function test_professional_with_history_cannot_be_deleted(): void
    {
        $bruno = $this->business->staffMembers()->create(['name' => 'Bruno Lopes']);
        $this->booking($bruno, '2026-12-01 09:00')->update(['status' => 'completed']);
        $carla = $this->business->staffMembers()->create(['name' => 'Carla']);

        Volt::test('team.index')->call('confirmDelete', $bruno->id)->call('delete');
        $this->assertNotNull($bruno->fresh());

        Volt::test('team.index')->call('confirmDelete', $carla->id)->call('delete');
        $this->assertNull($carla->fresh());
    }

    public function test_days_off_close_only_that_professional(): void
    {
        $bruno = $this->business->staffMembers()->create(['name' => 'Bruno Lopes']);

        Volt::test('team.index')
            ->call('openDaysOff', $bruno->id)
            ->set('offFrom', '2026-12-07')
            ->set('offTo', '2026-12-08')
            ->set('offReason', 'Férias')
            ->call('addDayOff')
            ->assertHasNoErrors()
            ->assertSee('Férias');

        $off = $this->business->blockedPeriods()->sole();
        $this->assertSame($bruno->id, $off->staff_member_id);
        $this->assertSame('2026-12-08 23:59:59', $off->ends_at->format('Y-m-d H:i:s'));
    }

    public function test_cannot_manage_staff_of_another_business(): void
    {
        $other = Business::factory()->create()->staffMembers()->first();

        Volt::test('team.index')->call('edit', $other->id)->assertStatus(404);
    }

    public function test_agenda_filters_by_professional_and_shows_who_attends(): void
    {
        $bruno = $this->business->staffMembers()->create(['name' => 'Bruno Lopes', 'color' => 'sky']);
        $this->first->update(['name' => 'Ana Costa']);
        $this->booking($this->first, '2026-12-07 09:00', 'AJ-1');
        $this->booking($bruno, '2026-12-07 09:00', 'AJ-2');

        Volt::test('bookings.index')
            ->set('date', '2026-12-07')
            ->assertSee('AJ-1')->assertSee('AJ-2')
            ->call('filterStaff', (string) $bruno->id)
            ->assertSee('AJ-2')
            ->assertDontSee('AJ-1');
    }

    public function test_walk_in_with_chosen_professional(): void
    {
        $bruno = $this->business->staffMembers()->create(['name' => 'Bruno Lopes']);

        Volt::test('bookings.index')
            ->call('openWalkIn')
            ->set('wiServices', [$this->haircut->id])
            ->set('wiDate', '2026-12-07')
            ->set('wiTime', '09:00')
            ->set('wiName', 'Paulo')
            ->set('wiPhone', '923555666')
            ->set('wiStaff', (string) $bruno->id)
            ->call('createWalkIn')
            ->assertHasNoErrors();

        $this->assertSame($bruno->id, Booking::sole()->staff_member_id);
    }
}
