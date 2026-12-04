<?php

namespace Tests\Feature\Booking;

use App\Actions\CreateBooking;
use App\Models\Business;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CreateBookingTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;
    private Service $haircut;
    private Service $beard;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-12-04 10:00:00');
        Carbon::setTestNow('2026-12-04 10:00:00');

        $this->business = Business::factory()->create();
        $this->business->workingHours()->create(['weekday' => 1, 'opens_at' => '08:00', 'closes_at' => '17:00']);
        $this->haircut = Service::factory()->for($this->business)->create(['name' => 'Corte', 'duration_minutes' => 30, 'price' => 3000]);
        $this->beard = Service::factory()->for($this->business)->create(['name' => 'Barba', 'duration_minutes' => 20, 'price' => 1500]);
    }

    private function book(array $services, string $at, string $phone = '923 111 222', bool $accept = true)
    {
        return (new CreateBooking)->handle(
            $this->business,
            array_map(fn ($s) => $s->id, $services),
            CarbonImmutable::parse($at),
            ['name' => 'João', 'phone' => $phone, 'email' => 'joao@exemplo.test'],
            $accept,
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

    public function test_booking_with_several_services_sums_duration_and_price(): void
    {
        $booking = $this->book([$this->haircut, $this->beard], '2026-12-07 09:00');

        $this->assertSame('09:50', $booking->ends_at->format('H:i'));
        $this->assertEquals(4500, $booking->total_price);
        $this->assertCount(2, $booking->items);
        $this->assertMatchesRegularExpression('/^AJ-\d{4,6}$/', $booking->code);
        $this->assertSame('923111222', $booking->customer->phone);
    }

    public function test_price_change_does_not_affect_existing_booking(): void
    {
        $booking = $this->book([$this->haircut], '2026-12-07 09:00');
        $this->haircut->update(['price' => 5000]);

        $this->assertEquals(3000, $booking->fresh()->total_price);
        $this->assertEquals(3000, $booking->items()->first()->price);
    }

    public function test_same_slot_cannot_be_booked_twice(): void
    {
        $this->book([$this->haircut], '2026-12-07 09:00');

        $this->assertFailsOn('slot', fn () => $this->book([$this->haircut], '2026-12-07 09:00', '924 000 000'));
        $this->assertFailsOn('slot', fn () => $this->book([$this->haircut], '2026-12-07 09:15', '924 000 000'));
    }

    public function test_rules_must_be_accepted(): void
    {
        $this->assertFailsOn('rules', fn () => $this->book([$this->haircut], '2026-12-07 09:00', accept: false));
    }

    public function test_limit_of_active_bookings_per_phone(): void
    {
        $this->book([$this->haircut], '2026-12-07 09:00', '923 111 222');
        $this->book([$this->haircut], '2026-12-07 10:00', '+244 923-111-222'); // o mesmo número, com indicativo

        $this->assertSame(1, $this->business->customers()->count());
        $this->assertFailsOn('phone', fn () => $this->book([$this->haircut], '2026-12-07 12:00', '00244923111222'));
    }

    public function test_blocked_customer_cannot_book_online(): void
    {
        $this->business->customers()->create(['name' => 'X', 'phone' => '923111222', 'email' => 'x@x.test', 'is_blocked' => true]);

        $this->assertFailsOn('phone', fn () => $this->book([$this->haircut], '2026-12-07 09:00'));
    }

    public function test_inactive_or_foreign_services_are_rejected(): void
    {
        $this->beard->update(['is_active' => false]);
        $foreign = Service::factory()->create();

        $this->assertFailsOn('services', fn () => $this->book([$this->beard], '2026-12-07 09:00'));
        $this->assertFailsOn('services', fn () => $this->book([$foreign], '2026-12-07 09:00'));
    }

    public function test_slot_outside_working_hours_is_rejected(): void
    {
        $this->assertFailsOn('slot', fn () => $this->book([$this->haircut], '2026-12-07 16:45'));
        $this->assertFailsOn('slot', fn () => $this->book([$this->haircut], '2026-12-08 09:00')); // terça fechada
    }
}
