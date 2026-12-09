<?php

namespace Tests\Feature\Owner;

use App\Models\Business;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Volt\Volt;
use Tests\TestCase;

/** Fase B (docs/PLANO-NEGOCIOS.md): modelo Mesa/lugar, lado do dono. */
class TableModeTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-12-04 10:00:00'); // sexta
        Carbon::setTestNow('2026-12-04 10:00:00');

        $this->business = Business::factory()->create([
            'name' => 'Restaurante Muxima', 'category' => 'restaurante', 'mode' => 'mesa',
            'municipality' => 'Belas', 'neighborhood' => 'Morro Bento',
        ]);
        $this->actingAs($this->business->owner);
    }

    public function test_owner_creates_zones_and_tables(): void
    {
        $page = Volt::test('spots.index')
            ->call('createZone')
            ->set('zone_name', 'Sala VIP')
            ->set('zone_min_spend', 50000)
            ->set('zone_min_party', 6)
            ->call('saveZone')
            ->assertHasNoErrors();

        $zone = $this->business->zones()->sole();
        $this->assertSame('Consumo mínimo 50.000 Kz por mesa · Grupos de 6 ou mais', $zone->rulesLine());
        $page->assertSet('spot_zone_id', $zone->id); // zona nova abre logo o formulário da mesa

        // Seis mesas iguais de uma vez.
        $page->set('spot_count', 6)->set('spot_min_seats', 2)->set('spot_max_seats', 4)->call('saveSpot')->assertHasNoErrors();
        $this->assertSame(['Mesa 1', 'Mesa 2', 'Mesa 3', 'Mesa 4', 'Mesa 5', 'Mesa 6'], $zone->spots()->pluck('name')->all());

        // Uma com nome próprio.
        $page->call('createSpot', $zone->id)->set('spot_name', 'Mesa da janela')->set('spot_max_seats', 8)->call('saveSpot')->assertHasNoErrors();
        $this->assertSame(7, $this->business->spots()->count());

        // Máximo menor que o mínimo.
        $page->call('createSpot', $zone->id)->set('spot_name', 'X')->set('spot_min_seats', 6)->set('spot_max_seats', 2)
            ->call('saveSpot')->assertHasErrors('spot_max_seats');
    }

    public function test_owner_toggles_reservations_zone_and_table(): void
    {
        $zone = $this->business->zones()->create(['name' => 'Esplanada']);
        $spot = $this->business->spots()->create(['zone_id' => $zone->id, 'name' => 'Mesa 1', 'max_seats' => 4]);

        $page = Volt::test('spots.index')->set('accepts_reservations', false);
        $this->assertFalse($this->business->fresh()->accepts_reservations);
        $this->assertFalse($this->business->fresh()->takesReservations());
        $this->assertSame(1, $this->business->spots()->count()); // nada se apaga

        $page->call('toggleZone', $zone->id)->call('toggleSpot', $spot->id);
        $this->assertFalse($zone->fresh()->accepts_online);
        $this->assertFalse($spot->fresh()->is_active);

        $page->set('reservation_minutes', 90)->set('reservation_step_minutes', 60)->set('max_party_online', 12)->call('saveRules')->assertHasNoErrors();
        $this->assertSame(90, $this->business->fresh()->reservation_minutes);
        $this->assertSame(12, $this->business->fresh()->max_party_online);
    }

    public function test_cannot_delete_table_with_upcoming_reservation(): void
    {
        $zone = $this->business->zones()->create(['name' => 'Sala']);
        $spot = $this->business->spots()->create(['zone_id' => $zone->id, 'name' => 'Mesa 1', 'max_seats' => 4]);
        $customer = $this->business->customers()->create(['name' => 'Maria', 'phone' => '923456789']);
        $this->business->bookings()->create([
            'customer_id' => $customer->id, 'code' => 'AJ-5555', 'manage_token' => str()->random(48),
            'starts_at' => '2026-12-05 20:00', 'ends_at' => '2026-12-05 22:00', 'occupied_until' => '2026-12-05 22:00',
            'total_price' => 0, 'status' => 'confirmed', 'party_size' => 4, 'spot_id' => $spot->id, 'zone_id' => $zone->id,
        ]);

        Volt::test('spots.index')->call('confirmDelete', 'spot', $spot->id)->call('delete');
        $this->assertNotNull($spot->fresh());

        Volt::test('spots.index')->call('confirmDelete', 'zone', $zone->id)->call('delete');
        $this->assertNotNull($zone->fresh());

        $empty = $this->business->spots()->create(['zone_id' => $zone->id, 'name' => 'Mesa 2', 'max_seats' => 2]);
        Volt::test('spots.index')->call('confirmDelete', 'spot', $empty->id)->call('delete');
        $this->assertNull($empty->fresh());
    }

    public function test_owner_cannot_touch_another_business_tables(): void
    {
        $other = Business::factory()->create(['mode' => 'mesa']);
        $zone = $other->zones()->create(['name' => 'Sala']);
        $spot = $other->spots()->create(['zone_id' => $zone->id, 'name' => 'Mesa 1', 'max_seats' => 4]);

        Volt::test('spots.index')->call('toggleSpot', $spot->id)->assertStatus(404);
        Volt::test('spots.index')->call('editZone', $zone->id)->assertStatus(404);
        Volt::test('spots.index')->call('createSpot')->set('spot_zone_id', $zone->id)->set('spot_name', 'Intrusa')->call('saveSpot')->assertHasErrors('spot_zone_id');
        $this->assertTrue($spot->fresh()->is_active);
    }

    public function test_pages_by_mode(): void
    {
        $this->get(route('spots.index'))->assertOk()->assertSee('Aceitar reservas online');
        $this->get(route('catalog.index'))->assertOk(); // o menu também está no modelo Mesa/lugar
        $this->get(route('dashboard'))->assertSee(route('spots.index'));

        $this->actingAs(Business::factory()->create(['category' => 'barbearia'])->owner);
        $this->get(route('spots.index'))->assertRedirect(route('dashboard'));

        $field = Business::factory()->create(['category' => 'campo', 'mode' => 'mesa']);
        $this->assertSame('campos', $field->spotWord(plural: true));
    }
}
