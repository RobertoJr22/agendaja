<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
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
        $business->update(['logo_path' => 'businesses/logo.jpg']); // o passo «Pôr fotos» fica feito
        $this->actingAs($business->owner);

        $this->get('/dashboard')
            ->assertOk()
            ->assertSee('Próximas marcações')
            ->assertSee('Vou atrasar cerca de 10 minutos.')
            ->assertSee('2 por ler')
            ->assertDontSee('Primeiros passos');
    }
}
