<?php

namespace Tests\Feature;

use App\Actions\CreateBooking;
use App\Actions\ManageBooking;
use App\Actions\PublishDeal;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Deal;
use App\Models\Service;
use App\Models\User;
use App\Notifications\DealPublished;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;
use Tests\TestCase;

/** Novidades de 24 h: vagas de última hora com desconto, novidades e a vaga automática ao cancelar. */
class DealsTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-12-07 08:00:00'); // segunda
        Carbon::setTestNow('2026-12-07 08:00:00');
        Notification::fake();

        $this->business = Business::factory()->create(['name' => 'Barbearia Kilamba', 'slug' => 'kilamba', 'category' => 'barbearia', 'municipality' => 'Talatona']);
        foreach ([1, 2] as $day) {
            $this->business->workingHours()->create(['weekday' => $day, 'opens_at' => '08:00', 'closes_at' => '18:00']);
        }
        $this->service = Service::factory()->for($this->business)->create(['name' => 'Corte simples', 'duration_minutes' => 30, 'price' => 4000]);
    }

    private function book(string $start, ?int $dealId = null, string $phone = '923111222'): Booking
    {
        return app(CreateBooking::class)->handle($this->business, [$this->service->id], CarbonImmutable::parse($start),
            ['name' => 'Maria Costa', 'phone' => $phone, 'email' => 'maria@exemplo.ao'], true, null, null, null, $dealId);
    }

    private function follower(): User
    {
        $user = User::factory()->client()->create(['email' => 'fa@exemplo.ao']);
        $user->favorites()->create(['business_id' => $this->business->id]);

        return $user;
    }

    public function test_owner_publishes_a_slot_and_followers_get_an_email(): void
    {
        $fan = $this->follower();
        $this->actingAs($this->business->owner);

        Volt::test('deals.index')
            ->call('openSlot')
            ->set('dealService', (string) $this->service->id)
            ->assertSee('15:00')
            ->set('dealTime', '15:00')
            ->set('dealDiscount', '20')
            ->call('publishSlot')
            ->assertHasNoErrors()
            ->assertSee('Vaga hoje às 15:00 · −20%');

        $deal = Deal::sole();
        $this->assertSame(3200.0, $deal->dealPrice());
        Notification::assertSentTo($fan, DealPublished::class);

        $this->get('/trabalhos')->assertOk()->assertSee('−20% · 15:00')->assertSee('novidade='.$deal->id, false);
        $this->get('/kilamba')->assertOk()->assertSee('Vaga hoje às 15:00 · −20%');
    }

    public function test_slot_must_be_free_today_or_tomorrow(): void
    {
        $this->book('2026-12-07 15:00');

        $this->expectException(ValidationException::class);
        app(PublishDeal::class)->slot($this->business, $this->service->id, CarbonImmutable::parse('2026-12-07 15:00'));
    }

    public function test_booking_the_slot_applies_the_discount_once(): void
    {
        $deal = app(PublishDeal::class)->slot($this->business, $this->service->id, CarbonImmutable::parse('2026-12-07 15:00'), null, 25);

        $booking = $this->book('2026-12-07 15:00', $deal->id);
        $this->assertSame(3000.0, (float) $booking->total_price);
        $this->assertSame(1000.0, (float) $booking->discount);
        $this->assertNotNull($deal->fresh()->taken_at);

        // A vaga já foi usada: não aparece e não dá desconto a mais ninguém.
        $this->get('/kilamba')->assertDontSee('Vaga hoje às 15:00');
        $other = $this->book('2026-12-08 15:00', $deal->id, '923999888');
        $this->assertSame(4000.0, (float) $other->total_price);
    }

    public function test_discount_only_for_the_deal_hour(): void
    {
        $deal = app(PublishDeal::class)->slot($this->business, $this->service->id, CarbonImmutable::parse('2026-12-07 15:00'), null, 25);

        $booking = $this->book('2026-12-07 16:00', $deal->id);
        $this->assertSame(4000.0, (float) $booking->total_price);
        $this->assertNull($deal->fresh()->taken_at);
    }

    public function test_booking_page_preselects_the_slot(): void
    {
        $deal = app(PublishDeal::class)->slot($this->business, $this->service->id, CarbonImmutable::parse('2026-12-07 15:00'), null, 25);

        $this->get('/kilamba?novidade='.$deal->id)->assertOk()
            ->assertSee('Vaga de última hora: Corte simples, hoje às 15:00')
            ->assertSee('Desconto da vaga')
            ->assertSee('3.000 Kz');
    }

    public function test_cancelling_soon_publishes_the_slot_automatically(): void
    {
        $fan = $this->follower();
        $booking = $this->book('2026-12-07 15:00');

        app(ManageBooking::class)->cancelByOwner($booking);

        $deal = Deal::sole();
        $this->assertTrue($deal->is_auto);
        $this->assertTrue($deal->starts_at->equalTo(CarbonImmutable::parse('2026-12-07 15:00')));
        Notification::assertSentTo($fan, DealPublished::class);
    }

    public function test_no_automatic_slot_when_switched_off_or_far_away(): void
    {
        $this->book('2026-12-08 15:00'); // amanhã, daqui a mais de 24 h
        app(ManageBooking::class)->cancelByOwner(Booking::sole());

        $this->business->update(['auto_deals' => false]);
        app(ManageBooking::class)->cancelByOwner($this->book('2026-12-07 15:00', null, '923444555'));

        $this->assertSame(0, Deal::count());
    }

    public function test_news_lasts_24_hours_and_owner_can_end_it(): void
    {
        $this->actingAs($this->business->owner);

        Volt::test('deals.index')
            ->call('openNews')
            ->set('dealText', 'Hoje há promoção de barba')
            ->call('publishNews')
            ->assertHasNoErrors()
            ->assertSee('Hoje há promoção de barba');

        $deal = Deal::sole();
        $this->get('/trabalhos')->assertSee('Hoje há promoção de barba');

        Carbon::setTestNow('2026-12-08 08:01:00');
        $this->get('/trabalhos')->assertDontSee('Hoje há promoção de barba');

        Carbon::setTestNow('2026-12-07 09:00:00');
        Volt::test('deals.index')->call('end', $deal->id)->assertSee('Sem novidades ativas');
    }

    public function test_at_most_five_active(): void
    {
        foreach (range(1, Deal::MAX_ACTIVE) as $i) {
            app(PublishDeal::class)->news($this->business, "Novidade $i");
        }

        $this->expectException(ValidationException::class);
        app(PublishDeal::class)->news($this->business, 'Mais uma');
    }
}
