<?php

namespace Tests\Feature;

use App\Actions\CreateBooking;
use App\Actions\SendBookingMessage;
use App\Enums\Party;
use App\Models\Booking;
use App\Models\BookingMessage;
use App\Models\Business;
use App\Models\Service;
use App\Notifications\NewBookingMessage;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;
use Tests\TestCase;

/** Notas de voz nas mensagens da marcação: privadas, até 60 s, nos dois sentidos. */
class VoiceMessageTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-12-04 10:00:00');
        Carbon::setTestNow('2026-12-04 10:00:00');
        Notification::fake();
        Storage::fake('local');

        $this->business = Business::factory()->create(['slug' => 'kilamba']);
        $this->business->workingHours()->create(['weekday' => 1, 'opens_at' => '08:00', 'closes_at' => '12:00']);
        $service = Service::factory()->for($this->business)->create(['duration_minutes' => 30]);
        $this->booking = app(CreateBooking::class)->handle($this->business, [$service->id], CarbonImmutable::parse('2026-12-07 09:00'),
            ['name' => 'Maria Costa', 'phone' => '923111222', 'email' => 'maria@exemplo.ao'], true);
    }

    private function audio(): UploadedFile
    {
        return UploadedFile::fake()->create('voz.webm', 40, 'audio/webm');
    }

    public function test_customer_sends_a_voice_note_and_the_owner_is_told(): void
    {
        Volt::test('booking.show', ['token' => $this->booking->manage_token])
            ->set('voice', $this->audio())
            ->call('sendVoice', 12)
            ->assertHasNoErrors()
            ->assertSee('<audio', false);

        $message = BookingMessage::sole();
        $this->assertSame(12, $message->audio_seconds);
        $this->assertSame('🎤 Nota de voz (12 s)', $message->body);
        Storage::disk('local')->assertExists($message->audio_path);
        Notification::assertSentTo($this->business->owner, NewBookingMessage::class);
    }

    public function test_the_audio_needs_the_signed_link(): void
    {
        $message = app(SendBookingMessage::class)->voice($this->booking, Party::Customer, $this->audio(), 5);

        $this->get($message->audioUrl())->assertOk();
        $this->get('/voz/'.$message->id)->assertForbidden();
    }

    public function test_owner_replies_with_voice(): void
    {
        $this->actingAs($this->business->owner);

        Volt::test('bookings.index')
            ->call('openChat', $this->booking->id)
            ->set('voice', $this->audio())
            ->call('sendOwnerVoice', 8)
            ->assertHasNoErrors();

        $this->assertSame(Party::Owner, BookingMessage::sole()->sender);
    }

    public function test_too_long_or_cancelled_is_refused(): void
    {
        try {
            app(SendBookingMessage::class)->voice($this->booking, Party::Customer, $this->audio(), 120);
            $this->fail('Devia recusar 120 s.');
        } catch (ValidationException) {
        }

        $this->booking->update(['status' => 'cancelled']);
        $this->expectException(ValidationException::class);
        app(SendBookingMessage::class)->voice($this->booking, Party::Customer, $this->audio(), 5);
    }
}
