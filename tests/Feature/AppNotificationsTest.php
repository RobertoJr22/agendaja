<?php

namespace Tests\Feature;

use App\Actions\HandleReview;
use App\Actions\ManageBooking;
use App\Actions\PublishPost;
use App\Enums\PaymentMethod;
use App\Jobs\NotifyPostFollowers;
use App\Models\AppNotification;
use App\Models\Booking;
use App\Models\Business;
use App\Models\User;
use App\Notifications\BookingConfirmed;
use App\Notifications\Channels\TextChannel;
use App\Notifications\NewBookingForOwner;
use App\Notifications\PushMessage;
use App\Notifications\ReviewRequested;
use App\Support\Alerts;
use App\Support\Inbox;
use App\Support\Notify;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Livewire\Volt\Volt;
use Tests\TestCase;

class AppNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private User $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->business = Business::factory()->create(['name' => 'Barbearia Sol']);
        $this->client = User::factory()->create(['account_type' => 'client', 'name' => 'Maria Costa']);
    }

    private function booking(string $status = 'confirmed', ?User $user = null): Booking
    {
        $customer = $this->business->customers()->firstOrCreate(['phone' => '923000111'], ['name' => 'Maria Costa']);

        return $this->business->bookings()->create(['customer_id' => $customer->id, 'user_id' => ($user ?? $this->client)->id, 'code' => 'AJ-'.random_int(100000, 999999),
            'manage_token' => str()->random(48), 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHour(),
            'occupied_until' => now()->addDay()->addHour(), 'total_price' => 1000, 'status' => $status]);
    }

    public function test_booking_goes_to_the_client_bell_and_the_owner_bell(): void
    {
        Notification::fake();
        $booking = $this->booking();

        Notify::send($booking->customer, new BookingConfirmed($booking));
        Notify::send($this->business->owner, new NewBookingForOwner($booking));

        $mine = $this->client->appNotifications()->sole();
        $this->assertSame('bookings', $mine->category);
        $this->assertStringContainsString('confirmada', $mine->title);
        $this->assertStringNotContainsString('http', $mine->body);

        $owner = $this->business->owner->appNotifications()->sole();
        $this->assertSame('business', $owner->category);
        $this->assertSame('Nova marcação', $owner->title);
    }

    public function test_bell_shows_unread_and_opening_marks_read(): void
    {
        $item = Inbox::add($this->client, ['category' => 'bookings', 'title' => 'Marcação confirmada', 'body' => 'Amanhã às 10:00', 'url' => '/explorar']);

        $this->actingAs($this->client);
        Volt::test('notifications.bell')->assertSee('Marcação confirmada')->assertSee('1 por ler');

        $this->get(route('notifications.open', $item))->assertRedirect('/explorar');
        $this->assertNotNull($item->fresh()->read_at);

        // Não abre as de outra pessoa.
        $other = Inbox::add(User::factory()->create(), ['category' => 'bookings', 'title' => 'X', 'body' => 'Y']);
        $this->get(route('notifications.open', $other))->assertNotFound();
    }

    public function test_notifications_page_and_preferences(): void
    {
        $this->actingAs($this->client);
        $this->get('/notificacoes')->assertOk()->assertDontSee('Notificações neste aparelho')->assertSee(route('settings.notifications'));
        $this->get('/definicoes/notificacoes')->assertOk()->assertSee('Notificações neste aparelho')->assertSee('Novidades e vagas')->assertDontSee('Resumo da semana');

        Volt::test('settings.notifications')->call('toggle', 'promos')->call('toggle', 'bookings');
        $this->assertSame(['promos'], $this->client->fresh()->push_muted); // as essenciais não se desligam

        $this->actingAs($this->business->owner);
        $this->get('/definicoes/notificacoes')->assertOk()->assertSee('Resumo da semana')->assertSee('O meu negócio');
    }

    public function test_push_only_with_a_subscription_and_respecting_muted(): void
    {
        Notification::fake();

        Inbox::add($this->client, ['category' => 'promos', 'title' => 'A', 'body' => 'B']);
        Notification::assertNothingSent(); // sem telemóvel ligado

        $this->actingAs($this->client);
        $this->postJson(route('push.subscribe'), ['endpoint' => 'https://push.example.test/abc', 'keys' => ['p256dh' => 'key', 'auth' => 'auth']])->assertOk();

        Inbox::add($this->client->fresh(), ['category' => 'promos', 'title' => 'A', 'body' => 'B']);
        Notification::assertSentTo($this->client, PushMessage::class);

        $this->client->forceFill(['push_muted' => ['promos']])->save();
        Notification::fake();
        Inbox::add($this->client->fresh(), ['category' => 'promos', 'title' => 'A', 'body' => 'B']);
        Inbox::add($this->client->fresh(), ['category' => 'bookings', 'title' => 'A', 'body' => 'B']);
        Notification::assertSentToTimes($this->client, PushMessage::class, 1); // só a essencial
    }

    public function test_sms_is_saved_when_the_phone_gets_push_except_essentials(): void
    {
        config(['messaging.notifications' => true]);
        $this->client->updatePushSubscription('https://push.example.test/abc', 'key', 'auth');
        $booking = $this->booking();

        $review = new ReviewRequested($booking);
        $confirmed = new BookingConfirmed($booking);

        $this->assertNotContains(TextChannel::class, $review->via($booking->customer));
        $this->assertContains(TextChannel::class, $confirmed->via($booking->customer));
    }

    public function test_reviews_followers_and_saves_notify(): void
    {
        $booking = $this->booking('completed');
        $review = app(HandleReview::class)->submit($booking, 5, 'Excelente');
        $this->assertSame(1, $this->business->owner->appNotifications()->where('title', 'like', 'Nova avaliação%')->count());

        app(HandleReview::class)->reply($review, 'Obrigado, Maria!');
        $this->assertSame(1, $this->client->appNotifications()->where('title', 'like', '%respondeu à sua avaliação')->count());

        app(PublishPost::class)->toggleFollow($this->client, $this->business);
        $this->assertSame(1, $this->business->owner->appNotifications()->where('title', 'Novo seguidor')->count());

        $post = $this->business->posts()->create(['caption' => 'Corte novo']);
        $post->forceFill(['saves_count' => 4])->save();
        app(PublishPost::class)->toggleSave(User::factory()->create(['account_type' => 'client']), $post);
        $this->assertSame(1, $this->business->owner->appNotifications()->where('title', 'like', '%sucesso')->count());

        Alerts::postPublished($post);
        $this->assertSame(1, $this->client->appNotifications()->where('title', 'like', '%publicou um trabalho novo')->count());
    }

    public function test_follower_fan_out_runs_on_the_queue(): void
    {
        Queue::fake();
        app(PublishPost::class)->toggleFollow($this->client, $this->business);

        $post = $this->business->posts()->create(['caption' => 'Corte novo']);
        Alerts::postPublished($post);

        Queue::assertPushed(NotifyPostFollowers::class);
        $this->assertSame(0, $this->client->appNotifications()->where('title', 'like', '%publicou um trabalho novo')->count());

        (new NotifyPostFollowers($post))->handle();
        $this->assertSame(1, $this->client->appNotifications()->where('title', 'like', '%publicou um trabalho novo')->count());
    }

    public function test_loyalty_and_admin_alerts(): void
    {
        $this->business->forceFill(['loyalty_visits' => 2, 'loyalty_reward' => 'Corte grátis'])->save();
        $booking = $this->booking();
        app(ManageBooking::class)->complete($booking, PaymentMethod::Cash);
        $this->assertSame(1, $this->client->appNotifications()->where('title', 'Só falta uma visita')->count());

        $second = $this->booking();
        app(ManageBooking::class)->complete($second, PaymentMethod::Cash);
        $this->assertSame(1, $this->client->appNotifications()->where('title', 'like', 'Ganhou um prémio%')->count());

        $admin = User::factory()->create(['is_admin' => true]);
        Alerts::newBusiness($this->business);
        Alerts::businessSuspended($this->business->forceFill(['suspended_reason' => 'Teste']));
        $this->assertSame(1, $admin->appNotifications()->count());
        $this->assertSame(1, $this->business->owner->appNotifications()->where('title', 'O seu negócio foi suspenso')->count());
    }

    public function test_keeps_only_the_latest(): void
    {
        foreach (range(1, AppNotification::KEEP + 5) as $i) {
            Inbox::add($this->client, ['category' => 'promos', 'title' => 'N'.$i, 'body' => 'x']);
        }

        $this->assertSame(AppNotification::KEEP, $this->client->appNotifications()->count());
        $this->assertTrue($this->client->appNotifications()->where('title', 'N'.(AppNotification::KEEP + 5))->exists());
    }
}
