<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Business;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_seeds_and_can_run_twice(): void
    {
        $this->seed(DemoSeeder::class);
        $this->seed(DemoSeeder::class);

        $business = Business::where('slug', 'demo')->sole();

        $this->assertSame(6, $business->services()->count());
        $this->assertTrue($business->offersHome());
        $this->assertTrue($business->bookings()->where('status', BookingStatus::Completed)->exists());
        $this->assertTrue($business->bookings()->where('status', BookingStatus::Confirmed)->exists());
        $this->assertTrue($business->customers()->where('is_blocked', true)->exists());

        $this->get('/demo')->assertOk()->assertSee('Barbearia Estilo');
        $this->assertSame(4, Business::where('slug', 'demo-restaurante')->sole()->catalogItems()->count());
        $restaurant = Business::where('slug', 'demo-restaurante')->sole();
        $this->assertTrue($restaurant->takesReservations());
        $this->assertSame(10, $restaurant->spots()->count());
        $this->get('/demo-restaurante')->assertOk()->assertSee('Muamba de galinha')->assertSee('Esplanada')->assertSee('Quantas pessoas?');
        $this->get('/demo-residencial')->assertOk()->assertSee('Quando?')->assertSee('Quantas pessoas?');
        $this->get('/demo-rentacar')->assertOk()->assertSee('Por horas')->assertSee('Por meses');
        $this->get('/')->assertOk()->assertSee('Ver como o cliente marca');
    }
}
