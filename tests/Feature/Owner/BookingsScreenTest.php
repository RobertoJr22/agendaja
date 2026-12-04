<?php

namespace Tests\Feature\Owner;

use App\Actions\CreateBooking;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Volt\Volt;
use Tests\TestCase;

class BookingsScreenTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;
    private Service $service;
    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-04 10:00:00');
        CarbonImmutable::setTestNow('2026-12-04 10:00:00');

        $this->business = Business::factory()->create();
        $this->business->workingHours()->create(['weekday' => 1, 'opens_at' => '08:00', 'closes_at' => '17:00']);
        $this->service = Service::factory()->for($this->business)->create(['name' => 'Corte', 'duration_minutes' => 30, 'price' => 3000]);
        $this->booking = (new CreateBooking)->handle($this->business, [$this->service->id], CarbonImmutable::parse('2026-12-07 09:00'),
            ['name' => 'João Manuel', 'phone' => '923111222', 'email' => 'j@j.test'], true);

        $this->actingAs($this->business->owner);
    }

    public function test_day_view_lists_bookings(): void
    {
        $this->get(route('bookings.index', ['dia' => '2026-12-07']))
            ->assertOk()
            ->assertSee('João Manuel')
            ->assertSee('wa.me/244923111222', false);
    }

    public function test_arrive_then_complete_with_payment(): void
    {
        Carbon::setTestNow('2026-12-07 09:05:00');
        CarbonImmutable::setTestNow('2026-12-07 09:05:00');

        Volt::test('bookings.index')
            ->set('date', '2026-12-07')
            ->call('arrive', $this->booking->id)
            ->call('openPayment', $this->booking->id)
            ->assertSet('amount', 3000)
            ->set('method', 'transfer')
            ->call('complete')
            ->assertHasNoErrors();

        $booking = $this->booking->fresh();
        $this->assertSame(BookingStatus::Completed, $booking->status);
        $this->assertSame(5, $booking->late_minutes);
        $this->assertEquals(3000, $booking->amount_paid);
    }

    public function test_walk_in_from_screen(): void
    {
        Volt::test('bookings.index')
            ->call('openWalkIn')
            ->set('wiServices', [(string) $this->service->id])
            ->set('wiDate', '2026-12-07')
            ->set('wiTime', '09:15') // choca com a marcação das 09:00
            ->set('wiName', 'Maria')
            ->set('wiPhone', '924000000')
            ->call('createWalkIn')
            ->assertHasErrors('wiTime')
            ->set('wiTime', '10:00')
            ->call('createWalkIn')
            ->assertHasNoErrors()
            ->assertSet('date', '2026-12-07');

        $this->assertTrue(Booking::where('is_walk_in', true)->exists());
    }

    public function test_owner_cannot_act_on_other_business_bookings(): void
    {
        $other = Business::factory()->create();
        $this->actingAs($other->owner);

        Volt::test('bookings.index')
            ->call('arrive', $this->booking->id)
            ->assertStatus(404);

        $this->assertNull($this->booking->fresh()->arrived_at);
    }
}
