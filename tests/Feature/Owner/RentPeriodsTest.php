<?php

namespace Tests\Feature\Owner;

use App\Models\Business;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Volt\Volt;
use Tests\TestCase;

/** Fase D, parte 1 (docs/PLANO-NEGOCIOS.md): o dono escolhe se aluga por horas, dias ou meses, e os preços. */
class RentPeriodsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-12-04 10:00:00');
        Carbon::setTestNow('2026-12-04 10:00:00');
    }

    private function business(string $category): Business
    {
        $business = Business::factory()->create(['category' => $category, 'mode' => 'quarto'])->fresh();
        $this->actingAs($business->owner);

        return $business;
    }

    public function test_each_category_starts_with_its_suggested_periods(): void
    {
        $this->assertSame(['day'], $this->business('hotel')->rentPeriods());
        $this->assertSame(['day'], $this->business('rent-a-car')->rentPeriods());
        $this->assertSame(['day', 'month'], $this->business('apartamento')->rentPeriods());
        $this->assertSame(['hour', 'day'], $this->business('salao-festas')->rentPeriods());
    }

    public function test_owner_turns_periods_on_and_off(): void
    {
        $business = $this->business('rent-a-car');

        Volt::test('units.index')
            ->assertDontSee('Mínimo de horas')
            ->set('rent_hours', true)
            ->assertSee('Mínimo de horas')
            ->set('rent_months', true)
            ->set('min_hours', 2)
            ->set('prep_minutes', 30)
            ->call('saveRules')
            ->assertHasNoErrors();

        $business->refresh();
        $this->assertSame(['hour', 'day', 'month'], $business->rentPeriods());
        $this->assertSame(2, $business->min_hours);
        $this->assertSame(30, $business->prep_minutes);

        // Pelo menos uma forma de alugar.
        Volt::test('units.index')
            ->set('rent_hours', false)->set('rent_days', false)->set('rent_months', false)
            ->call('saveRules')
            ->assertHasErrors('rent_days');
        $this->assertSame(['hour', 'day', 'month'], $business->fresh()->rentPeriods());
    }

    public function test_type_needs_a_price_for_each_period_that_is_on(): void
    {
        $business = $this->business('rent-a-car');
        $business->update(['rent_hours' => true, 'rent_months' => true]);

        $page = Volt::test('units.index')
            ->call('createType')
            ->set('type_name', 'Toyota Hilux')
            ->set('type_price', 60000)
            ->set('type_max_guests', 5)
            ->call('saveType')
            ->assertHasErrors(['type_price_hour', 'type_price_month']);

        $page->set('type_price_hour', 8000)->set('type_price_month', 1200000)->call('saveType')->assertHasNoErrors();

        $type = $business->unitTypes()->sole();
        $this->assertSame(8000.0, $type->priceFor('hour'));
        $this->assertSame(60000.0, $type->priceFor('day'));
        $this->assertSame(1200000.0, $type->priceFor('month'));

        $page->assertSee('8.000 Kz')->assertSee('/hora')->assertSee('1.200.000 Kz')->assertSee('/mês');
    }

    public function test_hours_only_business_needs_no_day_price(): void
    {
        $business = $this->business('salao-festas');
        $business->update(['rent_days' => false]);

        Volt::test('units.index')
            ->call('createType')
            ->set('type_name', 'Salão principal')
            ->set('type_price_hour', 15000)
            ->set('type_max_guests', 200)
            ->call('saveType')
            ->assertHasNoErrors();

        $type = $business->unitTypes()->sole();
        $this->assertNull($type->priceFor('day'));
        $this->assertSame(15000.0, $type->priceFor('hour'));
    }

    public function test_turning_a_period_off_keeps_its_price_and_shows_missing_ones(): void
    {
        $business = $this->business('apartamento');
        $type = $business->unitTypes()->create(['name' => 'T2', 'price' => 30000, 'price_month' => 500000, 'max_guests' => 4]);

        $business->update(['rent_months' => false]);
        Volt::test('units.index')->call('editType', $type->id)->set('type_price', 35000)->call('saveType')->assertHasNoErrors();
        $this->assertSame(500000.0, $type->fresh()->priceFor('month'));

        // Ligou "por hora" mas o tipo ainda não tem esse preço.
        $business->update(['rent_hours' => true]);
        $this->actingAs($business->owner->fresh());
        Volt::test('units.index')->assertSee('Falta o preço por hora');
    }
}
