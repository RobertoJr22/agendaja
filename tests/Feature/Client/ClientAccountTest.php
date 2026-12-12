<?php

namespace Tests\Feature\Client;

use App\Actions\CreateBooking;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Livewire\Volt\Volt;
use Tests\TestCase;

class ClientAccountTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private Service $service;

    private User $client;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-12-04 10:00:00'); // sexta
        Carbon::setTestNow('2026-12-04 10:00:00');
        Notification::fake();

        $this->business = Business::factory()->create(['slug' => 'barbearia-kilamba', 'cancel_deadline_minutes' => 60]);
        $this->business->workingHours()->create(['weekday' => 1, 'opens_at' => '08:00', 'closes_at' => '12:00']);
        $this->service = Service::factory()->for($this->business)->create(['name' => 'Corte simples', 'duration_minutes' => 30, 'price' => 3000]);
        $this->client = User::factory()->client()->create(['name' => 'Maria Costa', 'phone' => '923111222', 'email' => 'maria@exemplo.ao']);
    }

    private function bookFor(?User $user, string $start = '2026-12-07 09:00', string $phone = '923111222', string $email = 'maria@exemplo.ao'): Booking
    {
        return app(CreateBooking::class)->handle($this->business, [$this->service->id], CarbonImmutable::parse($start),
            ['name' => 'Maria Costa', 'phone' => $phone, 'email' => $email], true, null, $user);
    }

    public function test_client_registers_with_phone_and_lands_in_client_area(): void
    {
        Volt::test('auth.register')
            ->assertSet('type', 'client')
            ->set('name', 'Paulo Neto')
            ->set('phone', '+244 924 555 666')
            ->set('email', 'paulo@exemplo.ao')
            ->set('password', 'password')
            ->set('password_confirmation', 'password')
            ->call('register')
            ->assertHasNoErrors()
            ->assertRedirect(route('client.home', absolute: false));

        $user = User::where('email', 'paulo@exemplo.ao')->sole();
        $this->assertTrue($user->isClient());
        $this->assertSame('924555666', $user->phone);
    }

    public function test_each_account_type_stays_in_its_area(): void
    {
        $this->actingAs($this->client)->get(route('dashboard'))->assertRedirect(route('client.home'));
        $this->actingAs($this->client)->get(route('business.setup'))->assertRedirect(route('client.home'));
        $this->actingAs($this->client)->get(route('settings.profile'))->assertOk(); // definições são de todos
        $this->actingAs($this->client)->get(route('client.home'))->assertOk()->assertSee('Olá, Maria');

        $this->actingAs($this->business->owner)->get(route('client.home'))->assertRedirect(route('dashboard'));
    }

    public function test_logged_in_client_books_with_prefilled_data(): void
    {
        $this->actingAs($this->client);

        $component = Volt::test('booking.create', ['business' => $this->business])
            ->assertSet('name', 'Maria Costa')
            ->assertSet('phone', '923111222')
            ->call('toggleService', $this->service->id)
            ->call('goToSchedule')
            ->call('selectTime', '09:00')
            ->call('goToDetails')
            ->assertSee('A marcar com a sua conta')
            ->set('accept', true)
            ->call('confirm')
            ->assertHasNoErrors();

        $booking = Booking::sole();
        $this->assertSame($this->client->id, $booking->user_id);
        $this->assertSame('maria@exemplo.ao', $booking->customer->email);
        $component->assertRedirect(route('client.home', ['nova' => $booking->id]));
    }

    public function test_existing_client_logs_in_inside_the_booking(): void
    {
        Volt::test('booking.create', ['business' => $this->business])
            ->call('toggleService', $this->service->id)
            ->call('goToSchedule')
            ->call('selectTime', '09:00')
            ->call('goToDetails')
            ->set('authMode', 'login')
            ->set('loginEmail', 'maria@exemplo.ao')
            ->set('loginPassword', 'errada')
            ->set('accept', true)
            ->call('confirm')
            ->assertHasErrors('loginEmail')
            ->set('loginPassword', 'password')
            ->call('confirm')
            ->assertHasNoErrors();

        $this->assertSame($this->client->id, Booking::sole()->user_id);
    }

    public function test_business_account_cannot_book_as_a_client(): void
    {
        $this->actingAs(Business::factory()->create()->owner);

        Volt::test('booking.create', ['business' => $this->business])
            ->call('toggleService', $this->service->id)
            ->call('goToSchedule')
            ->call('selectTime', '09:00')
            ->call('goToDetails')
            ->set('accept', true)
            ->call('confirm')
            ->assertHasErrors('account');

        $this->assertSame(0, Booking::count());
    }

    public function test_client_area_lists_upcoming_and_history(): void
    {
        $upcoming = $this->bookFor($this->client);
        $past = $this->bookFor($this->client, '2026-12-07 10:00');
        $past->update(['starts_at' => '2026-11-30 09:00', 'ends_at' => '2026-11-30 09:30', 'occupied_until' => '2026-11-30 09:30', 'status' => BookingStatus::Completed]);
        $other = $this->bookFor(null, '2026-12-07 11:00', '924000000', 'outra@exemplo.ao');

        $this->actingAs($this->client);

        $page = Volt::test('client.bookings');

        $this->assertSame([$upcoming->id], $page->instance()->upcoming->pluck('id')->all());
        $this->assertSame([$past->id], $page->instance()->history->pluck('id')->all());
        $page->assertSee('wire:key="bc-'.$upcoming->id.'"', false)
            ->assertDontSee('wire:key="bc-'.$other->id.'"', false)
            ->call('setTab', 'historico')
            ->assertSee('wire:key="bc-'.$past->id.'"', false)
            ->assertDontSee('wire:key="bc-'.$upcoming->id.'"', false);
    }

    public function test_booking_links_open_inside_the_client_area(): void
    {
        $booking = $this->bookFor($this->client);
        $guest = $this->bookFor(null, '2026-12-07 11:00', '924000000', 'outra@exemplo.ao');

        // Sem sessão: a página da marcação abre e convida a criar conta.
        $this->get(route('booking.show', $booking->manage_token))->assertOk()->assertSee('Abrir as minhas marcações')->assertDontSee('Guarde este link');
        $this->get(route('booking.show', $guest->manage_token))->assertOk()->assertSee('Criar conta');

        // Com sessão: vai direto para «Marcações», com a marcação aberta.
        $this->actingAs($this->client)->get(route('booking.show', $booking->manage_token))
            ->assertRedirect(route('client.home', ['ver' => $booking->id]));
        $this->get(route('client.home', ['ver' => $booking->id]))->assertOk()->assertSee('aria-expanded="true"', false);

        // A marcação de outra pessoa não é desviada.
        $this->get(route('booking.show', $guest->manage_token))->assertOk();
    }

    public function test_card_expands_and_manages_the_booking(): void
    {
        $booking = $this->bookFor($this->client);
        $this->actingAs($this->client);

        Volt::test('client.booking-card', ['booking' => $booking])
            ->assertDontSee('Vou atrasar')
            ->call('toggle')
            ->assertSee('Vou atrasar')
            ->set('message', 'Posso levar o meu filho?')
            ->call('sendMessage')
            ->assertHasNoErrors()
            ->call('startReschedule')
            ->set('newTime', '10:00')
            ->call('reschedule')
            ->assertHasNoErrors()
            ->assertSee('Remarcada para');

        $booking->refresh();
        $this->assertSame('10:00', $booking->starts_at->format('H:i'));
        $this->assertSame(1, $booking->messages()->count());

        Volt::test('client.booking-card', ['booking' => $booking, 'open' => true])
            ->call('cancel')
            ->assertDispatched('booking-changed');

        $this->assertSame(BookingStatus::Cancelled, $booking->fresh()->status);
    }

    public function test_client_cannot_open_someone_elses_card(): void
    {
        $booking = $this->bookFor(null, '2026-12-07 11:00', '924000000', 'outra@exemplo.ao');
        $this->actingAs($this->client);

        Volt::test('client.booking-card', ['booking' => $booking])->assertForbidden();
    }

    public function test_old_bookings_are_claimed_with_code_and_phone(): void
    {
        $old = $this->bookFor(null, '2026-12-07 09:00', '923999888', 'antigo@exemplo.ao');
        $this->actingAs($this->client);

        Volt::test('client.bookings')
            ->set('claimCode', $old->code)
            ->set('claimPhone', '923 000 000')
            ->call('claim')
            ->assertHasErrors('claimCode')
            ->set('claimPhone', '923 999 888')
            ->call('claim')
            ->assertHasNoErrors()
            ->assertSee('wire:key="bc-'.$old->id.'"', false);

        $this->assertSame($this->client->id, $old->fresh()->user_id);
    }

    public function test_old_bookings_with_same_email_are_claimed_when_email_is_verified(): void
    {
        $old = $this->bookFor(null, '2026-12-07 09:00', '923999888', 'Maria@Exemplo.ao');
        $notMine = $this->bookFor(null, '2026-12-07 10:00', '924000000', 'outra@exemplo.ao');

        event(new Verified($this->client));

        $this->assertSame($this->client->id, $old->fresh()->user_id);
        $this->assertNull($notMine->fresh()->user_id);
    }

    public function test_unverified_email_does_not_claim_bookings(): void
    {
        $this->client->forceFill(['email_verified_at' => null])->save();
        $old = $this->bookFor(null, '2026-12-07 09:00', '923999888', 'maria@exemplo.ao');

        event(new Verified($this->client));

        $this->assertNull($old->fresh()->user_id);
    }

    public function test_favorites_are_toggled_and_listed(): void
    {
        $this->actingAs($this->client);

        Volt::test('booking.create', ['business' => $this->business])
            ->call('toggleFavorite')
            ->call('toggleFavorite', $this->service->id);

        $this->assertSame(2, $this->client->favorites()->count());

        Volt::test('client.favorites')
            ->assertSee($this->business->name)
            ->assertSee('Corte simples')
            ->call('remove', $this->business->id, $this->service->id)
            ->assertDontSee('Corte simples');

        $this->assertSame(1, $this->client->favorites()->count());
    }

    public function test_book_again_preselects_services(): void
    {
        $this->actingAs($this->client);

        $this->get(route('booking.public', $this->business))->assertOk()->assertDontSee('aria-pressed="true"', false);
        $this->get(route('booking.public', $this->business).'?servicos='.$this->service->id)->assertOk()->assertSee('aria-pressed="true"', false);
    }

    public function test_client_updates_profile_phone(): void
    {
        $this->actingAs($this->client);

        Volt::test('settings.profile')
            ->set('phone', '931 222 333')
            ->call('saveProfile')
            ->assertHasNoErrors();

        $this->assertSame('931222333', $this->client->fresh()->phone);
    }
}
