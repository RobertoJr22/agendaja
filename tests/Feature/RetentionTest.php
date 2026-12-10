<?php

namespace Tests\Feature;

use App\Actions\HandleReview;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Review;
use App\Models\Service;
use App\Notifications\RebookNudge;
use App\Notifications\ReviewRequested;
use App\Notifications\WeeklySummary;
use App\Support\Loyalty;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;
use Tests\TestCase;

/** Clientes que voltam: avaliações, cartão de fidelidade, lembrete para voltar e resumo semanal. */
class RetentionTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-12-14 10:00:00'); // segunda
        Carbon::setTestNow('2026-12-14 10:00:00');
        Notification::fake();

        $this->business = Business::factory()->create(['name' => 'Barbearia Kilamba', 'slug' => 'kilamba', 'category' => 'barbearia', 'municipality' => 'Talatona']);
    }

    private function booking(string $status = 'completed', string $start = '2026-12-12 09:00', ?string $phone = null, ?Business $business = null): Booking
    {
        $business ??= $this->business;
        $service = Service::factory()->for($business)->create(['name' => 'Corte', 'duration_minutes' => 30]);
        $customer = $business->customers()->firstOrCreate(['phone' => $phone ?? '923'.random_int(100000, 999999)], ['name' => 'Maria Costa', 'email' => 'maria@exemplo.ao']);
        $booking = $business->bookings()->create([
            'customer_id' => $customer->id, 'code' => 'AJ-'.random_int(1000, 9999), 'manage_token' => str()->random(48),
            'starts_at' => $start, 'ends_at' => CarbonImmutable::parse($start)->addMinutes(30), 'occupied_until' => CarbonImmutable::parse($start)->addMinutes(30),
            'total_price' => 3000, 'amount_paid' => $status === 'completed' ? 3000 : null, 'status' => $status,
        ]);
        $booking->items()->create(['service_id' => $service->id, 'name' => 'Corte', 'duration_minutes' => 30, 'price' => 3000]);

        return $booking;
    }

    public function test_customer_reviews_and_it_shows_on_the_page_and_explore(): void
    {
        $booking = $this->booking();

        Volt::test('booking.show', ['token' => $booking->manage_token])
            ->assertSee('Como correu?')
            ->set('reviewRating', 5)
            ->set('reviewComment', 'Atendimento rápido e simpático.')
            ->call('submitReview')
            ->assertHasNoErrors()
            ->assertSee('A sua avaliação')
            ->assertDontSee('Como correu?');

        $this->assertSame(5, Review::sole()->rating);

        $this->get('/kilamba')->assertOk()->assertSee('Avaliações')->assertSee('Maria C.')->assertSee('Atendimento rápido e simpático.')->assertSee('5,0');
        $this->get('/explorar')->assertOk()->assertSee('5,0');
    }

    public function test_only_attended_customers_review_once(): void
    {
        $future = $this->booking('confirmed', '2026-12-20 09:00');
        Volt::test('booking.show', ['token' => $future->manage_token])->assertDontSee('Como correu?');

        $done = $this->booking();
        app(HandleReview::class)->submit($done, 4, null);

        $this->expectException(ValidationException::class);
        app(HandleReview::class)->submit($done->fresh(), 5, null);
    }

    public function test_review_period_ends_after_thirty_days(): void
    {
        $old = $this->booking(start: '2026-11-01 09:00');

        $this->assertFalse(HandleReview::canReview($old));
    }

    public function test_owner_replies_and_cannot_touch_other_reviews(): void
    {
        $review = app(HandleReview::class)->submit($this->booking(), 2, 'Esperei muito.');
        $this->actingAs($this->business->owner);

        Volt::test('reviews.index')
            ->assertSee('Esperei muito.')
            ->call('startReply', $review->id)
            ->set('reply', 'Pedimos desculpa, já reforçámos a equipa.')
            ->call('saveReply')
            ->assertSee('A sua resposta');

        $this->assertNotNull($review->fresh()->replied_at);
        $this->get('/kilamba')->assertSee('Pedimos desculpa, já reforçámos a equipa.');

        $other = Business::factory()->create();
        $foreign = app(HandleReview::class)->submit($this->booking(business: $other), 5, null);
        Volt::test('reviews.index')->call('startReply', $foreign->id)->assertStatus(404);
    }

    public function test_review_request_is_sent_once_after_the_visit(): void
    {
        $booking = $this->booking(start: '2026-12-14 07:00');
        $this->booking('confirmed', '2026-12-14 09:00');

        $this->artisan('bookings:send-follow-ups reviews')->assertSuccessful();
        $this->artisan('bookings:send-follow-ups reviews')->assertSuccessful();

        Notification::assertSentToTimes($booking->customer, ReviewRequested::class, 1);
        $this->assertNotNull($booking->fresh()->review_requested_at);
    }

    public function test_loyalty_card_counts_visits_and_restarts_when_redeemed(): void
    {
        $this->business->update(['loyalty_visits' => 3, 'loyalty_reward' => 'O 3.º corte é grátis']);
        $first = $this->booking(phone: '923111222', start: '2026-12-01 09:00');
        $this->booking(phone: '923111222', start: '2026-12-05 09:00');

        $card = Loyalty::card($this->business, $first->customer);
        $this->assertSame(2, $card['stamps']);
        $this->assertFalse($card['ready']);
        Volt::test('booking.show', ['token' => $first->manage_token])->assertSee('Cartão de fidelidade')->assertSee('Faltam 1 visita');

        $this->booking(phone: '923111222', start: '2026-12-10 09:00');
        $this->actingAs($this->business->owner);
        Volt::test('customers.index')->assertSee('Tem direito ao prémio')->call('redeem', $first->customer_id);

        $card = Loyalty::card($this->business, $first->customer->fresh());
        $this->assertSame(0, $card['stamps']);
        $this->assertSame(1, $first->customer->fresh()->loyalty_redeemed);
    }

    public function test_rebook_nudge_only_for_customers_who_did_not_come_back(): void
    {
        $this->business->update(['rebook_days' => 21]);
        $gone = $this->booking(phone: '923000001', start: '2026-11-20 09:00');
        $back = $this->booking(phone: '923000002', start: '2026-11-20 10:00');
        $this->booking('confirmed', '2026-12-18 10:00', phone: '923000002');

        $this->artisan('bookings:send-follow-ups rebook')->assertSuccessful();
        $this->artisan('bookings:send-follow-ups rebook')->assertSuccessful();

        Notification::assertSentToTimes($gone->customer, RebookNudge::class, 1);
        Notification::assertNotSentTo($back->customer, RebookNudge::class);
    }

    public function test_weekly_summary_goes_to_owners_with_bookings(): void
    {
        $this->booking(start: '2026-12-09 09:00');
        $this->booking('no_show', '2026-12-10 09:00');
        $quiet = Business::factory()->create();
        $off = Business::factory()->create(['weekly_summary' => false]);
        $this->booking(start: '2026-12-09 09:00', business: $off);

        $this->artisan('bookings:send-follow-ups weekly')->assertSuccessful();

        Notification::assertSentTo($this->business->owner, WeeklySummary::class, fn (WeeklySummary $n) => $n->stats['bookings'] === 2
            && $n->stats['completed'] === 1 && $n->stats['no_shows'] === 1 && $n->stats['received'] === 3000.0);
        Notification::assertNotSentTo($quiet->owner, WeeklySummary::class);
        Notification::assertNotSentTo($off->owner, WeeklySummary::class);
    }

    public function test_owner_turns_on_loyalty_and_rebook(): void
    {
        $this->actingAs($this->business->owner);

        Volt::test('business.retention')
            ->set('loyaltyOn', true)
            ->set('loyaltyVisits', 6)
            ->set('loyaltyReward', 'O 6.º corte é grátis')
            ->set('rebookOn', true)
            ->set('rebookDays', 30)
            ->set('weeklySummary', false)
            ->call('save')
            ->assertHasNoErrors();

        $b = $this->business->fresh();
        $this->assertSame(6, $b->loyalty_visits);
        $this->assertSame(30, $b->rebook_days);
        $this->assertFalse($b->weekly_summary);
        $this->get(route('business.settings'))->assertOk()->assertSee('Clientes que voltam');
        $this->get(route('reviews.index'))->assertOk();
    }

    public function test_landing_speaks_to_every_kind_of_business_and_photos_come_first(): void
    {
        $this->get('/')->assertOk()->assertSee('Feito à medida do seu negócio')->assertSee('Quartos, casas e viaturas')->assertSee('Reservas de mesa e espaço');

        foreach ([['Aaa Sem Fotos', null], ['Zzz Com Fotos', 'x.jpg']] as [$name, $logo]) {
            $biz = Business::factory()->create(['name' => $name, 'category' => 'barbearia', 'municipality' => 'Talatona', 'logo_path' => $logo]);
            Service::factory()->for($biz)->create();
        }

        $this->get('/explorar')->assertOk()->assertSeeInOrder(['Zzz Com Fotos', 'Aaa Sem Fotos']);
    }
}
