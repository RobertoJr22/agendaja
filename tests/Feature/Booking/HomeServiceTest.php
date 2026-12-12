<?php

namespace Tests\Feature\Booking;

use App\Actions\CreateBooking;
use App\Actions\RescheduleBooking;
use App\Enums\ServiceLocation;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Service;
use App\Models\User;
use App\Services\Availability;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;
use Tests\TestCase;

class HomeServiceTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private Service $haircut;   // nos dois sítios

    private Service $beard;     // só no estabelecimento

    private Service $event;     // só ao domicílio

    private User $client;

    private const ADDRESS = ['municipality' => 'Belas', 'neighborhood' => 'Morro Bento', 'address' => 'Rua 5, casa 12', 'landmark' => 'Portão verde'];

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-12-04 10:00:00'); // sexta
        Carbon::setTestNow('2026-12-04 10:00:00');
        Notification::fake();

        $this->business = Business::factory()->create([
            'slug' => 'barbearia-kilamba', 'category' => 'barbearia', 'municipality' => 'Kilamba', 'neighborhood' => 'Kilamba',
            'home_zones' => ['Belas', 'Talatona'], 'home_fee' => 1500, 'home_travel_minutes' => 30,
        ]);
        $this->business->workingHours()->create(['weekday' => 1, 'opens_at' => '08:00', 'closes_at' => '12:00']);

        $this->haircut = $this->business->services()->create(['name' => 'Corte', 'duration_minutes' => 30, 'price' => 3000, 'location' => 'both']);
        $this->beard = $this->business->services()->create(['name' => 'Barba', 'duration_minutes' => 30, 'price' => 2000, 'location' => 'on_site']);
        $this->event = $this->business->services()->create(['name' => 'Corte para eventos', 'duration_minutes' => 30, 'price' => 10000, 'location' => 'home']);

        $this->client = User::factory()->client()->create(['name' => 'Maria Costa', 'phone' => '923111222', 'email' => 'maria@exemplo.ao']);
    }

    private function book(array $services, string $start, ?array $home = null, string $phone = '923111222'): Booking
    {
        return app(CreateBooking::class)->handle($this->business, collect($services)->pluck('id')->all(), CarbonImmutable::parse($start),
            ['name' => 'Cliente', 'phone' => $phone, 'email' => $phone.'@exemplo.ao'], true, null, null, $home);
    }

    private function homeTimes(string $date = '2026-12-07'): array
    {
        return (new Availability($this->business))->withTravel(30)->slotsFor(CarbonImmutable::parse($date), 30)->map->format('H:i')->all();
    }

    public function test_common_place_of_several_services(): void
    {
        $this->assertSame([ServiceLocation::OnSite, ServiceLocation::Home], ServiceLocation::common([ServiceLocation::Both]));
        $this->assertSame([ServiceLocation::OnSite], ServiceLocation::common([ServiceLocation::Both, ServiceLocation::OnSite]));
        $this->assertSame([], ServiceLocation::common([ServiceLocation::OnSite, ServiceLocation::Home]));
    }

    public function test_home_slots_include_travel_before_and_after(): void
    {
        // Atendimento no estabelecimento às 09:00–09:30.
        $this->book([$this->beard], '2026-12-07 09:00', phone: '924000001');

        $times = $this->homeTimes();

        // Ao domicílio: sai 30 min antes (dentro do horário) e volta 30 min depois.
        $this->assertSame('10:00', $times[0]);
        $this->assertNotContains('08:30', $times); // regresso às 09:30, ainda a meio do atendimento das 09:00
        $this->assertContains('11:30', $times);

        // No estabelecimento, a deslocação não conta.
        $this->assertContains('08:00', (new Availability($this->business))->slotsFor(CarbonImmutable::parse('2026-12-07'), 30)->map->format('H:i')->all());
    }

    public function test_home_booking_stores_address_fee_and_occupancy(): void
    {
        $booking = $this->book([$this->haircut], '2026-12-07 10:00', self::ADDRESS);

        $this->assertTrue($booking->isAtHome());
        $this->assertSame('Rua 5, casa 12, Morro Bento, Belas', $booking->homeAddressLine());
        $this->assertSame('Portão verde', $booking->home_landmark);
        $this->assertSame(4500.0, (float) $booking->total_price); // 3000 + 1500 de deslocação
        $this->assertSame(1500.0, (float) $booking->travel_fee);
        $this->assertSame('09:30', $booking->occupied_from->format('H:i'));
        $this->assertSame('11:00', $booking->occupied_until->format('H:i'));

        // O profissional está fora: no estabelecimento, 10:45 já não dá; 11:00 dá.
        $onSite = (new Availability($this->business))->slotsFor(CarbonImmutable::parse('2026-12-07'), 30)->map->format('H:i')->all();
        $this->assertNotContains('09:30', $onSite);
        $this->assertNotContains('10:45', $onSite);
        $this->assertContains('11:00', $onSite);
    }

    public function test_home_rules_are_enforced(): void
    {
        $errors = function (callable $fn): array {
            try {
                $fn();
            } catch (ValidationException $e) {
                return array_keys($e->errors());
            }

            return [];
        };

        $this->assertSame(['location'], $errors(fn () => $this->book([$this->beard], '2026-12-07 10:00', self::ADDRESS)));
        $this->assertSame(['location'], $errors(fn () => $this->book([$this->event], '2026-12-07 10:00')));
        $this->assertSame(['home_municipality'], $errors(fn () => $this->book([$this->haircut], '2026-12-07 10:00', [...self::ADDRESS, 'municipality' => 'Viana'])));
        $this->assertSame(['home_address'], $errors(fn () => $this->book([$this->haircut], '2026-12-07 10:00', [...self::ADDRESS, 'address' => ''])));
        $this->assertSame(0, Booking::count());
    }

    public function test_client_books_at_home_and_saves_the_address(): void
    {
        $this->actingAs($this->client);

        Volt::test('booking.create', ['business' => $this->business])
            ->call('toggleService', $this->haircut->id)
            ->assertSet('place', 'on_site')
            ->assertSee('Onde quer ser atendido?')
            ->call('selectPlace', 'home')
            ->assertSet('total', 4500.0)
            ->call('goToSchedule')
            ->assertSet('date', '2026-12-07')
            ->assertSee('10:00')
            ->call('selectTime', '08:30')
            ->call('goToDetails')
            ->assertSee('Onde vai ser atendido')
            ->set('accept', true)
            ->set('home_municipality', 'Viana')
            ->call('confirm')
            ->assertHasErrors('home_municipality')
            ->set('home_municipality', 'Belas')
            ->set('home_neighborhood', 'Morro Bento')
            ->set('home_address', 'Rua 5, casa 12')
            ->call('confirm')
            ->assertHasNoErrors();

        $booking = Booking::sole();
        $this->assertTrue($booking->isAtHome());
        $this->assertSame($this->client->id, $booking->user_id);
        $this->assertSame('Rua 5, casa 12 · Morro Bento, Belas', $this->client->addresses()->sole()->line());
    }

    public function test_saved_address_is_offered_and_used(): void
    {
        $saved = $this->client->addresses()->create(self::ADDRESS);
        $this->actingAs($this->client);

        Volt::test('booking.create', ['business' => $this->business])
            ->assertSet('addressId', $saved->id)
            ->call('toggleService', $this->event->id)
            ->assertSet('place', 'home') // só se faz ao domicílio
            ->call('goToSchedule')
            ->call('selectTime', '10:00')
            ->call('goToDetails')
            ->assertSee('Rua 5, casa 12 · Morro Bento, Belas')
            ->set('accept', true)
            ->call('confirm')
            ->assertHasNoErrors();

        $this->assertSame('Rua 5, casa 12', Booking::sole()->home_address);
        $this->assertSame(1, $this->client->addresses()->count());
    }

    public function test_services_that_cannot_go_together_are_stopped(): void
    {
        Volt::test('booking.create', ['business' => $this->business])
            ->call('toggleService', $this->beard->id)
            ->call('toggleService', $this->event->id)
            ->assertSee('não se podem marcar juntos')
            ->call('goToSchedule')
            ->assertHasErrors('location')
            ->assertSet('step', 1);
    }

    public function test_reschedule_keeps_the_travel_time(): void
    {
        $booking = $this->book([$this->haircut], '2026-12-07 10:00', self::ADDRESS);
        $booking->update(['user_id' => $this->client->id]);

        app(RescheduleBooking::class)->handle($booking, CarbonImmutable::parse('2026-12-07 11:00'));

        $booking->refresh();
        $this->assertSame('10:30', $booking->occupied_from->format('H:i'));
        $this->assertSame('12:00', $booking->occupied_until->format('H:i'));
    }

    public function test_owner_sets_service_place_and_home_rules(): void
    {
        $this->actingAs($this->business->owner);

        Volt::test('services.index')
            ->call('edit', $this->beard->id)
            ->set('location', 'home')
            ->call('save')
            ->assertHasNoErrors();
        $this->assertSame(ServiceLocation::Home, $this->beard->fresh()->location);

        Volt::test('business.settings')
            ->assertSet('home_zones', ['Belas', 'Talatona'])
            ->assertSet('home_fee_enabled', true)
            ->set('home_zones', ['Viana'])
            ->set('home_fee_enabled', false)
            ->set('home_travel_minutes', 45)
            ->call('saveHome')
            ->assertHasNoErrors();

        $business = $this->business->fresh();
        $this->assertSame(['Viana'], $business->home_zones);
        $this->assertSame(0.0, $business->homeFee());
        $this->assertSame(45, $business->home_travel_minutes);

        // Sem zonas marcadas, atende em todos os municípios.
        Volt::test('business.settings')->set('home_zones', [])->call('saveHome');
        $this->assertTrue($this->business->fresh()->servesZone('Cacuaco'));
    }

    public function test_explore_filters_home_services_by_zone(): void
    {
        $onlyShop = Business::factory()->create(['name' => 'Só Loja', 'category' => 'barbearia', 'municipality' => 'Belas']);
        $onlyShop->services()->create(['name' => 'Corte', 'duration_minutes' => 30, 'price' => 1000]);

        $page = Volt::test('explore.index')->set('atHome', true);
        $this->assertSame([$this->business->name], $page->instance()->businesses->pluck('name')->all());

        $this->assertSame([$this->business->name], $page->set('municipality', 'Talatona')->instance()->businesses->pluck('name')->all());
        $this->assertSame([], $page->set('municipality', 'Viana')->instance()->businesses->pluck('name')->all());

        $this->get(route('explore'))->assertSee('Ao domicílio · deslocação 1.500 Kz');
    }

    public function test_home_booking_details_show_the_address(): void
    {
        $booking = $this->book([$this->haircut], '2026-12-07 10:00', self::ADDRESS);

        $this->get(route('booking.show', $booking->manage_token))
            ->assertSee('Ao domicílio: Rua 5, casa 12, Morro Bento, Belas')
            ->assertSee('Deslocação');

        $this->actingAs($this->business->owner->forceFill(['email_verified_at' => now()]));
        $this->get(route('bookings.index', ['dia' => '2026-12-07']))->assertSee('Ao domicílio:')->assertSee('Sair às 09:30');
    }

    public function test_client_removes_a_saved_address(): void
    {
        $address = $this->client->addresses()->create(self::ADDRESS);
        $this->actingAs($this->client);

        Volt::test('settings.profile')->assertSee('Rua 5, casa 12')->call('removeAddress', $address->id);

        $this->assertSame(0, $this->client->addresses()->count());
    }
}
