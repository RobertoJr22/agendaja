<?php

namespace Tests\Feature;

use App\Actions\CreateBooking;
use App\Actions\CreateReservation;
use App\Actions\ManageBooking;
use App\Actions\RescheduleBooking;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Service;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Notifications\WaitlistSlotOpened;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Livewire\Volt\Volt;
use Tests\TestCase;

/** «Avisa-me se abrir vaga» (App\Models\WaitlistEntry, App\Jobs\NotifyWaitlist). */
class WaitlistTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private Service $service;

    private User $client;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-12-04 10:00:00'); // sexta
        Carbon::setTestNow('2026-12-04 10:00:00');
        Notification::fake();

        // Segunda-feira só com uma hora (09:00–10:00) e um profissional: fica cheia com uma marcação.
        $this->business = Business::factory()->create(['slug' => 'barbearia', 'max_active_bookings_per_phone' => 5]);
        $this->business->workingHours()->create(['weekday' => 1, 'opens_at' => '09:00', 'closes_at' => '10:00']);
        $this->service = Service::factory()->for($this->business)->create(['name' => 'Corte', 'duration_minutes' => 60, 'price' => 3000]);
        $this->client = User::factory()->client()->create(['name' => 'Ana Silva', 'email' => 'ana@exemplo.test']);
    }

    private function book(string $at = '2026-12-07 09:00', string $phone = '923111222', ?User $user = null): Booking
    {
        return (new CreateBooking)->handle(
            $this->business->fresh(), [$this->service->id], CarbonImmutable::parse($at),
            ['name' => 'João', 'phone' => $phone, 'email' => null], true, null, $user,
        );
    }

    private function page()
    {
        return Volt::actingAs($this->client)->test('booking.create', ['business' => $this->business])
            ->call('toggleService', $this->service->id)
            ->call('goToSchedule')
            ->call('selectDate', '2026-12-07');
    }

    public function test_client_asks_to_be_told_on_a_full_day(): void
    {
        $this->book();

        $this->page()
            ->assertSee('Sem horários livres neste dia')
            ->assertSee('Avisa-me se abrir vaga')
            ->call('openWait')
            ->assertSet('waitOpen', true)
            ->call('joinWaitlist')
            ->assertHasNoErrors()
            ->assertSee('Combinado: avisamos se abrir vaga');

        $entry = WaitlistEntry::sole();
        $this->assertSame('2026-12-07', $entry->date->toDateString());
        $this->assertSame([$this->service->id], $entry->service_ids);

        // Aparece em «As minhas marcações», e pode apagar.
        Volt::actingAs($this->client)->test('client.bookings')
            ->assertSee('À espera de vaga')
            ->assertSee('Corte')
            ->call('removeWait', $entry->id);
        $this->assertSame(0, WaitlistEntry::count());
    }

    public function test_cancellation_tells_whoever_is_waiting_once(): void
    {
        $booking = $this->book();
        $this->page()->call('openWait')->call('joinWaitlist');

        app(ManageBooking::class)->cancelByCustomer($booking);

        Notification::assertSentTo($this->client, WaitlistSlotOpened::class, function ($n) {
            return $n->times === ['09:00'] && str_contains($n->inApp($this->client)['body'], '09:00')
                && str_contains($n->inApp($this->client)['url'], 'dia=2026-12-07');
        });
        $this->assertNotNull(WaitlistEntry::sole()->notified_at);

        // O aviso sai uma só vez.
        $other = $this->book('2026-12-07 09:00', '924000000');
        app(ManageBooking::class)->cancelByOwner($other);
        Notification::assertSentToTimes($this->client, WaitlistSlotOpened::class, 1);
    }

    public function test_rescheduling_away_frees_the_old_day(): void
    {
        $this->business->workingHours()->create(['weekday' => 2, 'opens_at' => '09:00', 'closes_at' => '10:00']);
        $booking = $this->book();
        $this->page()->call('openWait')->call('joinWaitlist');

        app(RescheduleBooking::class)->handle($booking, CarbonImmutable::parse('2026-12-08 09:00'));

        Notification::assertSentTo($this->client, WaitlistSlotOpened::class);
    }

    public function test_only_full_parts_of_the_day_when_the_business_is_open(): void
    {
        // Manhã com horas livres e nada à tarde (fechado): não há aviso a pedir.
        $this->page()->assertDontSee('Avisa-me se abrir');

        // Abre também à tarde (14:00–15:00) e a tarde enche: pode pedir aviso só para a tarde.
        $this->business->workingHours()->create(['weekday' => 1, 'opens_at' => '14:00', 'closes_at' => '15:00']);
        $this->book('2026-12-07 14:00');

        $this->page()
            ->assertSee('Avisa-me se abrir outra')
            ->call('openWait')
            ->assertSet('waitPeriod', 'afternoon')
            ->assertSee('Tarde')
            ->set('waitPeriod', 'any')
            ->call('joinWaitlist')
            ->assertHasErrors('wait')
            ->set('waitPeriod', 'morning')
            ->call('joinWaitlist')
            ->assertHasErrors('wait')
            ->set('waitPeriod', 'afternoon')
            ->call('joinWaitlist')
            ->assertHasNoErrors();

        $this->assertSame('afternoon', WaitlistEntry::sole()->period);
    }

    public function test_booking_that_day_removes_the_alert_and_there_is_a_limit(): void
    {
        $this->book();
        $this->page()->call('openWait')->call('joinWaitlist');
        $this->assertSame(1, WaitlistEntry::count());

        $this->book('2026-12-14 09:00', '923999888', $this->client);
        $this->assertSame(1, WaitlistEntry::count()); // outro dia: o aviso fica

        WaitlistEntry::sole()->delete();
        foreach (range(1, WaitlistEntry::MAX_ACTIVE) as $i) {
            WaitlistEntry::create(['user_id' => $this->client->id, 'business_id' => $this->business->id, 'date' => '2026-12-'.(14 + $i), 'service_ids' => [$this->service->id]]);
        }

        $this->page()->call('openWait')->call('joinWaitlist')->assertHasErrors('wait');

        WaitlistEntry::create(['user_id' => $this->client->id, 'business_id' => $this->business->id, 'date' => '2026-12-21', 'service_ids' => [$this->service->id]]);
        $this->book('2026-12-21 09:00', '923777666', $this->client);
        $this->assertFalse(WaitlistEntry::whereDate('date', '2026-12-21')->exists());
    }

    public function test_link_in_the_alert_opens_the_day(): void
    {
        $this->book();

        $this->actingAs($this->client)
            ->get('/barbearia?dia=2026-12-07&servicos='.$this->service->id)
            ->assertOk()
            ->assertSee('Escolha o dia e a hora')
            ->assertSee('Sem horários livres neste dia');
    }

    public function test_guest_is_sent_to_sign_in_first(): void
    {
        $this->book();

        Volt::test('booking.create', ['business' => $this->business])
            ->call('toggleService', $this->service->id)
            ->call('goToSchedule')
            ->call('selectDate', '2026-12-07')
            ->call('openWait')
            ->assertRedirect(route('login'));

        $this->assertStringContainsString('dia=2026-12-07', session('url.intended'));
    }

    public function test_table_reservation_waitlist(): void
    {
        $restaurant = Business::factory()->create(['slug' => 'muxima', 'category' => 'restaurante', 'mode' => 'mesa', 'reservation_minutes' => 120, 'reservation_step_minutes' => 60, 'max_party_online' => 10]);
        $restaurant->workingHours()->create(['weekday' => 6, 'opens_at' => '20:00', 'closes_at' => '22:00']);
        $zone = $restaurant->zones()->create(['name' => 'Sala', 'position' => 1]);
        $restaurant->spots()->create(['zone_id' => $zone->id, 'name' => 'Mesa 1', 'max_seats' => 4, 'position' => 1]);

        $booking = app(CreateReservation::class)->handle($restaurant->fresh(), 4, CarbonImmutable::parse('2026-12-05 20:00'), ['name' => 'Maria', 'phone' => '923456789', 'email' => null], true);

        Volt::actingAs($this->client)->test('booking.create', ['business' => $restaurant])
            ->call('setParty', 4)
            ->call('goToSchedule')
            ->call('selectDate', '2026-12-05')
            ->assertSee('Avisa-me se abrir vaga')
            ->call('openWait')
            ->call('joinWaitlist')
            ->assertHasNoErrors();

        $this->assertSame(4, WaitlistEntry::sole()->party_size);

        app(ManageBooking::class)->cancelByOwner($booking);
        Notification::assertSentTo($this->client, WaitlistSlotOpened::class, fn ($n) => str_contains($n->inApp($this->client)['body'], 'para 4 pessoas'));
    }

    public function test_old_alerts_are_pruned(): void
    {
        WaitlistEntry::create(['user_id' => $this->client->id, 'business_id' => $this->business->id, 'date' => '2026-11-20', 'service_ids' => [$this->service->id]]);
        WaitlistEntry::create(['user_id' => $this->client->id, 'business_id' => $this->business->id, 'date' => '2026-12-07', 'service_ids' => [$this->service->id]]);

        $this->artisan('model:prune', ['--model' => [WaitlistEntry::class]]);

        $this->assertSame(['2026-12-07'], WaitlistEntry::pluck('date')->map->toDateString()->all());
    }
}
