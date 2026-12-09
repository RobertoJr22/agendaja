<?php

namespace Tests\Feature\Owner;

use App\Enums\BusinessCategory;
use App\Enums\BusinessMode;
use App\Models\Business;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Volt\Volt;
use Tests\TestCase;

/** Fase A (docs/PLANO-NEGOCIOS.md): negócios "Só contacto" com menu/catálogo e WhatsApp. */
class ContactModeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-12-04 10:00:00'); // sexta
        Carbon::setTestNow('2026-12-04 10:00:00');
    }

    private function restaurant(array $attributes = []): Business
    {
        $business = Business::factory()->create([
            'name' => 'Restaurante Mwangolé', 'slug' => 'mwangole', 'category' => 'restaurante', 'mode' => 'contacto',
            'phone' => '923 111 222', 'whatsapp' => '923 111 222', 'municipality' => 'Belas', 'neighborhood' => 'Morro Bento',
            ...$attributes,
        ]);
        $business->workingHours()->create(['weekday' => 5, 'opens_at' => '08:00', 'closes_at' => '22:00']);

        return $business;
    }

    // ── Configuração inicial ────────────────────────────────────────

    public function test_restaurant_setup_becomes_table_mode_and_goes_to_tables(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Volt::test('business.setup')
            ->set('name', 'Restaurante Kota')
            ->set('phone', '923 000 000')
            ->set('category', 'restaurante')
            ->assertSet('mode', 'mesa')
            ->set('municipality', 'Kilamba')
            ->set('neighborhood', 'Cidade do Kilamba')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('spots.index'));

        $business = $user->fresh()->business;
        $this->assertSame(BusinessMode::Table, $business->mode);
        $this->assertSame('923 000 000', $business->whatsapp);
        $this->assertSame(7, $business->workingHours()->count()); // todos os dias, sem pausa ao almoço
        $this->assertTrue($business->isOpenAt(CarbonImmutable::parse('2026-12-06 12:30'))); // domingo ao almoço
        $this->assertSame('Menu', $business->catalogLabel());
    }

    public function test_restaurant_can_choose_contact_only(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Volt::test('business.setup')
            ->set('name', 'Restaurante Kota')->set('phone', '923 000 000')
            ->set('category', 'restaurante')->set('mode', 'contacto')
            ->set('municipality', 'Kilamba')->set('neighborhood', 'Cidade do Kilamba')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('catalog.index'));

        $this->assertSame(BusinessMode::Contact, $user->fresh()->business->mode);
    }

    public function test_barbershop_setup_stays_service(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Volt::test('business.setup')
            ->set('name', 'Barbearia Kota')->set('phone', '923 000 000')->set('hasWhatsapp', false)
            ->set('category', 'barbearia')->set('municipality', 'Kilamba')->set('neighborhood', 'Kilamba')
            ->call('save')
            ->assertRedirect(route('services.index'));

        $business = $user->fresh()->business;
        $this->assertSame(BusinessMode::Service, $business->mode);
        $this->assertNull($business->whatsapp);
    }

    public function test_other_category_can_choose_contact_mode(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Volt::test('business.setup')
            ->set('name', 'Loja da Esquina')->set('phone', '923 000 000')
            ->set('category', 'outro')->set('category_other', 'Artesanato')
            ->assertSet('mode', 'servico')
            ->set('mode', 'contacto')
            ->set('municipality', 'Viana')->set('neighborhood', 'Zango')
            ->call('save')
            ->assertRedirect(route('catalog.index'));

        $this->assertSame(BusinessMode::Contact, $user->fresh()->business->mode);
    }

    public function test_default_schedule_depends_on_category(): void
    {
        $this->assertSame('todos os dias 11:00–22:00', BusinessCategory::Restaurant->defaultScheduleSummary());
        $this->assertSame('todos os dias 24 horas', BusinessCategory::Hotel->defaultScheduleSummary());
        $this->assertSame('seg–sáb 08:00–19:00', BusinessCategory::Shop->defaultScheduleSummary());
        $this->assertSame('seg–sex 08:00–12:00 e 13:00–17:00 · sáb 08:00–13:00', BusinessCategory::Barbershop->defaultScheduleSummary());

        $this->actingAs(User::factory()->create());
        Volt::test('business.setup')->set('category', 'restaurante')->assertSee('todos os dias 11:00–22:00');
    }

    public function test_mode_not_offered_for_category_falls_back(): void
    {
        $this->assertSame(BusinessMode::Service, Business::resolveMode('barbearia', 'contacto'));
        $this->assertSame(BusinessMode::Contact, Business::resolveMode('farmacia', 'servico'));
        $this->assertSame(BusinessMode::Contact, Business::resolveMode('hotel', null)); // quartos ainda não existem
    }

    // ── Menu / catálogo ─────────────────────────────────────────────

    public function test_owner_manages_catalog_items(): void
    {
        $business = $this->restaurant();
        $this->actingAs($business->owner);

        $page = Volt::test('catalog.index')
            ->call('create')->set('name', 'Muamba de galinha')->set('price', 4500)->call('save')->assertHasNoErrors()
            ->call('create')->set('name', 'Calulu')->set('description', 'Com funge')->call('save')->assertHasNoErrors()
            ->call('create')->set('name', '')->call('save')->assertHasErrors('name');

        [$muamba, $calulu] = $business->catalogItems()->get()->all();
        $this->assertSame('Muamba de galinha', $muamba->name);
        $this->assertNull($calulu->price);

        $page->call('edit', $calulu->id)->set('price', 3500)->call('save');
        $this->assertEquals(3500, $calulu->fresh()->price);

        $page->call('move', $calulu->id, -1);
        $this->assertSame(['Calulu', 'Muamba de galinha'], $business->catalogItems()->pluck('name')->all());

        $page->call('toggle', $muamba->id);
        $this->assertFalse($muamba->fresh()->is_active);

        $page->call('confirmDelete', $calulu->id)->call('delete');
        $this->assertSame(1, $business->catalogItems()->count());
    }

    public function test_owner_cannot_touch_another_business_items(): void
    {
        $other = $this->restaurant(['slug' => 'outro-rest', 'name' => 'Outro']);
        $item = $other->catalogItems()->create(['name' => 'Prato alheio', 'position' => 1]);
        $this->actingAs($this->restaurant(['slug' => 'meu', 'user_id' => User::factory()])->owner);

        Volt::test('catalog.index')->call('toggle', $item->id)->assertStatus(404);
        Volt::test('catalog.index')->call('edit', $item->id)->assertStatus(404);
        $this->assertTrue($item->fresh()->is_active);
    }

    // ── Páginas por modelo ──────────────────────────────────────────

    public function test_contact_business_sees_menu_not_bookings(): void
    {
        $this->actingAs($this->restaurant()->owner);

        $this->get(route('catalog.index'))->assertOk();
        $this->get(route('dashboard'))->assertOk()->assertSee('Menu')->assertDontSee(route('bookings.index'));

        foreach (['bookings.index', 'services.index', 'customers.index', 'team.index', 'complaints.index'] as $route) {
            $this->get(route($route))->assertRedirect(route('dashboard'));
        }
    }

    public function test_service_business_has_no_catalog_page(): void
    {
        $this->actingAs(Business::factory()->create(['category' => 'barbearia'])->owner);

        $this->get(route('catalog.index'))->assertRedirect(route('dashboard'));
        $this->get(route('services.index'))->assertOk();
    }

    public function test_public_page_shows_menu_and_whatsapp_without_booking(): void
    {
        $business = $this->restaurant();
        $business->catalogItems()->create(['name' => 'Muamba de galinha', 'price' => 4500, 'position' => 1]);
        $business->catalogItems()->create(['name' => 'Prato escondido', 'position' => 2, 'is_active' => false]);

        $this->get('/mwangole')->assertOk()
            ->assertSee('Muamba de galinha')
            ->assertDontSee('Prato escondido')
            ->assertSee('https://wa.me/244923111222', false)
            ->assertSee('tel:', false)
            ->assertDontSee('aria-label="Passos"', false);
    }

    // ── Explorar ────────────────────────────────────────────────────

    public function test_explore_lists_contact_business_and_filters_by_group_and_booking(): void
    {
        $this->restaurant()->catalogItems()->create(['name' => 'Muamba de galinha', 'position' => 1]);
        $barber = Business::factory()->create(['name' => 'Barbearia Kota', 'category' => 'barbearia', 'municipality' => 'Belas', 'neighborhood' => 'Morro Bento']);
        $barber->services()->create(['name' => 'Corte', 'duration_minutes' => 30, 'price' => 3000]);

        $names = fn ($page) => $page->instance()->businesses->pluck('name')->sort()->values()->all();
        $page = Volt::test('explore.index');

        $this->assertSame(['Barbearia Kota', 'Restaurante Mwangolé'], $names($page));
        $this->assertSame(['Restaurante Mwangolé'], $names($page->call('setGroup', 'comer')));
        $this->assertSame([], $names($page->set('bookable', true)));
        $this->assertSame(['Barbearia Kota'], $names($page->call('clearFilters')->set('bookable', true)));
        $this->assertSame(['Restaurante Mwangolé'], $names($page->call('clearFilters')->set('q', 'muamba')));
    }

    public function test_search_finds_categories_by_other_names(): void
    {
        $this->restaurant();
        $shop = Business::factory()->create(['name' => 'Ponto Azul', 'category' => 'operadora', 'mode' => 'contacto', 'municipality' => 'Viana', 'neighborhood' => 'Zango']);

        $names = fn ($page) => $page->instance()->businesses->pluck('name')->all();
        $page = Volt::test('explore.index');

        $this->assertSame(['Restaurante Mwangolé'], $names($page->set('q', 'marisqueira')));
        $this->assertSame(['Ponto Azul'], $names($page->set('q', 'unitel')));
        $this->assertSame('compras', $shop->category->group());
        $this->assertSame(BusinessMode::Contact, Business::resolveMode('operadora', null));
    }

    // ── Definições ──────────────────────────────────────────────────

    public function test_cannot_switch_to_contact_with_future_bookings(): void
    {
        $business = Business::factory()->create(['category' => 'outro', 'category_other' => 'Artesanato', 'municipality' => 'Belas', 'neighborhood' => 'Benfica']);
        $customer = $business->customers()->create(['name' => 'Maria', 'phone' => '923456789']);
        $business->bookings()->create([
            'customer_id' => $customer->id, 'code' => 'AJ-1234', 'manage_token' => str()->random(48),
            'starts_at' => '2026-12-05 09:00', 'ends_at' => '2026-12-05 09:30', 'occupied_until' => '2026-12-05 09:30',
            'total_price' => 3000, 'status' => 'confirmed',
        ]);
        $this->actingAs($business->owner);

        Volt::test('business.settings')
            ->set('mode', 'contacto')
            ->call('saveLocation')
            ->assertHasErrors('mode');

        $this->assertSame(BusinessMode::Service, $business->fresh()->mode);
    }

    public function test_whatsapp_must_be_angolan_mobile(): void
    {
        $business = $this->restaurant();
        $this->actingAs($business->owner);

        Volt::test('business.settings')
            ->set('whatsapp', '222 333 444')->call('saveInfo')->assertHasErrors('whatsapp')
            ->set('whatsapp', '944 555 666')->call('saveInfo')->assertHasNoErrors();

        $this->assertSame('944 555 666', $business->fresh()->whatsapp);
    }
}
