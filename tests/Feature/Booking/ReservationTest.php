<?php

namespace Tests\Feature\Booking;

use App\Actions\CreateReservation;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Spot;
use App\Models\User;
use App\Models\Zone;
use App\Services\TableAvailability;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;
use Tests\TestCase;

/** Fase B (docs/PLANO-NEGOCIOS.md): o cliente reserva mesa na página do negócio. */
class ReservationTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private Zone $hall;

    private Zone $vip;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-12-04 10:00:00'); // sexta
        Carbon::setTestNow('2026-12-04 10:00:00');

        $this->business = Business::factory()->create([
            'name' => 'Restaurante Muxima', 'slug' => 'muxima', 'category' => 'restaurante', 'mode' => 'mesa',
            'municipality' => 'Belas', 'neighborhood' => 'Morro Bento', 'whatsapp' => '923111222',
            'reservation_minutes' => 120, 'reservation_step_minutes' => 30, 'max_party_online' => 10,
        ]);
        $this->business->createDefaultSchedule(); // restaurante: todos os dias 11:00–22:00

        $this->hall = $this->business->zones()->create(['name' => 'Sala principal', 'position' => 1]);
        $this->vip = $this->business->zones()->create(['name' => 'Sala VIP', 'min_spend' => 50000, 'min_party' => 4, 'position' => 2]);

        $this->spot($this->hall, 'Mesa 1', 2);
        $this->spot($this->hall, 'Mesa 2', 4);
        $this->spot($this->hall, 'Mesa 3', 8);
        $this->spot($this->vip, 'Mesa VIP', 8);
    }

    private function spot(Zone $zone, string $name, int $max): Spot
    {
        return $this->business->spots()->create(['zone_id' => $zone->id, 'name' => $name, 'max_seats' => $max, 'position' => $this->business->spots()->count() + 1]);
    }

    private function times(int $people, ?int $zoneId = null, string $day = '2026-12-05'): array
    {
        return (new TableAvailability($this->business))->slotsFor(CarbonImmutable::parse($day), $people, $zoneId)->map->format('H:i')->all();
    }

    private function reserve(int $people, string $at, ?int $zoneId = null, string $phone = '923456789'): Booking
    {
        return app(CreateReservation::class)->handle(
            $this->business->fresh(), $people, CarbonImmutable::parse($at),
            ['name' => 'Maria', 'phone' => $phone, 'email' => null], true, $zoneId,
        );
    }

    public function test_times_fit_inside_opening_hours(): void
    {
        $times = $this->times(2);

        $this->assertSame('11:00', $times[0]);
        $this->assertSame('20:00', end($times)); // 2 horas antes de fechar às 22:00
        $this->assertContains('11:30', $times);
        $this->assertNotContains('11:15', $times); // às horas e às meias

        // Hoje: só a partir da antecedência mínima (agora são 10:00).
        $this->assertSame('11:00', $this->times(2, day: '2026-12-04')[0]);
    }

    public function test_group_gets_the_smallest_table_that_fits(): void
    {
        $this->assertSame('Mesa 1', $this->reserve(2, '2026-12-05 19:00')->spot->name);
        $this->assertSame('Mesa 2', $this->reserve(3, '2026-12-05 19:00', phone: '923000001')->spot->name);

        // Mesas 1 e 2 ocupadas até às 21:00: o casal seguinte, às 19:30, fica com a Mesa 3.
        $this->assertSame('Mesa 3', $this->reserve(2, '2026-12-05 19:30', phone: '923000002')->spot->name);

        // Sala principal cheia às 19:30; com "Qualquer uma", sobra a Sala VIP só para 4+.
        $this->assertNotContains('19:30', $this->times(2, $this->hall->id));
        $this->assertNotContains('19:30', $this->times(2));
        $this->assertContains('19:30', $this->times(4));

        // Às 17:00 a reserva acaba antes das 19:00: a Mesa 1 está livre.
        $this->assertContains('17:00', $this->times(2, $this->hall->id));
        $this->assertNotContains('18:00', $this->times(2, $this->hall->id)); // 18:00–20:00 choca com as três
    }

    public function test_vip_zone_needs_minimum_party(): void
    {
        $this->assertSame([], $this->times(2, $this->vip->id));
        $this->assertNotEmpty($this->times(4, $this->vip->id));

        $this->expectException(ValidationException::class);
        $this->reserve(2, '2026-12-05 20:00', $this->vip->id);
    }

    public function test_large_groups_and_disabled_reservations(): void
    {
        $this->assertSame([], $this->times(11)); // acima do grupo máximo online

        try {
            $this->reserve(11, '2026-12-05 20:00');
            $this->fail('Grupo grande devia falhar.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('party', $e->errors());
        }

        $this->business->update(['accepts_reservations' => false]);
        $this->expectException(ValidationException::class);
        $this->reserve(2, '2026-12-05 20:00');
    }

    public function test_reservation_does_not_use_staff_agenda(): void
    {
        $this->business->staffMembers()->create(['name' => 'Dono']);

        $booking = $this->reserve(4, '2026-12-05 20:00', $this->vip->id);

        $this->assertNull($booking->staff_member_id);
        $this->assertSame(4, $booking->party_size);
        $this->assertTrue($booking->zone_requested);
        $this->assertEquals(0, $booking->total_price);
        $this->assertSame('Mesa para 4 pessoas · Sala VIP', $booking->summary());
        $this->assertSame('2026-12-05 22:00', $booking->ends_at->format('Y-m-d H:i'));
    }

    public function test_full_reservation_flow_on_public_page(): void
    {
        $client = User::factory()->client()->create(['name' => 'João Manuel', 'phone' => '923111333']);
        $this->actingAs($client);

        $this->get('/muxima')->assertOk()->assertSee('Quantas pessoas?')->assertSee('Sala principal')->assertDontSee('Sala VIP'); // VIP só para 4+

        $page = Volt::test('booking.create', ['business' => $this->business])
            ->call('setParty', 2)
            ->assertDontSee('Consumo mínimo') // a Sala VIP não aparece para 2 pessoas
            ->call('setParty', 4)
            ->call('selectZone', $this->vip->id)
            ->call('goToSchedule')
            ->assertSet('step', 2)
            ->call('selectDate', '2026-12-05')
            ->call('selectTime', '20:00')
            ->call('goToDetails')
            ->assertSet('step', 3)
            ->assertSee('Consumo mínimo 50.000 Kz por mesa')
            ->call('confirm')
            ->assertHasErrors('accept')
            ->set('accept', true)
            ->call('confirm')
            ->assertHasNoErrors();

        $booking = Booking::sole();
        $page->assertRedirect(route('client.home', ['nova' => $booking->id]));
        $this->assertSame('Mesa VIP', $booking->spot->name);
        $this->assertSame(BookingStatus::Confirmed, $booking->status);

        // Na área do cliente e no link privado: a reserva, sem "Remarcar".
        auth()->logout(); // com sessão, o cliente vai para «Marcações»; aqui vê-se a página pelo link
        $this->get(route('booking.show', $booking->manage_token))->assertOk()
            ->assertSee('Mesa para 4 pessoas · Sala VIP')
            ->assertSee('Cancelar reserva')
            ->assertDontSee('Remarcar');
    }

    public function test_page_without_reservations_shows_contacts(): void
    {
        $this->business->update(['accepts_reservations' => false]);
        $this->get('/muxima')->assertOk()->assertDontSee('Quantas pessoas?')->assertSee('wa.me', false);

        // Ligado, mas sem mesas online: também só contactos.
        $this->business->update(['accepts_reservations' => true]);
        Zone::query()->update(['accepts_online' => false]);
        $this->get('/muxima')->assertOk()->assertDontSee('Quantas pessoas?');
    }
}
