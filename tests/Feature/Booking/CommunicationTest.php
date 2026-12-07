<?php

namespace Tests\Feature\Booking;

use App\Actions\CreateBooking;
use App\Actions\CreateWalkInBooking;
use App\Actions\ManageBooking;
use App\Actions\RescheduleBooking;
use App\Actions\SendBookingMessage;
use App\Enums\Party;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Service;
use App\Notifications\BookingCancelled;
use App\Notifications\BookingConfirmed;
use App\Notifications\BookingReminder;
use App\Notifications\BookingRescheduled;
use App\Notifications\Channels\TextChannel;
use App\Notifications\NewBookingForOwner;
use App\Notifications\NewBookingMessage;
use App\Notifications\NoShowRecorded;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;
use Tests\TestCase;

class CommunicationTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->setNow('2026-12-04 10:00:00');

        $this->business = Business::factory()->create();
        $this->business->workingHours()->createMany([
            ['weekday' => 1, 'opens_at' => '08:00', 'closes_at' => '17:00'],
            ['weekday' => 2, 'opens_at' => '08:00', 'closes_at' => '17:00'],
        ]);
        $this->service = Service::factory()->for($this->business)->create(['duration_minutes' => 30, 'price' => 3000]);
    }

    private function setNow(string $moment): void
    {
        Carbon::setTestNow($moment);
        CarbonImmutable::setTestNow($moment);
    }

    private function booking(string $at = '2026-12-07 09:00'): Booking
    {
        return (new CreateBooking)->handle($this->business, [$this->service->id], CarbonImmutable::parse($at),
            ['name' => 'João', 'phone' => '923111222', 'email' => 'j@j.test'], true);
    }

    // ── Emails ──────────────────────────────────────────────────────

    public function test_new_booking_emails_customer_and_owner(): void
    {
        $booking = $this->booking();

        Notification::assertSentTo($booking->customer, BookingConfirmed::class);
        Notification::assertSentTo($this->business->owner, NewBookingForOwner::class);
    }

    public function test_confirmation_email_renders_in_portuguese(): void
    {
        $booking = $this->booking();
        $mail = (new BookingConfirmed($booking))->toMail($booking->customer)->render();

        $this->assertStringContainsString($booking->code, $mail);
        $this->assertStringContainsString('Segunda-feira, 7 de dezembro', $mail);
        $this->assertStringContainsString('3.000 Kz', $mail);
    }

    public function test_cancellations_notify_the_other_party(): void
    {
        $byCustomer = $this->booking('2026-12-07 09:00');
        (new ManageBooking)->cancelByCustomer($byCustomer);
        Notification::assertSentTo($this->business->owner, BookingCancelled::class);

        $byOwner = $this->booking('2026-12-07 10:00');
        (new ManageBooking)->cancelByOwner($byOwner);
        Notification::assertSentTo($byOwner->customer, BookingCancelled::class);
    }

    public function test_no_show_warns_customer(): void
    {
        $booking = $this->booking();
        $this->setNow('2026-12-07 09:30:00');

        (new ManageBooking)->markNoShow($booking);

        Notification::assertSentTo($booking->customer, NoShowRecorded::class);
    }

    public function test_walk_in_without_email_gets_only_a_text(): void
    {
        Notification::fake();

        $booking = (new CreateWalkInBooking)->handle($this->business, [$this->service->id], CarbonImmutable::parse('2026-12-07 09:00'),
            ['name' => 'Maria', 'phone' => '924000000']);

        Notification::assertSentTo($booking->customer, BookingConfirmed::class, fn ($n, array $channels) => $channels === [TextChannel::class]);
    }

    // ── Lembrete ────────────────────────────────────────────────────

    public function test_reminder_is_sent_once_the_day_before(): void
    {
        $tomorrow = $this->booking('2026-12-07 09:00'); // segunda
        $later = $this->booking('2026-12-08 09:00');    // terça

        $this->setNow('2026-12-06 18:00:00'); // domingo
        $this->artisan('bookings:send-reminders')->assertSuccessful();
        $this->artisan('bookings:send-reminders')->assertSuccessful();

        Notification::assertSentToTimes($tomorrow->customer, BookingReminder::class, 1);
        $this->assertNotNull($tomorrow->fresh()->reminder_sent_at);
        $this->assertNull($later->fresh()->reminder_sent_at);
    }

    // ── Mensagens ───────────────────────────────────────────────────

    public function test_customer_late_notice_reaches_owner(): void
    {
        $booking = $this->booking();

        $message = (new SendBookingMessage)->handle($booking, Party::Customer, '', 10);

        $this->assertSame('Vou atrasar cerca de 10 minutos.', $message->body);
        Notification::assertSentTo($this->business->owner, NewBookingMessage::class);
    }

    public function test_owner_message_reaches_customer_and_invalid_messages_fail(): void
    {
        $booking = $this->booking();
        (new SendBookingMessage)->handle($booking, Party::Owner, 'Vou atrasar 20 min, desculpe.');
        Notification::assertSentTo($booking->customer, NewBookingMessage::class);

        $this->expectException(ValidationException::class);
        (new SendBookingMessage)->handle($booking, Party::Customer, '   ');
    }

    public function test_messages_from_customer_page_and_owner_reads_them(): void
    {
        $booking = $this->booking();

        Volt::test('booking.show', ['token' => $booking->manage_token])
            ->call('sendMessage', 15)
            ->set('message', 'Estou a caminho!')
            ->call('sendMessage')
            ->assertHasNoErrors();

        $this->assertSame(2, $booking->messages()->count());

        $this->actingAs($this->business->owner);
        Volt::test('bookings.index')
            ->set('date', '2026-12-07')
            ->call('openChat', $booking->id)
            ->set('reply', 'Sem problema!')
            ->call('sendReply')
            ->assertHasNoErrors();

        $this->assertSame(0, $booking->messages()->where('sender', 'customer')->whereNull('read_at')->count());
        $this->assertSame(3, $booking->messages()->count());
    }

    // ── Remarcar ────────────────────────────────────────────────────

    public function test_customer_can_reschedule_keeping_the_code(): void
    {
        $booking = $this->booking('2026-12-07 09:00');
        $code = $booking->code;

        Volt::test('booking.show', ['token' => $booking->manage_token])
            ->call('startReschedule')
            ->call('pickDate', '2026-12-08')
            ->set('newTime', '11:00')
            ->call('reschedule')
            ->assertHasNoErrors();

        $booking->refresh();
        $this->assertSame('2026-12-08 11:00', $booking->starts_at->format('Y-m-d H:i'));
        $this->assertSame('2026-12-08 11:30', $booking->ends_at->format('Y-m-d H:i'));
        $this->assertSame($code, $booking->code);
        Notification::assertSentTo($booking->customer, BookingRescheduled::class);
        Notification::assertSentTo($this->business->owner, BookingRescheduled::class);
    }

    public function test_reschedule_respects_availability_and_deadline(): void
    {
        $booking = $this->booking('2026-12-07 09:00');
        $this->booking('2026-12-07 11:00'); // outra pessoa

        try {
            (new RescheduleBooking)->handle($booking, CarbonImmutable::parse('2026-12-07 11:00'));
            $this->fail('Devia recusar um horário ocupado.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reschedule', $e->errors());
        }

        // Pode mover para um horário que se sobrepõe ao seu próprio horário atual.
        (new RescheduleBooking)->handle($booking, CarbonImmutable::parse('2026-12-07 09:15'));
        $this->assertSame('09:15', $booking->fresh()->starts_at->format('H:i'));

        $this->setNow('2026-12-07 08:00:00'); // a menos de 2h
        $this->expectException(ValidationException::class);
        (new RescheduleBooking)->handle($booking->fresh(), CarbonImmutable::parse('2026-12-07 14:00'));
    }
}
