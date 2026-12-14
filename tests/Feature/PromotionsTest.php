<?php

namespace Tests\Feature;

use App\Actions\CreateBooking;
use App\Jobs\NotifyPromotionAudience;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Promotion;
use App\Models\PromoType;
use App\Models\Service;
use App\Models\User;
use App\Notifications\BirthdayGreeting;
use App\Notifications\PromotionPublished;
use App\Notifications\PromotionRemoved;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Livewire\Volt\Volt;
use Tests\TestCase;

/** Promoções: o dono escolhe um modelo (ou cria a sua) e publica; o sistema escreve e faz as contas. */
class PromotionsTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private Service $cut;

    private Service $beard;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-12-07 08:00:00'); // segunda
        Carbon::setTestNow('2026-12-07 08:00:00');
        Notification::fake();

        $this->business = Business::factory()->create(['name' => 'Barbearia Kilamba', 'slug' => 'kilamba', 'category' => 'barbearia', 'municipality' => 'Talatona']);
        foreach ([1, 2, 3, 4, 5] as $day) {
            $this->business->workingHours()->create(['weekday' => $day, 'opens_at' => '08:00', 'closes_at' => '18:00']);
        }
        $this->cut = Service::factory()->for($this->business)->create(['name' => 'Corte', 'duration_minutes' => 30, 'price' => 4000]);
        $this->beard = Service::factory()->for($this->business)->create(['name' => 'Barba', 'duration_minutes' => 30, 'price' => 2000]);

        $this->admin = User::factory()->client()->create(['email' => 'admin@agendaja.ao']);
        $this->admin->forceFill(['is_admin' => true])->save();
    }

    private function type(string $mechanic): PromoType
    {
        return PromoType::query()->where('mechanic', $mechanic)->firstOrFail();
    }

    private function promo(string $mechanic, array $attrs = []): Promotion
    {
        return $this->business->promotions()->create($attrs + [
            'promo_type_id' => $mechanic === 'custom' ? null : $this->type($mechanic)->id,
            'mechanic' => $mechanic,
            'benefit' => 'percent',
            'value' => 20,
            'status' => 'active',
            'valid_days' => $mechanic === 'birthday' ? 7 : null,
        ]);
    }

    private function book(string $start, ?User $user = null, string $phone = '923111222', ?array $services = null): Booking
    {
        return app(CreateBooking::class)->handle($this->business, $services ?? [$this->cut->id], CarbonImmutable::parse($start),
            ['name' => 'Maria Costa', 'phone' => $phone, 'email' => 'maria@exemplo.ao'], true, null, $user);
    }

    public function test_owner_fills_a_template_and_it_is_published_at_once(): void
    {
        Queue::fake();
        $fan = User::factory()->client()->create();
        $fan->favorites()->create(['business_id' => $this->business->id]);
        $this->actingAs($this->business->owner);

        Volt::test('promotions.index')
            ->assertSee('Dias mais calmos')->assertSee('Criar a minha')
            ->call('choose', $this->type('limited')->id)
            ->set('benefit', 'percent')
            ->set('value', '15')
            ->set('serviceScope', 'some')
            ->set('serviceIds', [(string) $this->cut->id])
            ->set('startsOn', '2026-12-07')
            ->set('endsOn', '2026-12-20')
            ->assertSee('15% de desconto em Corte') // pré-visualização escrita pelo sistema
            ->call('publish')
            ->assertHasNoErrors()
            ->assertSee('Ativa');

        $p = Promotion::sole();
        $this->assertSame('active', $p->status);
        $this->assertSame('15% de desconto em Corte', $p->title());
        $this->assertSame('De 7 dez a 20 dez.', $p->body());
        $this->assertNotNull($p->published_at);
        Queue::assertPushed(NotifyPromotionAudience::class);

        (new NotifyPromotionAudience($p))->handle();
        Notification::assertSentTo($fan, PromotionPublished::class);

        auth()->logout();
        $this->get('/kilamba')->assertOk()->assertSee('15% de desconto em Corte');
        $this->get('/explorar')->assertOk()->assertSee('15% de desconto em Corte');
    }

    public function test_the_system_takes_the_discount_off_the_right_services(): void
    {
        $this->promo('limited', ['value' => 25, 'service_ids' => [$this->cut->id]]);

        $booking = $this->book('2026-12-08 10:00', services: [$this->cut->id, $this->beard->id]);

        $this->assertSame(1000.0, (float) $booking->promo_discount); // 25% de 4.000 (a barba não entra)
        $this->assertSame(5000.0, (float) $booking->total_price);

        // Só barba: a promoção não vale.
        $this->assertNull($this->book('2026-12-08 11:00', null, '923000999', [$this->beard->id])->promotion_id);
    }

    public function test_amount_discount_never_goes_below_zero_and_gifts_do_not_change_the_price(): void
    {
        $this->promo('custom', ['title' => 'Mega oferta', 'benefit' => 'amount', 'value' => 9000]);
        $booking = $this->book('2026-12-08 10:00');
        $this->assertSame(0.0, (float) $booking->total_price);

        Promotion::query()->delete();
        $this->promo('custom', ['title' => 'Lavagem grátis', 'benefit' => 'gift', 'value' => null, 'gift' => 'Lavagem grátis']);
        $booking = $this->book('2026-12-08 11:00', null, '923000888');
        $this->assertSame(4000.0, (float) $booking->total_price);
        $this->assertNotNull($booking->promotion_id);
    }

    public function test_weekdays_and_hours_are_respected(): void
    {
        $this->promo('weekdays', ['weekdays' => [2], 'time_from' => '08:00', 'time_to' => '12:00']); // terças de manhã

        $this->assertSame('Às terças, das 08:00 às 12:00', Promotion::sole()->whenLine());
        $this->assertNotNull($this->book('2026-12-08 10:00')->promotion_id); // terça 10h
        $this->assertNull($this->book('2026-12-08 14:00', null, '923000777')->promotion_id); // terça à tarde
        $this->assertNull($this->book('2026-12-09 10:00', null, '923000666')->promotion_id); // quarta
    }

    public function test_the_best_offer_wins_and_first_visit_only_counts_once(): void
    {
        $this->promo('first_visit', ['value' => 10]);
        $this->promo('limited', ['value' => 30]);

        $first = $this->book('2026-12-08 10:00');
        $this->assertSame(1200.0, (float) $first->promo_discount); // 30% ganha aos 10%

        Promotion::query()->where('mechanic', 'limited')->delete();
        $second = $this->book('2026-12-09 10:00');
        $this->assertNull($second->promotion_id); // já não é a primeira visita
    }

    public function test_birthday_offer_counts_in_the_week_of_the_birthday(): void
    {
        $promo = $this->promo('birthday');
        $user = User::factory()->client()->create(['phone' => '+244923555666']);
        $user->forceFill(['birthday' => '2000-12-06'])->save();

        $this->assertSame($promo->id, $this->book('2026-12-08 10:00', $user, '923555666')->promotion_id);
        $this->assertNull($this->book('2026-12-21 10:00', $user, '923555666')->promotion_id);
        $this->assertSame('20% de desconto no seu aniversário 🎂', $promo->title());
    }

    public function test_custom_promotion_needs_a_title_and_paused_ones_do_not_count(): void
    {
        $this->actingAs($this->business->owner);

        Volt::test('promotions.index')
            ->call('choose')
            ->set('value', '10')
            ->call('publish')->assertHasErrors('title')
            ->set('title', 'Semana da noiva')
            ->call('publish')->assertHasNoErrors();

        $p = Promotion::sole();
        $this->assertSame('custom', $p->mechanic);
        $this->assertNull($p->promo_type_id);

        Volt::test('promotions.index')->call('pause', $p->id);
        $this->assertNull($this->book('2026-12-08 10:00')->promotion_id);
        Volt::test('promotions.index')->call('resume', $p->id);
        $this->assertNotNull($this->book('2026-12-08 11:00', null, '923999888')->promotion_id);
    }

    public function test_clients_are_warned_at_most_once_a_week(): void
    {
        Queue::fake();
        $this->actingAs($this->business->owner);

        Volt::test('promotions.index')->call('choose', $this->type('first_visit')->id)->set('value', '10')->call('publish');
        Volt::test('promotions.index')->assertSet('canAnnounce', false)
            ->call('choose', $this->type('weekdays')->id)->set('value', '10')->call('publish')->assertHasNoErrors();

        Queue::assertPushed(NotifyPromotionAudience::class, 1);
    }

    public function test_team_takes_a_promotion_down_and_the_owner_cannot_resume_it(): void
    {
        $p = $this->promo('limited');

        $this->actingAs($this->admin);
        Volt::test('admin.promotions')
            ->assertSee('20% de desconto')
            ->call('askRemove', $p->id)
            ->call('remove')->assertHasErrors('removeReason')
            ->set('removeReason', 'O preço não é real.')
            ->call('remove')->assertHasNoErrors();

        $this->assertSame('paused', $p->refresh()->status);
        Notification::assertSentTo($this->business->owner, PromotionRemoved::class);

        $this->actingAs($this->business->owner);
        Volt::test('promotions.index')->assertSee('O preço não é real.')->call('resume', $p->id)->assertForbidden();

        $this->actingAs($this->admin);
        Volt::test('admin.promotions')->call('restore', $p->id);
        $this->assertSame('active', $p->refresh()->status);
    }

    public function test_team_manages_templates_and_hidden_ones_are_not_offered(): void
    {
        $this->actingAs($this->admin);
        Volt::test('admin.promotions')
            ->set('tab', 'tipos')
            ->call('editType')
            ->set('typeMechanic', 'limited')
            ->set('typeName', 'Promoção de Natal')
            ->set('typeDescription', 'Para dezembro.')
            ->call('saveType')
            ->assertHasNoErrors();

        Volt::test('admin.promotions')->call('toggleType', $this->type('birthday')->id);

        $this->actingAs($this->business->owner);
        Volt::test('promotions.index')->assertSee('Promoção de Natal')->assertDontSee('Oferta de aniversário');
    }

    public function test_birthday_greeting_goes_out_once_with_the_offers(): void
    {
        $this->promo('birthday');
        $user = User::factory()->client()->create();
        $user->forceFill(['birthday' => '2000-12-07'])->save();
        $user->favorites()->create(['business_id' => $this->business->id]);
        $other = User::factory()->client()->create();
        $other->forceFill(['birthday' => '2000-12-08'])->save();

        $this->artisan('promotions:birthdays')->assertSuccessful();
        $this->artisan('promotions:birthdays')->assertSuccessful(); // não repete

        Notification::assertSentToTimes($user, BirthdayGreeting::class, 1);
        Notification::assertSentTo($user, BirthdayGreeting::class, fn (BirthdayGreeting $n) => $n->offers->count() === 1);
        Notification::assertNotSentTo($other, BirthdayGreeting::class);
    }

    public function test_client_sets_birthday_once_and_sees_offers(): void
    {
        $this->promo('first_visit', ['title' => 'Primeira visita: 10%']);
        $user = User::factory()->client()->create();
        $user->favorites()->create(['business_id' => $this->business->id]);
        $this->actingAs($user);

        $this->get('/conta/ofertas')->assertOk()->assertSee('Diga-nos quando faz anos')->assertSee('Primeira visita: 10%')->assertSee('Dos seus negócios');

        Volt::test('settings.profile')->set('birthDay', '31')->set('birthMonth', '2')->call('saveProfile')->assertHasErrors('birthDay');
        Volt::test('settings.profile')->set('birthDay', '29')->set('birthMonth', '2')->call('saveProfile')->assertHasNoErrors();
        $this->assertSame('02-29', $user->refresh()->birthday->format('m-d'));

        Volt::test('settings.profile')->set('birthDay', '5')->set('birthMonth', '5')->call('saveProfile');
        $this->assertSame('02-29', $user->refresh()->birthday->format('m-d'));
    }

    public function test_only_admins_reach_the_team_page_and_contact_businesses_have_no_promotions(): void
    {
        $this->actingAs($this->business->owner);
        $this->get('/admin/promocoes')->assertNotFound();
        $this->get('/promocoes')->assertOk();

        $this->business->update(['mode' => 'contacto']);
        $this->actingAs($this->business->owner->fresh());
        $this->get('/promocoes')->assertRedirect();
    }
}
