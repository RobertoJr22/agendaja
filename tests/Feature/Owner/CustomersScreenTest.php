<?php

namespace Tests\Feature\Owner;

use App\Models\Business;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class CustomersScreenTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    protected function setUp(): void
    {
        parent::setUp();

        $this->business = Business::factory()->create();
        $this->business->customers()->create(['name' => 'João Manuel', 'phone' => '923111222', 'no_show_count' => 3, 'is_blocked' => true]);
        $this->business->customers()->create(['name' => 'Maria Costa', 'phone' => '924555666', 'email' => 'maria@exemplo.ao']);

        $this->actingAs($this->business->owner);
    }

    public function test_page_lists_customers(): void
    {
        $this->get(route('customers.index'))
            ->assertOk()
            ->assertSee('João Manuel')
            ->assertSee('Maria Costa')
            ->assertSee('Bloqueado online');
    }

    public function test_search_and_filters(): void
    {
        Volt::test('customers.index')
            ->set('search', '924 555')
            ->assertSee('Maria Costa')
            ->assertDontSee('João Manuel')
            ->set('search', '')
            ->call('setFilter', 'blocked')
            ->assertSee('João Manuel')
            ->assertDontSee('Maria Costa');
    }

    public function test_unblock_resets_no_shows_and_block_works(): void
    {
        $joao = $this->business->customers()->where('phone', '923111222')->first();
        $maria = $this->business->customers()->where('phone', '924555666')->first();

        Volt::test('customers.index')
            ->call('unblock', $joao->id)
            ->call('block', $maria->id);

        $joao->refresh();
        $this->assertFalse($joao->is_blocked);
        $this->assertSame(0, $joao->no_show_count);
        $this->assertTrue($maria->fresh()->is_blocked);
    }

    public function test_cannot_touch_other_business_customers(): void
    {
        $other = Business::factory()->create()->customers()->create(['name' => 'Outro', 'phone' => '925000000', 'is_blocked' => true]);

        Volt::test('customers.index')->call('unblock', $other->id)->assertStatus(404);

        $this->assertTrue($other->fresh()->is_blocked);
    }

    public function test_detail_modal_shows_history(): void
    {
        $maria = $this->business->customers()->where('phone', '924555666')->first();
        $booking = $this->business->bookings()->create([
            'customer_id' => $maria->id, 'code' => 'AJ-1234', 'manage_token' => str_repeat('a', 48),
            'starts_at' => '2026-12-01 09:00', 'ends_at' => '2026-12-01 09:30', 'occupied_until' => '2026-12-01 09:30',
            'status' => 'completed', 'total_price' => 3000,
        ]);
        $booking->items()->create(['name' => 'Corte simples', 'duration_minutes' => 30, 'price' => 3000]);

        Volt::test('customers.index')
            ->call('show', $maria->id)
            ->assertSee('Últimas marcações')
            ->assertSee('Corte simples')
            ->assertSee('AJ-1234')
            ->assertSee('Bloquear marcações online');
    }
}
