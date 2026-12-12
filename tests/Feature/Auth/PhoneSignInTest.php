<?php

namespace Tests\Feature\Auth;

use App\Actions\CreateBooking;
use App\Models\Booking;
use App\Models\Business;
use App\Models\PhoneCode;
use App\Models\User;
use App\Services\Messaging\Messenger;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Livewire\Volt\Volt;
use Tests\TestCase;

class PhoneSignInTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '923 111 222';

    private const TO = '+244923111222';

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-12-04 10:00:00'); // sexta
        Carbon::setTestNow('2026-12-04 10:00:00');
    }

    /** O último código enviado para o número (lido da mensagem). */
    private function lastCode(): string
    {
        $texts = app(Messenger::class)->to(self::TO);
        preg_match('/código é (\d{6})/u', end($texts), $m);

        return $m[1];
    }

    public function test_first_time_creates_a_client_account_with_just_the_phone(): void
    {
        $page = Volt::test('auth.login')
            ->assertSet('mode', 'phone')
            ->set('phone', self::PHONE)
            ->call('sendCode')
            ->assertHasNoErrors()
            ->assertSet('codeSent', true);

        $this->assertStringContainsString('AgendaJá: o seu código é', app(Messenger::class)->to(self::TO)[0]);

        // Primeira vez: falta o nome; o código continua a valer.
        $page->set('code', $this->lastCode())->call('loginWithPhone')->assertHasErrors('name');
        $this->assertGuest();

        $page->set('name', 'Maria Costa')->call('loginWithPhone')->assertHasNoErrors()->assertRedirect(route('client.home'));

        $user = User::sole();
        $this->assertAuthenticatedAs($user);
        $this->assertTrue($user->isClient());
        $this->assertSame('923111222', $user->phone);
        $this->assertNotNull($user->phone_verified_at);
        $this->assertNull($user->email);
        $this->assertNull($user->password);
    }

    public function test_next_time_enters_the_same_account_without_name(): void
    {
        $user = User::factory()->client()->create(['phone' => '923111222', 'phone_verified_at' => now(), 'email' => null]);

        $page = Volt::test('auth.login')->set('phone', '+244 923 111 222')->call('sendCode');
        $page->set('code', $this->lastCode())->call('loginWithPhone')->assertHasNoErrors();

        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, User::count());
    }

    public function test_wrong_codes_are_limited_and_codes_expire(): void
    {
        $page = Volt::test('auth.login')->set('phone', self::PHONE)->call('sendCode')->set('name', 'Maria');
        $right = $this->lastCode();
        $wrong = $right === '111111' ? '222222' : '111111';

        $page->set('code', $wrong)->call('loginWithPhone')->assertHasErrors(['code' => 'Código errado. Restam 4 tentativas.']);

        for ($i = 0; $i < 4; $i++) {
            $page->set('code', $wrong)->call('loginWithPhone');
        }

        // Esgotou as tentativas: nem o código certo serve.
        $page->set('code', $right)->call('loginWithPhone')->assertHasErrors('code');
        $this->assertGuest();

        // Código novo, mas expirado.
        $this->travel(61)->seconds();
        $page->call('sendCode');
        $this->travel(11)->minutes();
        $page->set('code', $this->lastCode())->call('loginWithPhone')->assertHasErrors(['code' => 'O código expirou ou não existe. Peça um novo.']);
        $this->assertGuest();
    }

    public function test_resend_waits_a_minute_and_only_the_last_code_counts(): void
    {
        $page = Volt::test('auth.login')->set('phone', self::PHONE)->call('sendCode');
        $first = $this->lastCode();

        $page->call('sendCode')->assertHasErrors('phone');
        $this->assertCount(1, app(Messenger::class)->to(self::TO));

        $this->travel(61)->seconds();
        $page->call('sendCode')->assertHasNoErrors();
        $this->assertSame(1, PhoneCode::whereNull('used_at')->count());

        if ($first !== $this->lastCode()) {
            $page->set('name', 'Maria')->set('code', $first)->call('loginWithPhone')->assertHasErrors('code');
        }
    }

    public function test_only_angolan_mobile_numbers(): void
    {
        Volt::test('auth.login')->set('phone', '222 123 456')->call('sendCode')->assertHasErrors('phone');
        Volt::test('auth.login')->set('phone', '9231')->call('sendCode')->assertHasErrors('phone');

        $this->assertSame([], app(Messenger::class)->sent);
    }

    public function test_an_email_account_with_the_same_phone_is_not_taken_over(): void
    {
        // Alguém criou conta com email e escreveu este número (não confirmado).
        $other = User::factory()->client()->create(['phone' => '923111222', 'email' => 'outro@exemplo.ao']);

        $page = Volt::test('auth.login')->set('phone', self::PHONE)->call('sendCode');
        $page->set('code', $this->lastCode())->set('name', 'Maria')->call('loginWithPhone')->assertHasNoErrors();

        $this->assertNotSame($other->id, auth()->id());
        $this->assertSame(2, User::count());
    }

    public function test_guest_books_with_phone_and_code_and_old_bookings_come_along(): void
    {
        $business = Business::factory()->create();
        $business->workingHours()->create(['weekday' => 1, 'opens_at' => '08:00', 'closes_at' => '12:00']);
        $service = $business->services()->create(['name' => 'Corte', 'duration_minutes' => 30, 'price' => 3000]);

        // Marcação antiga, ao balcão, com o mesmo telefone.
        $old = app(CreateBooking::class)->handle($business, [$service->id], CarbonImmutable::parse('2026-12-07 11:00'),
            ['name' => 'Maria', 'phone' => '923111222', 'email' => null], true);

        $page = Volt::test('booking.create', ['business' => $business])
            ->call('toggleService', $service->id)
            ->call('goToSchedule')
            ->call('selectTime', '09:00')
            ->call('goToDetails')
            ->assertSet('authMode', 'phone')
            ->assertSee('Enviar código')
            ->set('name', 'Maria Costa')
            ->set('phone', self::PHONE)
            ->set('accept', true);

        // Sem pedir o código não avança.
        $page->call('confirm')->assertHasErrors('phone');

        $page->call('sendPhoneCode')->assertSet('codeSent', true)
            ->set('phoneCode', $this->lastCode())
            ->call('confirm')
            ->assertHasNoErrors();

        $user = User::where('phone', '923111222')->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame($user->id, Booking::where('starts_at', '2026-12-07 09:00:00')->sole()->user_id);
        $this->assertSame($user->id, $old->fresh()->user_id);
    }

    public function test_phone_account_profile_without_email_and_creating_a_password(): void
    {
        $user = User::factory()->client()->create(['phone' => '923111222', 'phone_verified_at' => now(), 'email' => null, 'password' => null]);
        $this->actingAs($user);

        $this->get(route('client.home'))->assertOk()->assertDontSee('Confirme o seu email');

        Volt::test('settings.profile')
            ->assertSee('É o número com que entra na conta.')
            ->set('name', 'Maria Costa')
            ->set('phone', '924999999') // ignorado: o número é o da entrada
            ->set('email', '')
            ->call('saveProfile')
            ->assertHasNoErrors();

        Volt::test('settings.security')
            ->set('password', 'nova-palavra-1')
            ->set('password_confirmation', 'nova-palavra-1')
            ->call('savePassword')
            ->assertHasNoErrors();

        $user->refresh();
        $this->assertSame('Maria Costa', $user->name);
        $this->assertSame('923111222', $user->phone);
        $this->assertTrue(Hash::check('nova-palavra-1', $user->password));
    }

    public function test_register_page_creates_a_client_account_with_just_the_phone(): void
    {
        $page = Volt::test('auth.register')
            ->assertSet('type', 'client')
            ->assertSet('method', 'phone')
            ->assertSee('Com o telefone');

        // O nome vem primeiro.
        $page->set('phone', self::PHONE)->call('sendCode')->assertHasErrors('name');
        $this->assertSame([], app(Messenger::class)->sent);

        $page->set('name', 'Maria Costa')->call('sendCode')->assertHasNoErrors()->assertSet('codeSent', true)
            ->set('code', $this->lastCode())
            ->call('registerWithPhone')
            ->assertHasNoErrors()
            ->assertRedirect(route('client.home'));

        $user = User::sole();
        $this->assertAuthenticatedAs($user);
        $this->assertTrue($user->isClient());
        $this->assertSame('Maria Costa', $user->name);
        $this->assertNotNull($user->phone_verified_at);
        $this->assertNull($user->email);
    }

    public function test_register_page_does_not_sign_in_to_an_existing_phone_account(): void
    {
        User::factory()->client()->create(['phone' => '923111222', 'phone_verified_at' => now(), 'email' => null]);

        Volt::test('auth.register')
            ->set('name', 'Maria')
            ->set('phone', self::PHONE)
            ->call('sendCode')
            ->assertHasErrors(['phone' => 'Já existe uma conta associada a esse número. Para entrar nela, use «Entrar».'])
            ->assertSet('codeSent', false);

        $this->assertGuest();
        $this->assertSame([], app(Messenger::class)->sent);
    }

    public function test_register_page_still_offers_email_and_business_uses_email(): void
    {
        Volt::test('auth.register')->set('method', 'email')->assertSee('Confirmar palavra-passe');
        Volt::test('auth.register')->set('type', 'business')->assertDontSee('Com o telefone')->assertSee('Confirmar palavra-passe');
    }

    public function test_owners_still_sign_in_with_email(): void
    {
        $owner = Business::factory()->create()->owner;

        Volt::test('auth.login')
            ->set('mode', 'email')
            ->set('email', $owner->email)
            ->set('password', 'password')
            ->call('login')
            ->assertHasNoErrors();

        $this->assertAuthenticatedAs($owner);
    }
}
