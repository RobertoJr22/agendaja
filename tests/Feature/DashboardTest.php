<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use App\Support\OwnerChecklist;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_owners_without_a_business_are_sent_to_setup(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/dashboard')->assertRedirect(route('business.setup'));
    }

    public function test_owners_with_a_business_can_visit_the_dashboard(): void
    {
        $business = Business::factory()->create();
        $this->actingAs($business->owner);

        $this->get('/dashboard')
            ->assertOk()
            ->assertSee('Primeiros passos');
    }

    public function test_dashboard_shows_upcoming_bookings_and_unread_messages(): void
    {
        $this->seed(DemoSeeder::class);
        $business = Business::where('slug', 'demo')->sole();
        $business->update(['logo_path' => 'businesses/logo.jpg', 'latitude' => -8.9, 'longitude' => 13.2]); // fotos e mapa feitos
        $business->owner->updatePushSubscription('https://push.exemplo.test/dono'); // avisos no telemóvel ligados
        $this->actingAs($business->owner);

        $this->get('/dashboard')
            ->assertOk()
            ->assertSee('Próximas marcações')
            ->assertSee('Vou atrasar cerca de 10 minutos.')
            ->assertSee('2 por ler')
            ->assertDontSee('Primeiros passos');
    }

    public function test_first_steps_lead_the_dashboard_and_can_be_hidden(): void
    {
        $business = Business::factory()->create(['category' => 'barbearia', 'municipality' => 'Belas']);
        $this->actingAs($business->owner);

        $keys = collect(OwnerChecklist::steps($business))->pluck('done', 'key');
        $this->assertSame(['created', 'explore', 'services', 'hours', 'photos', 'pin', 'push', 'share'], $keys->keys()->all());
        $this->assertTrue($keys['explore']);
        $this->assertFalse($keys['pin']);

        $this->get('/dashboard')->assertOk()
            ->assertSeeInOrder(['Primeiros passos', 'Marcações hoje'])
            ->assertSee('Marcar o sítio no mapa')
            ->assertSee('Ligar os avisos no telemóvel')
            ->assertSee(route('settings.notifications'));

        // Com o sítio e os avisos, esses passos ficam feitos.
        $business->update(['latitude' => -8.9, 'longitude' => 13.2]);
        $business->owner->updatePushSubscription('https://push.exemplo.test/dono');
        $keys = collect(OwnerChecklist::steps($business->fresh()))->pluck('done', 'key');
        $this->assertTrue($keys['pin'] && $keys['push']);

        // Esconder e voltar a mostrar.
        $this->post(route('checklist.toggle'))->assertRedirect(route('dashboard'));
        $this->get('/dashboard')->assertDontSee('Marcar o sítio no mapa')->assertSee('Ver os primeiros passos');
        $this->post(route('checklist.toggle'));
        $this->get('/dashboard')->assertSee('Esconder esta lista');
    }

    public function test_steps_follow_the_way_the_business_works(): void
    {
        $contact = Business::factory()->create(['mode' => 'contacto']);
        $keys = collect(OwnerChecklist::steps($contact))->pluck('key')->all();
        $this->assertContains('whatsapp', $keys);
        $this->assertNotContains('push', $keys); // só contacto: não recebe marcações

        // Só ao domicílio (sem espaço físico): sem o passo do mapa.
        $mobile = Business::factory()->create();
        $mobile->services()->create(['name' => 'Tranças em casa', 'duration_minutes' => 120, 'price' => 8000, 'location' => 'home']);
        $this->assertNotContains('pin', collect(OwnerChecklist::steps($mobile))->pluck('key')->all());

        $tables = Business::factory()->create(['mode' => 'mesa']);
        $this->assertContains('spots', collect(OwnerChecklist::steps($tables))->pluck('key')->all());
    }
}
