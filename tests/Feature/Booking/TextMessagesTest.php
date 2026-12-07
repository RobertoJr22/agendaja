<?php

namespace Tests\Feature\Booking;

use App\Actions\CreateBooking;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Service;
use App\Services\Messaging\Messenger;
use App\Services\Messaging\TwilioMessenger;
use App\Support\Phone;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Avisos por SMS/WhatsApp (com o driver "array", que guarda as mensagens em memória). */
class TextMessagesTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setNow('2026-12-04 10:00:00'); // sexta
        $this->business = Business::factory()->create(['name' => 'Barbearia Kilamba', 'phone' => '923000000']);
        $this->business->owner->update(['phone' => null]);
        $this->business->workingHours()->create(['weekday' => 1, 'opens_at' => '08:00', 'closes_at' => '18:00']);
        $this->service = $this->business->services()->create(['name' => 'Corte', 'duration_minutes' => 30, 'price' => 3000]);
    }

    private function setNow(string $now): void
    {
        CarbonImmutable::setTestNow($now);
        Carbon::setTestNow($now);
    }

    private function messenger()
    {
        return app(Messenger::class);
    }

    private function book(string $start = '2026-12-07 09:00', ?string $email = null): Booking
    {
        return app(CreateBooking::class)->handle($this->business, [$this->service->id], CarbonImmutable::parse($start),
            ['name' => 'Maria Costa', 'phone' => '923 111 222', 'email' => $email], true);
    }

    public function test_client_and_owner_get_a_text_when_booking(): void
    {
        $booking = $this->book();

        $client = $this->messenger()->to('+244923111222');
        $this->assertCount(1, $client);
        $this->assertStringContainsString('Marcação confirmada em Barbearia Kilamba: seg, 7/12 às 09:00 (Corte)', $client[0]);
        $this->assertStringContainsString($booking->manage_token, $client[0]);

        // O dono não tem telefone na conta: vai para o telefone do negócio.
        $owner = $this->messenger()->to('+244923000000');
        $this->assertStringContainsString('Nova marcação: Maria Costa (923111222), seg, 7/12 às 09:00', $owner[0]);
    }

    public function test_texts_can_be_turned_off(): void
    {
        config(['messaging.notify_owner' => false]);
        $this->book();
        $this->assertSame([], $this->messenger()->to('+244923000000'));
        $this->assertCount(1, $this->messenger()->to('+244923111222'));

        config(['messaging.notifications' => false]);
        $this->book('2026-12-07 10:00');
        $this->assertCount(1, $this->messenger()->to('+244923111222'));
    }

    public function test_reminders_the_day_before_and_a_few_hours_before(): void
    {
        $booking = $this->book('2026-12-07 15:00');

        $this->setNow('2026-12-06 18:00:00');
        $this->artisan('bookings:send-reminders')->assertSuccessful();
        $this->assertStringStartsWith('Lembrete: amanhã às 15:00 em Barbearia Kilamba', $this->messenger()->to('+244923111222')[1]);

        // Ainda cedo para o lembrete do próprio dia.
        $this->setNow('2026-12-07 12:30:00');
        $this->artisan('bookings:send-reminders');
        $this->assertCount(2, $this->messenger()->to('+244923111222'));

        $this->setNow('2026-12-07 13:10:00');
        $this->artisan('bookings:send-reminders');
        $this->artisan('bookings:send-reminders');
        $texts = $this->messenger()->to('+244923111222');
        $this->assertCount(3, $texts);
        $this->assertStringStartsWith('Hoje às 15:00: Esperamos por si em Barbearia Kilamba.', $texts[2]);
        $this->assertNotNull($booking->fresh()->reminder_soon_sent_at);
    }

    public function test_no_same_day_reminder_for_a_booking_made_just_now(): void
    {
        $this->setNow('2026-12-07 13:30:00');
        $this->book('2026-12-07 15:00');

        $this->artisan('bookings:send-reminders');

        $this->assertCount(1, $this->messenger()->to('+244923111222')); // só a confirmação
    }

    public function test_twilio_sends_plain_sms_and_whatsapp(): void
    {
        Http::fake(['api.twilio.com/*' => Http::response(['sid' => 'SM1'], 201)]);
        $config = ['sid' => 'AC123', 'token' => 'secret', 'sms_from' => 'AgendaJa', 'whatsapp_from' => '+14155238886'];

        (new TwilioMessenger($config, 'sms', true))->send('+244923111222', 'Marcação às 09:00 em Barbearia Kilamba');
        (new TwilioMessenger($config, 'whatsapp', true))->send('+244923111222', 'Marcação às 09:00');

        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.twilio.com/2010-04-01/Accounts/AC123/Messages.json'
            && $r['To'] === '+244923111222' && $r['From'] === 'AgendaJa' && $r['Body'] === 'Marcacao as 09:00 em Barbearia Kilamba');
        Http::assertSent(fn (Request $r) => $r['To'] === 'whatsapp:+244923111222' && $r['From'] === 'whatsapp:+14155238886' && $r['Body'] === 'Marcação às 09:00');
    }

    public function test_twilio_without_configuration_fails_but_the_booking_stays(): void
    {
        $this->app->singleton(Messenger::class, fn () => new TwilioMessenger([], 'sms', true));

        $booking = $this->book();

        $this->assertModelExists($booking);
    }

    public function test_phone_numbers(): void
    {
        $this->assertSame('+244923111222', Phone::e164('923 111 222'));
        $this->assertSame('+244923111222', Phone::e164('+244 923-111-222'));
        $this->assertSame('+244923111222', Phone::e164('00244923111222'));
        $this->assertSame('+351912345678', Phone::e164('+351 912 345 678'));
        $this->assertNull(Phone::e164('123'));

        $this->assertTrue(Phone::isMobile('923 111 222'));
        $this->assertTrue(Phone::isMobile('+244923111222'));
        $this->assertFalse(Phone::isMobile('222 123 456'));
        $this->assertFalse(Phone::isMobile('92311'));
    }
}
