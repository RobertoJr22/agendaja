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
use App\Notifications\PromotionReviewed;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Livewire\Volt\Volt;
use Tests\TestCase;

/** Promoções: o dono escolhe o tipo e diz a oferta; a equipa revê, publica e avisa os clientes. */
class PromotionsTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private Service $service;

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
        $this->service = Service::factory()->for($this->business)->create(['name' => 'Corte simples', 'duration_minutes' => 30, 'price' => 4000]);

        $this->admin = User::factory()->client()->create(['email' => 'admin@agendaja.ao']);
        $this->admin->forceFill(['is_admin' => true])->save();
    }

    private function type(string $mechanic): PromoType
    {
        return PromoType::query()->where('mechanic', $mechanic)->firstOrFail();
    }

    private function promo(string $mechanic, array $attrs = []): Promotion
    {
        $p = $this->business->promotions()->create($attrs + [
            'promo_type_id' => $this->type($mechanic)->id,
            'offer' => '20% de desconto',
            'status' => 'active',
            'valid_days' => $mechanic === 'birthday' ? 7 : null,
        ]);
        $p->forceFill(['approved_at' => now()])->save();

        return $p;
    }

    private function book(string $start, ?User $user = null, string $phone = '923111222'): Booking
    {
        return app(CreateBooking::class)->handle($this->business, [$this->service->id], CarbonImmutable::parse($start),
            ['name' => 'Maria Costa', 'phone' => $phone, 'email' => 'maria@exemplo.ao'], true, null, $user);
    }

    public function test_owner_picks_a_type_and_sends_it_to_the_team(): void
    {
        $this->actingAs($this->business->owner);

        Volt::test('promotions.index')
            ->assertSee('Oferta de aniversário')
            ->call('choose', $this->type('limited')->id)
            ->set('offer', '15% em todos os cortes')
            ->set('startsOn', '2026-12-10')
            ->set('endsOn', '2026-12-20')
            ->set('ownerNote', 'Natal!')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Em análise');

        $p = Promotion::sole();
        $this->assertSame('pending', $p->status);
        $this->assertSame('2026-12-20', $p->ends_on->toDateString());

        // Um aberto de cada tipo: o tipo já não aparece para escolher.
        Volt::test('promotions.index')->assertDontSee('Promoção por tempo limitado</div>', false);

        // A equipa vê-a na lista «Por rever».
        $this->actingAs($this->admin);
        $this->get('/admin/promocoes')->assertOk()->assertSee('15% em todos os cortes')->assertSee('Natal!');
    }

    public function test_team_approves_publishes_and_warns_clients(): void
    {
        Queue::fake();
        $p = $this->promo('limited', ['status' => 'pending', 'starts_on' => '2026-12-07', 'ends_on' => '2026-12-14']);

        $this->actingAs($this->admin);
        Volt::test('admin.promotions')
            ->call('review', $p->id)
            ->set('headline', '15% no Natal 🎄')
            ->set('text', 'Marque já o seu corte.')
            ->call('approve')
            ->assertHasNoErrors();

        $p->refresh();
        $this->assertSame('active', $p->status);
        $this->assertSame('15% no Natal 🎄', $p->title());
        $this->assertNotNull($p->published_at);
        Queue::assertPushed(NotifyPromotionAudience::class);
        Notification::assertSentTo($this->business->owner, PromotionReviewed::class);

        // Quem segue ou já marcou recebe o aviso (uma vez cada); outros não.
        $fan = User::factory()->client()->create();
        $fan->favorites()->create(['business_id' => $this->business->id]);
        $past = User::factory()->client()->create();
        $this->book('2026-12-08 10:00', $past, '923000111');
        $stranger = User::factory()->client()->create();

        (new NotifyPromotionAudience($p))->handle();
        Notification::assertSentTo($fan, PromotionPublished::class);
        Notification::assertSentTo($past, PromotionPublished::class, fn ($n, $c) => true);
        Notification::assertNotSentTo($stranger, PromotionPublished::class);

        // Aparece na página do negócio e no Explorar.
        auth()->logout();
        $this->get('/kilamba')->assertOk()->assertSee('15% no Natal 🎄')->assertSee('Marque já o seu corte.');
        $this->get('/explorar')->assertOk()->assertSee('15% no Natal 🎄');
    }

    public function test_team_rejects_with_a_reason_and_owner_can_fix_it(): void
    {
        $p = $this->promo('first_visit', ['status' => 'pending']);

        $this->actingAs($this->admin);
        Volt::test('admin.promotions')
            ->call('review', $p->id)
            ->call('reject')->assertHasErrors('rejectReason')
            ->set('rejectReason', 'Diga a percentagem.')
            ->call('reject')->assertHasNoErrors();

        $this->assertSame('rejected', $p->refresh()->status);
        Notification::assertSentTo($this->business->owner, PromotionReviewed::class);

        $this->actingAs($this->business->owner);
        Volt::test('promotions.index')
            ->assertSee('Diga a percentagem.')
            ->call('edit', $p->id)
            ->set('offer', '10% na primeira visita')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('pending', $p->refresh()->status);
        $this->assertNull($p->reject_reason);
    }

    public function test_first_visit_offer_is_noted_only_on_the_first_booking(): void
    {
        $promo = $this->promo('first_visit');

        $first = $this->book('2026-12-08 10:00');
        $second = $this->book('2026-12-09 10:00');

        $this->assertSame($promo->id, $first->promotion_id);
        $this->assertNull($second->promotion_id);
        $this->assertSame(4000.0, (float) $first->total_price); // o preço não muda: o dono aplica ao receber

        $this->actingAs($this->business->owner);
        $this->get('/marcacoes?dia=2026-12-08')->assertOk();
    }

    public function test_birthday_offer_counts_in_the_week_of_the_birthday(): void
    {
        $promo = $this->promo('birthday');
        $user = User::factory()->client()->create(['phone' => '+244923555666']);
        $user->forceFill(['birthday' => '2000-12-06'])->save();

        // 2 dias depois dos anos: vale (7 dias). A primeira visita não existe aqui.
        $this->assertSame($promo->id, $this->book('2026-12-08 10:00', $user, '923555666')->promotion_id);
        // 15 dias depois: já não.
        $this->assertNull($this->book('2026-12-21 10:00', $user, '923555666')->promotion_id);
    }

    public function test_paused_or_ended_promotions_do_not_count(): void
    {
        $promo = $this->promo('first_visit');
        $this->actingAs($this->business->owner);
        Volt::test('promotions.index')->call('pause', $promo->id);

        $this->assertNull($this->book('2026-12-08 10:00')->promotion_id);

        Volt::test('promotions.index')->call('resume', $promo->id);
        $this->assertSame($promo->id, $this->book('2026-12-08 11:00', null, '923999888')->promotion_id);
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
        $this->promo('first_visit', ['headline' => 'Primeira visita: 10%']);
        $user = User::factory()->client()->create();
        $user->favorites()->create(['business_id' => $this->business->id]);
        $this->actingAs($user);

        $this->get('/conta/ofertas')->assertOk()->assertSee('Diga-nos quando faz anos')->assertSee('Primeira visita: 10%')->assertSee('Dos seus negócios');

        Volt::test('settings.profile')->set('birthDay', '31')->set('birthMonth', '2')->call('saveProfile')->assertHasErrors('birthDay');
        Volt::test('settings.profile')->set('birthDay', '29')->set('birthMonth', '2')->call('saveProfile')->assertHasNoErrors();
        $this->assertSame('02-29', $user->refresh()->birthday->format('m-d'));

        // Depois de posto, não muda.
        Volt::test('settings.profile')->set('birthDay', '5')->set('birthMonth', '5')->call('saveProfile');
        $this->assertSame('02-29', $user->refresh()->birthday->format('m-d'));
    }

    public function test_team_manages_types_and_hidden_types_are_not_offered(): void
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

        $natal = PromoType::query()->where('name', 'Promoção de Natal')->sole();
        Volt::test('admin.promotions')->call('toggleType', $this->type('birthday')->id);

        $this->actingAs($this->business->owner);
        Volt::test('promotions.index')->assertSee('Promoção de Natal')->assertDontSee('Oferta de aniversário');
        $this->assertSame('limited', $natal->mechanic);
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
