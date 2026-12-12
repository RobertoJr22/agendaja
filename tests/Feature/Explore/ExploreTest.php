<?php

namespace Tests\Feature\Explore;

use App\Models\Business;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Volt\Volt;
use Tests\TestCase;

class ExploreTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-12-04 10:00:00'); // sexta
        Carbon::setTestNow('2026-12-04 10:00:00');
    }

    /** Negócio completo (aparece no Explorar), aberto às sextas 08:00–17:00. */
    private function listed(string $name, array $attributes = [], array $services = [['Corte simples', 30, 3000]], array $weekdays = [5]): Business
    {
        $business = Business::factory()->create(['name' => $name, 'category' => 'barbearia', 'municipality' => 'Belas', 'neighborhood' => 'Morro Bento', ...$attributes]);

        foreach ($weekdays as $day) {
            $business->workingHours()->create(['weekday' => $day, 'opens_at' => '08:00', 'closes_at' => '17:00']);
        }

        foreach ($services as [$service, $duration, $price]) {
            $business->services()->create(['name' => $service, 'duration_minutes' => $duration, 'price' => $price]);
        }

        return $business;
    }

    private function names($component): array
    {
        return $component->instance()->businesses->pluck('name')->all();
    }

    public function test_only_complete_businesses_with_active_services_are_listed(): void
    {
        $this->listed('Barbearia Completa');
        Business::factory()->create(['name' => 'Sem categoria', 'municipality' => 'Belas'])->services()->create(['name' => 'X', 'duration_minutes' => 30, 'price' => 1]);
        $this->listed('Sem serviços', services: []);
        $this->listed('Serviço desligado')->services()->update(['is_active' => false]);

        $this->get(route('explore'))->assertOk()->assertSee('Barbearia Completa')->assertDontSee('Sem categoria')->assertDontSee('Sem serviços')->assertDontSee('Serviço desligado');
    }

    public function test_search_matches_name_service_category_and_neighborhood(): void
    {
        $this->listed('Barbearia Kota');
        $this->listed('Salão Bela', ['category' => 'salao', 'neighborhood' => 'Alvalade'], [['Tranças box braids', 240, 15000]]);
        $this->listed('Foto Mwangolé', ['category' => 'outro', 'category_other' => 'Fotografia'], [['Sessão', 60, 20000]]);

        $page = Volt::test('explore.index');

        $this->assertSame(['Barbearia Kota'], $this->names($page->set('q', 'kota')));
        $this->assertSame(['Salão Bela'], $this->names($page->set('q', 'tranças')));
        $this->assertSame(['Salão Bela'], $this->names($page->set('q', 'salao'))); // pela categoria, sem acentos
        $this->assertSame(['Salão Bela'], $this->names($page->set('q', 'alvalade')));
        $this->assertSame(['Foto Mwangolé'], $this->names($page->set('q', 'fotografia')));
    }

    public function test_filters_by_category_municipality_price_and_open_now(): void
    {
        $this->listed('Barbearia Belas');
        $this->listed('Salão Talatona', ['category' => 'salao', 'municipality' => 'Talatona'], [['Tranças', 240, 15000]]);
        $this->listed('Barbearia Fechada', ['municipality' => 'Viana'], weekdays: [1]); // só às segundas

        $page = Volt::test('explore.index');

        $this->assertSame(['Salão Talatona'], $this->names($page->call('setCategory', 'salao')));
        $this->assertSame(['Barbearia Belas', 'Barbearia Fechada'], $this->names($page->call('setCategory', 'barbearia')));
        $this->assertSame(['Barbearia Fechada'], $this->names($page->set('municipality', 'Viana')));

        $page->call('clearFilters');
        $this->assertSame(['Barbearia Belas', 'Barbearia Fechada'], $this->names($page->set('maxPrice', '5000')));
        $this->assertSame(['Barbearia Belas'], $this->names($page->set('openNow', true)));
    }

    public function test_open_now_respects_blocked_days(): void
    {
        $business = $this->listed('Barbearia Belas');
        $business->blockedPeriods()->create(['starts_at' => '2026-12-04 00:00', 'ends_at' => '2026-12-05 00:00', 'reason' => 'Feriado']);

        $this->assertFalse($business->fresh()->isOpenAt(now()));
        $this->assertSame([], $this->names(Volt::test('explore.index')->set('openNow', true)));
    }

    public function test_card_shows_price_from_and_next_free_slot(): void
    {
        $this->listed('Barbearia Belas', services: [['Barba', 20, 2000], ['Corte', 30, 3000]]);

        $this->get(route('explore'))
            ->assertSee('desde')
            ->assertSee('2.000 Kz')
            ->assertSee('Hoje às 11:00') // antecedência mínima de 60 min
            ->assertSee('Aberto');
    }

    public function test_business_page_shows_category_location_and_maps_link(): void
    {
        $withPin = $this->listed('Barbearia Belas', ['address' => 'Rua 1', 'landmark' => 'Perto da escola', 'latitude' => -8.9, 'longitude' => 13.2]);
        $noPin = $this->listed('Barbearia Sem Pino', ['address' => 'Rua 2']);

        $this->get(url($withPin->slug))
            ->assertSee('Barbearia')
            ->assertSee('Morro Bento, Belas')
            ->assertSee('Referência: Perto da escola')
            ->assertSee('leafletMap', false)
            ->assertSee('https://www.google.com/maps/search/?api=1&amp;query=-8.9,13.2', false)
            ->assertSee('Horário');

        $this->assertStringContainsString(rawurlencode('Rua 2, Morro Bento, Belas, Luanda'), $noPin->googleMapsUrl());
        $this->get(url($noPin->slug))->assertDontSee('leafletMap', false);
    }

    public function test_owner_sets_category_other_and_map_pin(): void
    {
        $business = $this->listed('Barbearia Belas');
        $this->actingAs($business->owner);

        Volt::test('business.settings')
            ->set('category', 'outro')
            ->call('saveLocation')
            ->assertHasErrors('category_other')
            ->set('category_other', 'Fotografia')
            ->set('latitude', -8.99)
            ->call('saveLocation')
            ->assertHasErrors('longitude')
            ->set('longitude', 13.27)
            ->call('saveLocation')
            ->assertHasNoErrors();

        $business->refresh();
        $this->assertSame('Fotografia', $business->categoryLabel());
        $this->assertTrue($business->hasPin());

        // Ao voltar a uma categoria da lista, o texto de "Outro" é limpo.
        Volt::test('business.settings')->set('category', 'salao')->call('saveLocation')->assertHasNoErrors();
        $this->assertNull($business->fresh()->category_other);
    }

    public function test_dashboard_points_incomplete_business_to_explore_setup(): void
    {
        $business = Business::factory()->create();
        $business->owner->forceFill(['email_verified_at' => now()])->save();

        $this->actingAs($business->owner)->get(route('dashboard'))->assertSee('Aparecer no Explorar');
        $this->actingAs($business->owner)->get(route('business.settings'))->assertSee('não aparece no Explorar');
    }

    public function test_explore_is_reachable_from_client_area(): void
    {
        $this->actingAs(User::factory()->client()->create())->get(route('client.home'))->assertSee(route('explore'));
    }

    public function test_map_shows_the_filtered_businesses_with_a_pin(): void
    {
        $this->listed('Barbearia Kilamba', ['latitude' => -8.99, 'longitude' => 13.27]);
        $this->listed('Barbearia Sem Pino');
        $this->listed('Farmácia Viva', ['category' => 'farmacia', 'latitude' => -8.83, 'longitude' => 13.24]);

        // Na lista não se calcula o mapa.
        $this->assertSame([], Volt::test('explore.index')->instance()->mapPoints);

        $page = Volt::test('explore.index')->call('setView', 'mapa');
        $points = collect($page->instance()->mapPoints);
        $this->assertEqualsCanonicalizing(['Barbearia Kilamba', 'Farmácia Viva'], $points->pluck('name')->all());
        $this->assertSame(1, $page->instance()->withoutPin);
        $this->assertSame('Ver e marcar', $points->firstWhere('name', 'Barbearia Kilamba')['action']);
        $page->assertSee('1 negócio ainda não marcou');

        // Os filtros também valem para o mapa.
        $page->set('q', 'farmácia');
        $this->assertSame(['Farmácia Viva'], collect($page->instance()->mapPoints)->pluck('name')->all());

        $this->get(route('explore', ['ver' => 'mapa']))->assertOk()->assertSee('Perto de mim');
    }

    public function test_home_only_business_says_so_and_stays_off_the_map(): void
    {
        $braids = $this->listed('Tranças da Ana', ['latitude' => -8.9, 'longitude' => 13.2, 'home_zones' => ['Belas', 'Talatona']], services: []);
        $braids->services()->create(['name' => 'Tranças', 'duration_minutes' => 120, 'price' => 8000, 'location' => 'home']);
        $this->listed('Barbearia Fixa', ['latitude' => -8.8, 'longitude' => 13.3]);

        $this->assertTrue($braids->fresh()->isHomeOnly());

        Volt::test('explore.index')->assertSee('Só ao domicílio · vai até si')->assertSee('Atende em Belas, Talatona');

        $page = Volt::test('explore.index')->call('setView', 'mapa');
        $this->assertSame(['Barbearia Fixa'], collect($page->instance()->mapPoints)->pluck('name')->all());
        $this->assertSame(0, $page->instance()->withoutPin);

        $this->get(url($braids->slug))->assertOk()->assertSee('Só ao domicílio')->assertSee('vai até si')->assertDontSee('Onde fica');
    }
}
