<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_a_successful_response(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
    }

    public function test_signed_in_users_start_at_the_feed(): void
    {
        $this->actingAs(User::factory()->client()->create())->get('/')->assertRedirect(route('feed'));
        $this->actingAs(User::factory()->create())->get('/')->assertRedirect(route('feed'));
    }
}
