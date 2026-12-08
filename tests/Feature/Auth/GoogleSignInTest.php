<?php

namespace Tests\Feature\Auth;

use App\Actions\CreateBooking;
use App\Enums\AccountType;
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
        $provider->shouldReceive('redirect')->andReturn(redirect('https://accounts.google.com/o/oauth2/auth'));
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
    }

    /** Vai ao Google a partir do registo, com o tipo escolhido. */
    private function fromRegister(string $type): void
    {
        $this->from(route('register', ['tipo' => $type]))->get(route('auth.google', ['tipo' => $type, 'registo' => 1]))
            ->assertRedirect('https://accounts.google.com/o/oauth2/auth');
    }

    public function test_register_as_client_with_an_email_of_a_business_account_shows_an_alert(): void
    {
        $owner = Business::factory()->create()->owner;
        $this->google($owner->email);

        $this->fromRegister('client');
        $this->get(route('auth.google.callback'))
            ->assertRedirect(route('register', ['tipo' => 'client']))
            ->assertSessionHas('google_error', fn ($m) => str_contains($m, 'já está associado a uma conta Empresa'));

        $this->assertGuest();
        $this->assertNull($owner->fresh()->google_id);
        $this->followingRedirects()->get(route('register', ['tipo' => 'client']))->assertOk();
    }

    public function test_register_as_business_with_an_email_of_a_client_account_shows_an_alert(): void
    {
        $client = User::factory()->client()->create(['email' => 'maria@gmail.com']);
        $this->google();

        $this->fromRegister('business');
        $this->get(route('auth.google.callback'))
            ->assertRedirect(route('register', ['tipo' => 'business']))
            ->assertSessionHas('google_error', fn ($m) => str_contains($m, 'já está associado a uma conta Cliente'));

        $this->assertGuest();
        $this->assertNull($client->fresh()->google_id);
    }

    public function test_the_alert_is_shown_on_the_register_page(): void
    {
        $this->withSession(['google_error' => 'O email x já está associado a uma conta Empresa.'])
            ->get(route('register', ['tipo' => 'client']))
            ->assertSee('O email x já está associado a uma conta Empresa.');
    }

    public function test_register_as_business_creates_a_business_account(): void
    {
        $this->google('dono@gmail.com');

        $this->fromRegister('business');
        $this->get(route('auth.google.callback'))->assertRedirect(route('dashboard', absolute: false));

        $user = User::sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame(AccountType::Business, $user->account_type);
    }

    public function test_register_with_an_existing_account_of_the_same_type_does_not_sign_in(): void
    {
        $client = User::factory()->client()->create(['email' => 'maria@gmail.com', 'google_id' => 'g-123']);
        $this->google();

        $this->fromRegister('client');
        $this->get(route('auth.google.callback'))
            ->assertRedirect(route('register', ['tipo' => 'client']))
            ->assertSessionHas('google_error', fn ($m) => str_contains($m, 'Já existe uma conta associada a esse email'));

        $this->assertGuest();

        // Pela página "Entrar", a mesma conta entra.
        $this->google();
        $this->from(route('login'))->get(route('auth.google'));
        $this->get(route('auth.google.callback'))->assertRedirect(route('client.home', absolute: false));
        $this->assertAuthenticatedAs($client);
    }

    public function test_booking_with_an_existing_client_account_signs_in(): void
    {
        $client = User::factory()->client()->create(['email' => 'maria@gmail.com']);
        $this->google();

        $this->get(route('auth.google', ['tipo' => 'client']));
        $this->get(route('auth.google.callback'));

        $this->assertAuthenticatedAs($client);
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

        $this->get(route('auth.google.callback'))->assertRedirect(route('login'))->assertSessionHas('google_error');
        $this->assertGuest();

        $this->google(verified: false);
        $this->get(route('auth.google.callback'))->assertSessionHas('google_error');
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
            ->assertRedirect(route('auth.google', ['tipo' => 'client']));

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
