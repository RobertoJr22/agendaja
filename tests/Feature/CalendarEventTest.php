<?php

namespace Tests\Feature;

use App\Actions\CreateBooking;
use App\Actions\ManageBooking;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Service;
use App\Notifications\BookingConfirmed;
use App\Notifications\BookingRescheduled;
use App\Support\CalendarEvent;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** «Adicionar ao calendário» (App\Support\CalendarEvent). */
class CalendarEventTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private Service $haircut;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-12-04 10:00:00'); // sexta
        Carbon::setTestNow('2026-12-04 10:00:00');
        Notification::fake();

        $this->business = Business::factory()->create(['name' => 'Barbearia Estilo', 'address' => 'Rua Direita, 12', 'phone' => '923000111']);
        $this->business->workingHours()->create(['weekday' => 1, 'opens_at' => '08:00', 'closes_at' => '17:00']);
        $this->haircut = Service::factory()->for($this->business)->create(['name' => 'Corte', 'duration_minutes' => 30, 'price' => 5000]);
    }

    private function book(): Booking
    {
        return (new CreateBooking)->handle(
            $this->business->fresh(), [$this->haircut->id], CarbonImmutable::parse('2026-12-07 09:00'),
            ['name' => 'João', 'phone' => '923111222', 'email' => 'joao@exemplo.test'], true,
        );
    }

    public function test_ics_file_has_the_booking(): void
    {
        $booking = $this->book();

        $response = $this->get(route('booking.calendar', $booking->manage_token))->assertOk();
        $this->assertStringStartsWith('text/calendar', $response->headers->get('content-type'));

        $ics = $response->getContent();
        $this->assertStringContainsString("BEGIN:VCALENDAR\r\n", $ics);
        $this->assertStringContainsString('UID:'.$booking->code.'@agendaja', $ics);
        $this->assertStringContainsString('DTSTART:20261207T080000Z', $ics); // 09:00 em Luanda = 08:00 UTC
        $this->assertStringContainsString('DTEND:20261207T083000Z', $ics);
        $this->assertStringContainsString('SUMMARY:Corte · Barbearia Estilo', $ics);
        $this->assertStringContainsString('LOCATION:Barbearia Estilo\, Rua Direita\, 12', $ics);
        $this->assertStringContainsString('TRIGGER:-PT1H', $ics);

        foreach (explode("\r\n", $ics) as $line) {
            $this->assertLessThanOrEqual(75, strlen($line));
        }

        $this->get('/marcacao/'.str_repeat('x', 48).'/calendario.ics')->assertNotFound();
    }

    public function test_google_link_and_button_only_for_upcoming_confirmed(): void
    {
        $booking = $this->book();

        $url = CalendarEvent::googleUrl($booking);
        $this->assertStringContainsString('calendar.google.com', $url);
        $this->assertStringContainsString('dates=20261207T080000Z%2F20261207T083000Z', $url);

        $this->get(route('booking.show', $booking->manage_token))->assertSee('Adicionar ao calendário')->assertSee(route('booking.calendar', $booking->manage_token));

        (new ManageBooking)->cancelByCustomer($booking);
        $this->assertFalse(CalendarEvent::available($booking->fresh()));
        $this->get(route('booking.show', $booking->manage_token))->assertDontSee('Adicionar ao calendário');
    }

    public function test_confirmation_and_reschedule_emails_carry_the_ics(): void
    {
        $booking = $this->book();

        Notification::assertSentTo($booking->customer, BookingConfirmed::class, function ($n) use ($booking) {
            $attachment = $n->toMail($booking->customer)->rawAttachments[0] ?? null;

            return $attachment && str_ends_with($attachment['name'], '.ics') && str_contains($attachment['data'], 'UID:'.$booking->code);
        });

        $mail = (new BookingRescheduled($booking, 'ontem'))->toMail($booking->customer);
        $this->assertCount(1, $mail->rawAttachments);

        $mail = (new BookingRescheduled($booking, 'ontem', forOwner: true))->toMail($this->business->owner);
        $this->assertCount(0, $mail->rawAttachments);
    }
}
