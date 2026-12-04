<?php

namespace Tests\Feature\Booking;

use App\Models\Booking;
use App\Models\Business;
use App\Models\Customer;
use App\Services\Availability;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AvailabilityTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    /** Segunda-feira, 7 de dezembro de 2026. */
    private CarbonImmutable $monday;

    protected function setUp(): void
    {
        parent::setUp();

        // "Agora" = sexta-feira anterior às 10:00.
        CarbonImmutable::setTestNow('2026-12-04 10:00:00');
        \Illuminate\Support\Carbon::setTestNow('2026-12-04 10:00:00');

        $this->monday = CarbonImmutable::parse('2026-12-07');
        $this->business = Business::factory()->create(['buffer_minutes' => 0]);
        $this->business->workingHours()->createMany([
            ['weekday' => 1, 'opens_at' => '08:00', 'closes_at' => '12:00'],
            ['weekday' => 1, 'opens_at' => '13:00', 'closes_at' => '17:00'],
        ]);
    }

    private function slots(CarbonImmutable $day, int $duration): array
    {
        return (new Availability($this->business->fresh()))
            ->slotsFor($day, $duration)
            ->map->format('H:i')
            ->all();
    }

    private function book(string $start, int $duration): void
    {
        $customer = $this->business->customers()->create(['name' => 'X', 'phone' => uniqid(), 'email' => 'x@x.test']);
        $startAt = CarbonImmutable::parse($start);

        $this->business->bookings()->create([
            'customer_id' => $customer->id,
            'code' => 'AJ-'.random_int(1000, 9999),
            'manage_token' => str()->random(48),
            'starts_at' => $startAt,
            'ends_at' => $startAt->addMinutes($duration),
            'occupied_until' => $startAt->addMinutes($duration + $this->business->buffer_minutes),
            'total_price' => 1000,
        ]);
    }

    public function test_slots_respect_periods_and_duration(): void
    {
        $slots = $this->slots($this->monday, 60);

        $this->assertSame('08:00', $slots[0]);
        $this->assertContains('11:00', $slots);   // 11:00–12:00 cabe
        $this->assertNotContains('11:15', $slots); // passaria da pausa
        $this->assertNotContains('12:00', $slots); // pausa de almoço
        $this->assertContains('13:00', $slots);
        $this->assertSame('16:00', end($slots));
    }

    public function test_existing_booking_blocks_overlapping_slots(): void
    {
        $this->book('2026-12-07 09:00', 30);

        $slots = $this->slots($this->monday, 30);

        $this->assertContains('08:30', $slots);    // termina às 09:00, encosta
        $this->assertNotContains('08:45', $slots); // chocaria
        $this->assertNotContains('09:00', $slots);
        $this->assertNotContains('09:15', $slots);
        $this->assertContains('09:30', $slots);
    }

    public function test_long_service_needs_a_gap_big_enough(): void
    {
        $this->book('2026-12-07 09:00', 30);

        // 2h só cabem depois das 09:30 (09:30–11:30, …, 10:00–12:00) ou à tarde.
        $slots = $this->slots($this->monday, 120);

        $this->assertNotContains('08:00', $slots);
        $this->assertContains('09:30', $slots);
        $this->assertContains('10:00', $slots);
        $this->assertNotContains('10:15', $slots);
    }

    public function test_buffer_is_added_after_each_booking(): void
    {
        $this->business->update(['buffer_minutes' => 15]);
        $this->book('2026-12-07 09:00', 30); // ocupa até 09:45

        $slots = $this->slots($this->monday, 30);

        $this->assertNotContains('09:30', $slots);
        $this->assertContains('09:45', $slots);
        $this->assertNotContains('08:30', $slots); // 08:30 + 30 + 15 passaria das 09:00
        $this->assertContains('08:15', $slots);
    }

    public function test_cancelled_bookings_free_the_slot(): void
    {
        $this->book('2026-12-07 09:00', 30);
        $this->business->bookings()->update(['status' => 'cancelled']);

        $this->assertContains('09:00', $this->slots($this->monday, 30));
    }

    public function test_full_day_off_has_no_slots(): void
    {
        $this->business->blockedPeriods()->create([
            'starts_at' => $this->monday->startOfDay(),
            'ends_at' => $this->monday->endOfDay(),
        ]);

        $this->assertSame([], $this->slots($this->monday, 30));
    }

    public function test_partial_block_only_removes_those_hours(): void
    {
        $this->business->blockedPeriods()->create([
            'starts_at' => '2026-12-07 13:00',
            'ends_at' => '2026-12-07 15:00',
        ]);

        $slots = $this->slots($this->monday, 30);

        $this->assertContains('11:30', $slots);
        $this->assertNotContains('14:30', $slots);
        $this->assertContains('15:00', $slots);
    }

    public function test_closed_day_and_booking_window(): void
    {
        $this->assertSame([], $this->slots($this->monday->addDay(), 30)); // terça fechada
        $this->assertSame([], $this->slots($this->monday->subWeek(), 30)); // passado
        $this->assertSame([], $this->slots($this->monday->addWeeks(6), 30)); // além de 30 dias
    }

    public function test_minimum_notice_hides_slots_too_soon(): void
    {
        CarbonImmutable::setTestNow('2026-12-07 09:20:00');
        \Illuminate\Support\Carbon::setTestNow('2026-12-07 09:20:00');

        $slots = $this->slots($this->monday, 30); // antecedência mínima 1h → a partir das 10:20

        $this->assertNotContains('10:15', $slots);
        $this->assertSame('10:30', $slots[0]);
    }
}
