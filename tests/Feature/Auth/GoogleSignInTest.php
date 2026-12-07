<?php

namespace Tests\Feature\Auth;

use App\Actions\CreateBooking;
use App\Models\Booking;
use App\Models\Business;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as GoogleUser;
use Livewire\Volt\Volt;
use Mockery;
use Tests\TestCase;

class GoogleSignInTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-12-04 10:00:00'); // sexta
        Carbon::setTestNow('2026-12-04 10:00:00');
        config(['services.google.client_id' => 'id-teste', 'services.google.client_secret' => 'segredo-teste']);
    }

    /** No regresso, o Google devolve esta conta. */
    private function google(string $email = 'maria@gmail.com', string $id = 'g-123', string $name = 'Maria Costa', bool $verified = true): void
    {
        $user = (new GoogleUser)->setRaw(['email_verified' => $verified])->map([
            'id' => $id, 'name' => $name, 'email' => $email, 'avatar' => null,
        ]);

        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('user')->andReturn($user);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
    }

    public function test_button_only_appears_when_configured(): void
    {
        $this->get(route('login'))->assertSee('Continuar com Google');

        config(['services.google.client_id' => null]);
        $this->get(route('login'))->assertDontSee('Continuar com Google');
        $this->get(route('auth.google'))->assertNotFound();
    }

    public function test_first_time_creates_a_verified_client_account(): void
    {
        $this->google('Maria@Gmail.com');

        $this->get(route('auth.google.callback'))->assertRedirect(route('client.home', absolute: false));

        $user = User::sole();
        $this->assertAuthenticatedAs($user);
        $this->assertTrue($user->isClient());
        $this->assertSame('maria@gmail.com', $user->email);
        $this->assertSame('Maria Costa', $user->name);
        $this->assertSame('g-123', $user->google_id);
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertNull($user->password);
    }

    public function test_next_time_enters_the_same_account(): void
    {
        $user = User::factory()->client()->create(['google_id' => 'g-123', 'email' => 'antigo@gmail.com']);
        $this->google('novo@gmail.com');

        $this->get(route('auth.google.callback'));

        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, User::count());
    }

    public function test_existing_owner_with_the_same_email_is_linked_and_goes_to_the_dashboard(): void
    {
        $owner = Business::factory()->create()->owner;
        $this->google($owner->email);

        $this->get(route('auth.google.callback'))->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($owner);
        $this->assertSame('g-123', $owner->fresh()->google_id);
        $this->assertNotNull($owner->fresh()->password);
    }

    public function test_an_unconfirmed_account_with_the_email_loses_its_old_access(): void
    {
        // Alguém criou conta com o email de outra pessoa e não o confirmou.
        $squatter = User::factory()->client()->unverified()->create(['email' => 'maria@gmail.com', 'phone' => '923111222', 'phone_verified_at' => now()]);
        $this->google();

        $this->get(route('auth.google.callback'));

        $squatter->refresh();
        $this->assertAuthenticatedAs($squatter);
        $this->assertNull($squatter->password);
        $this->assertNull($squatter->phone_verified_at);
        $this->assertTrue($squatter->hasVerifiedEmail());
    }

    public function test_old_bookings_with_the_email_come_along(): void
    {
        $business = Business::factory()->create();
        $business->workingHours()->create(['weekday' => 1, 'opens_at' => '08:00', 'closes_at' => '12:00']);
        $service = $business->services()->create(['name' => 'Corte', 'duration_minutes' => 30, 'price' => 3000]);
        $old = app(CreateBooking::class)->handle($business, [$service->id], CarbonImmutable::parse('2026-12-07 11:00'),
            ['name' => 'Maria', 'phone' => '923111222', 'email' => 'maria@gmail.com'], true);

        $this->google();
        $this->get(route('auth.google.callback'));

        $this->assertSame(auth()->id(), $old->fresh()->user_id);
    }

    public function test_failures_go_back_to_login_with_a_message(): void
    {
        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('user')->andThrow(new InvalidStateException);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $this->get(route('auth.google.callback'))->assertRedirect(route('login'))->assertSessionHasErrors('google');
        $this->assertGuest();

        $this->google(verified: false);
        $this->get(route('auth.google.callback'))->assertSessionHasErrors('google');
        $this->assertSame(0, User::count());
    }

    public function test_booking_choice_survives_the_trip_to_google(): void
    {
        $business = Business::factory()->create();
        $business->workingHours()->create(['weekday' => 1, 'opens_at' => '08:00', 'closes_at' => '12:00']);
        $service = $business->services()->create(['name' => 'Corte', 'duration_minutes' => 30, 'price' => 3000]);

        Volt::test('booking.create', ['business' => $business])
            ->call('toggleService', $service->id)
            ->call('goToSchedule')
            ->call('selectTime', '09:00')
            ->call('goToDetails')
            ->set('notes', 'Cabelo curto')
            ->call('continueWithGoogle')
            ->assertRedirect(route('auth.google'));

        $this->google();
        $this->get(route('auth.google.callback'))->assertRedirect(url($business->slug));

        Volt::test('booking.create', ['business' => $business])
            ->assertSet('step', 3)
            ->assertSet('selected', [$service->id])
            ->assertSet('time', '09:00')
            ->assertSet('notes', 'Cabelo curto')
            ->set('phone', '923 111 222')
            ->set('accept', true)
            ->call('confirm')
            ->assertHasNoErrors();

        $this->assertSame(auth()->id(), Booking::sole()->user_id);
    }
}
