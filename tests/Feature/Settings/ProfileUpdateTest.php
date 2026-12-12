<?php

namespace Tests\Feature\Settings;

use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Volt\Volt;
use Tests\TestCase;

class ProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_settings_pages_open_for_clients_and_owners(): void
    {
        $owner = Business::factory()->create()->owner;
        $client = User::factory()->client()->create();

        foreach ([$owner, $client] as $user) {
            $this->actingAs($user);
            foreach (['profile', 'security', 'notifications', 'appearance', 'privacy'] as $page) {
                $this->get(route('settings.'.$page))->assertOk()->assertSee('Definições');
            }
        }

        // Só o dono vê o grupo do negócio.
        $this->get(route('settings.profile'))->assertDontSee('O seu negócio');
        $this->actingAs($owner)->get(route('settings.profile'))->assertSee('O seu negócio');

        // Endereços antigos continuam a funcionar.
        $this->get('/settings/password')->assertRedirect('/definicoes/seguranca');
        $this->actingAs($client)->get('/conta/perfil')->assertRedirect('/definicoes/perfil');
        $this->get('/notificacoes/definicoes')->assertRedirect('/definicoes/notificacoes');
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Volt::test('settings.profile')
            ->set('name', 'Test User')
            ->set('email', 'test@example.com')
            ->call('saveProfile')
            ->assertHasNoErrors();

        $user->refresh();

        $this->assertEquals('Test User', $user->name);
        $this->assertEquals('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_verification_status_is_unchanged_when_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Volt::test('settings.profile')
            ->set('name', 'Test User')
            ->set('email', $user->email)
            ->call('saveProfile')
            ->assertHasNoErrors();

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Volt::test('settings.privacy')
            ->set('password', 'password')
            ->call('deleteAccount')
            ->assertHasNoErrors()
            ->assertRedirect('/');

        $this->assertNull($user->fresh());
        $this->assertFalse(auth()->check());
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Volt::test('settings.privacy')
            ->set('password', 'wrong-password')
            ->call('deleteAccount')
            ->assertHasErrors(['password']);

        $this->assertNotNull($user->fresh());
    }

    public function test_phone_account_without_password_confirms_with_a_word(): void
    {
        $user = User::factory()->client()->create(['password' => null, 'email' => null, 'phone_verified_at' => now()]);
        $this->actingAs($user);

        Volt::test('settings.privacy')->set('confirmWord', 'sim')->call('deleteAccount')->assertHasErrors(['confirmWord']);
        $this->assertNotNull($user->fresh());

        Volt::test('settings.privacy')->set('confirmWord', 'apagar')->call('deleteAccount')->assertHasNoErrors();
        $this->assertNull($user->fresh());
    }

    public function test_download_my_data(): void
    {
        $user = User::factory()->client()->create(['name' => 'Maria Costa']);
        $user->addresses()->create(['municipality' => 'Talatona', 'neighborhood' => 'Camama', 'address' => 'Rua 5', 'landmark' => 'Perto da escola']);

        $response = $this->actingAs($user)->get(route('settings.export'))->assertOk();
        $this->assertStringContainsString('attachment', $response->headers->get('content-disposition'));

        $data = json_decode($response->streamedContent(), true);
        $this->assertSame('Maria Costa', $data['conta']['nome']);
        $this->assertSame('Perto da escola', $data['moradas'][0]['referencia']);
        $this->assertArrayNotHasKey('negocio', $data);
        $this->assertStringNotContainsString('password', $response->streamedContent());

        $owner = Business::factory()->create()->owner;
        $data = json_decode($this->actingAs($owner)->get(route('settings.export'))->streamedContent(), true);
        $this->assertSame($owner->business->name, $data['negocio']['nome']);
    }

    public function test_logout_other_devices(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create(['remember_token' => 'antigo']);
        DB::table('sessions')->insert([
            ['id' => 'outro-1', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()],
            ['id' => 'de-outra-pessoa', 'user_id' => User::factory()->create()->id, 'payload' => '', 'last_activity' => time()],
        ]);

        $this->actingAs($user);
        Volt::test('settings.security')->assertSee('mais 1 aparelho')->call('logoutOthers');

        $this->assertDatabaseMissing('sessions', ['id' => 'outro-1']);
        $this->assertDatabaseHas('sessions', ['id' => 'de-outra-pessoa']);
        $this->assertNotSame('antigo', $user->fresh()->remember_token);
    }
}
