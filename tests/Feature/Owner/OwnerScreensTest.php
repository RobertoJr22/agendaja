<?php

namespace Tests\Feature\Owner;

use App\Models\Business;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class OwnerScreensTest extends TestCase
{
    use RefreshDatabase;

    // ── Configuração inicial ────────────────────────────────────────

    public function test_owner_can_create_business_with_default_schedule(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Volt::test('business.setup')
            ->set('name', 'Barbearia Kilamba')
            ->assertSet('slug', 'barbearia-kilamba')
            ->set('phone', '923 000 000')
            ->call('save')
            ->assertHasErrors(['category', 'municipality', 'neighborhood'])
            ->set('category', 'barbearia')
            ->set('municipality', 'Kilamba')
            ->set('neighborhood', 'Cidade do Kilamba')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('services.index'));

        $business = $user->fresh()->business;
        $this->assertSame('barbearia-kilamba', $business->slug);
        $this->assertSame('Barbearia', $business->categoryLabel());
        $this->assertSame('Cidade do Kilamba, Kilamba', $business->locationLine());
        $this->assertSame(11, $business->workingHours()->count()); // 5 dias × 2 períodos + sábado
    }

    public function test_reserved_and_taken_slugs_are_rejected(): void
    {
        Business::factory()->create(['slug' => 'ocupado']);
        $this->actingAs(User::factory()->create());

        Volt::test('business.setup')
            ->set('name', 'X')->set('phone', '923000000')
            ->set('slug', 'dashboard')->call('save')->assertHasErrors('slug')
            ->set('slug', 'ocupado')->call('save')->assertHasErrors('slug');
    }

    // ── Serviços ────────────────────────────────────────────────────

    public function test_owner_can_create_edit_and_toggle_services(): void
    {
        $business = Business::factory()->create();
        $this->actingAs($business->owner);

        $component = Volt::test('services.index')
            ->call('create')
            ->set('name', 'Corte simples')
            ->set('duration_minutes', 30)
            ->set('price', 3000)
            ->call('save')
            ->assertHasNoErrors();

        $service = $business->services()->sole();
        $this->assertSame(30, $service->duration_minutes);

        $component->call('edit', $service->id)
            ->set('price', 3500)
            ->call('save')
            ->call('toggle', $service->id);

        $service->refresh();
        $this->assertEquals(3500, $service->price);
        $this->assertFalse($service->is_active);
    }

    public function test_owner_cannot_touch_another_business_services(): void
    {
        $other = Service::factory()->create();
        $business = Business::factory()->create();
        $this->actingAs($business->owner);

        Volt::test('services.index')
            ->call('edit', $other->id)
            ->assertStatus(404);

        Volt::test('services.index')
            ->call('toggle', $other->id)
            ->assertStatus(404);

        $this->assertTrue($other->fresh()->is_active);
    }

    public function test_service_duration_must_be_multiple_of_five(): void
    {
        $business = Business::factory()->create();
        $this->actingAs($business->owner);

        Volt::test('services.index')
            ->set('name', 'X')->set('duration_minutes', 33)->set('price', 100)
            ->call('save')
            ->assertHasErrors('duration_minutes');
    }

    // ── Horários ────────────────────────────────────────────────────

    public function test_overlapping_periods_are_rejected(): void
    {
        $business = Business::factory()->create();
        $this->actingAs($business->owner);

        Volt::test('schedule.index')
            ->set('days.1', ['open' => true, 'intervals' => [
                ['opens_at' => '08:00', 'closes_at' => '12:00'],
                ['opens_at' => '11:00', 'closes_at' => '15:00'],
            ]])
            ->call('saveHours')
            ->assertHasErrors('days.1');
    }

    public function test_owner_can_save_weekly_hours(): void
    {
        $business = Business::factory()->create();
        $business->createDefaultSchedule();
        $this->actingAs($business->owner);

        Volt::test('schedule.index')
            ->call('toggleDay', 6) // fecha ao sábado
            ->set('days.1.intervals.0.closes_at', '12:30')
            ->call('saveHours')
            ->assertHasNoErrors()
            ->assertSet('saved', true);

        $this->assertFalse($business->workingHours()->where('weekday', 6)->exists());
        $this->assertTrue($business->workingHours()->where('weekday', 1)->where('closes_at', 'like', '12:30%')->exists());
    }

    public function test_owner_can_add_a_day_off(): void
    {
        $business = Business::factory()->create();
        $this->actingAs($business->owner);

        Volt::test('schedule.index')
            ->set('block_from', now()->addDays(3)->toDateString())
            ->set('block_to', now()->addDays(3)->toDateString())
            ->set('block_reason', 'Feriado')
            ->call('addBlock')
            ->assertHasNoErrors();

        $block = $business->blockedPeriods()->sole();
        $this->assertSame('00:00', $block->starts_at->format('H:i'));
        $this->assertSame('23:59', $block->ends_at->format('H:i'));
    }

    // ── Regras ──────────────────────────────────────────────────────

    public function test_owner_can_enable_late_fee(): void
    {
        $business = Business::factory()->create();
        $this->actingAs($business->owner);

        Volt::test('business.settings')
            ->set('late_fee_enabled', true)
            ->set('late_fee_type', 'fixed')
            ->set('late_fee_value', 500)
            ->set('tolerance_minutes', 10)
            ->call('saveRules')
            ->assertHasNoErrors();

        $business->refresh();
        $this->assertTrue($business->late_fee_enabled);
        $this->assertEquals(500, $business->lateFeeFor(11, 3000));
        $this->assertEquals(0, $business->lateFeeFor(10, 3000));
    }

    public function test_owner_pages_render(): void
    {
        $business = Business::factory()->create();
        $this->actingAs($business->owner);

        foreach (['services.index', 'schedule.index', 'business.settings'] as $route) {
            $this->get(route($route))->assertOk();
        }
    }
}
