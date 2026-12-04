<?php

namespace Tests\Feature\Booking;

use App\Actions\CreateBooking;
use App\Actions\CreateWalkInBooking;
use App\Actions\ManageBooking;
use App\Enums\BookingStatus;
use App\Enums\Party;
use App\Enums\PaymentMethod;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ManageBookingTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;
    private Service $service;
    private ManageBooking $manage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setNow('2026-12-04 10:00:00'); // sexta

        $this->business = Business::factory()->create([
            'tolerance_minutes' => 15,
            'late_fee_enabled' => true,
            'late_fee_type' => 'percent',
            'late_fee_value' => 10,
            'no_show_block_threshold' => 3,
        ]);
        $this->business->workingHours()->create(['weekday' => 1, 'opens_at' => '08:00', 'closes_at' => '17:00']);
        $this->service = Service::factory()->for($this->business)->create(['duration_minutes' => 30, 'price' => 3000]);
        $this->manage = new ManageBooking;
    }

    private function setNow(string $moment): void
    {
        Carbon::setTestNow($moment);
        CarbonImmutable::setTestNow($moment);
    }

    private function booking(string $at = '2026-12-07 09:00', string $phone = '923111222'): Booking
    {
        return (new CreateBooking)->handle($this->business, [$this->service->id], CarbonImmutable::parse($at),
            ['name' => 'João', 'phone' => $phone, 'email' => 'j@j.test'], true);
    }

    private function assertRejected(callable $callback): void
    {
        try {
            $callback();
            $this->fail('Era esperado um erro de validação.');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_arrival_within_tolerance_has_no_fee(): void
    {
        $booking = $this->booking();
        $this->setNow('2026-12-07 09:12:00');

        $this->manage->arrive($booking);

        $this->assertSame(12, $booking->late_minutes);
        $this->assertEquals(0, $booking->late_fee);
    }

    public function test_arrival_after_tolerance_suggests_fee_that_can_be_waived(): void
    {
        $booking = $this->booking();
        $this->setNow('2026-12-07 09:20:00');

        $this->manage->arrive($booking);
        $this->assertSame(20, $booking->late_minutes);
        $this->assertEquals(300, $booking->late_fee);
        $this->assertEquals(3300, $booking->amountDue());

        $this->manage->setFeeWaived($booking, true);
        $this->assertEquals(3000, $booking->amountDue());
    }

    public function test_early_arrival_counts_as_zero_delay(): void
    {
        $booking = $this->booking();
        $this->setNow('2026-12-07 08:50:00');

        $this->manage->arrive($booking);

        $this->assertSame(0, $booking->late_minutes);
    }

    public function test_complete_registers_payment_with_fee(): void
    {
        $booking = $this->booking();
        $this->setNow('2026-12-07 09:20:00');
        $this->manage->arrive($booking);

        $this->manage->complete($booking, PaymentMethod::Tpa);

        $booking->refresh();
        $this->assertSame(BookingStatus::Completed, $booking->status);
        $this->assertSame(PaymentMethod::Tpa, $booking->payment_method);
        $this->assertEquals(3300, $booking->amount_paid);
        $this->assertNotNull($booking->paid_at);

        $this->assertRejected(fn () => $this->manage->setFeeWaived($booking, true)); // já pago
        $this->assertRejected(fn () => $this->manage->complete($booking, PaymentMethod::Cash)); // já concluída
    }

    public function test_no_show_only_after_tolerance(): void
    {
        $booking = $this->booking();

        $this->setNow('2026-12-07 09:10:00');
        $this->assertFalse($this->manage->canMarkNoShow($booking));
        $this->assertRejected(fn () => $this->manage->markNoShow($booking));

        $this->setNow('2026-12-07 09:16:00');
        $this->manage->markNoShow($booking);

        $this->assertSame(BookingStatus::NoShow, $booking->fresh()->status);
        $this->assertSame(1, $booking->customer->fresh()->no_show_count);
    }

    public function test_cannot_mark_no_show_if_customer_arrived(): void
    {
        $booking = $this->booking();
        $this->setNow('2026-12-07 09:05:00');
        $this->manage->arrive($booking);

        $this->setNow('2026-12-07 09:40:00');
        $this->assertFalse($this->manage->canMarkNoShow($booking->fresh()));
    }

    public function test_third_no_show_blocks_customer_from_online_booking(): void
    {
        foreach (['2026-12-07 09:00', '2026-12-07 10:00', '2026-12-07 11:00'] as $i => $at) {
            $this->setNow('2026-12-04 10:00:00');
            $booking = $this->booking($at);
            $this->setNow(CarbonImmutable::parse($at)->addMinutes(20)->toDateTimeString());
            $this->manage->markNoShow($booking);
        }

        $customer = $booking->customer->fresh();
        $this->assertSame(3, $customer->no_show_count);
        $this->assertTrue($customer->is_blocked);

        $this->setNow('2026-12-07 12:00:00');
        $this->assertRejected(fn () => $this->booking('2026-12-14 09:00'));
    }

    public function test_owner_cancellation_is_not_a_penalty(): void
    {
        $booking = $this->booking();

        $this->manage->cancelByOwner($booking);

        $booking->refresh();
        $this->assertSame(BookingStatus::Cancelled, $booking->status);
        $this->assertSame(Party::Owner, $booking->cancelled_by);
        $this->assertSame(0, $booking->customer->no_show_count);
    }

    public function test_walk_in_without_email_outside_hours_but_not_overlapping(): void
    {
        $this->booking('2026-12-07 09:00');
        $this->setNow('2026-12-07 08:55:00');

        $walkIn = new CreateWalkInBooking;

        // Domingo (fechado) e sem email: o dono pode.
        $booking = $walkIn->handle($this->business, [$this->service->id], CarbonImmutable::parse('2026-12-06 18:00'),
            ['name' => 'Maria', 'phone' => '924 000 000']);
        $this->assertTrue($booking->is_walk_in);
        $this->assertNull($booking->customer->email);

        // Mas não pode sobrepor outra marcação.
        $this->assertRejected(fn () => $walkIn->handle($this->business, [$this->service->id],
            CarbonImmutable::parse('2026-12-07 09:15'), ['name' => 'Pedro', 'phone' => '925 000 000']));
    }
}
