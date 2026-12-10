<?php

namespace Tests\Feature;

use App\Actions\PublishPost;
use App\Models\AdminLog;
use App\Models\Business;
use App\Models\Post;
use App\Models\Review;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use Tests\TestCase;

/** Painel de administração: acesso, resumo, suspender negócios, bloquear contas e moderação. */
class AdminTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Business $business;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        $this->admin = User::factory()->client()->create(['name' => 'Dono do App', 'email' => 'admin@agendaja.ao']);
        $this->artisan('app:admin', ['email' => 'admin@agendaja.ao'])->assertSuccessful();
        $this->admin->refresh();

        $this->business = Business::factory()->create(['name' => 'Salão Rainha', 'slug' => 'rainha', 'category' => 'salao', 'municipality' => 'Talatona']);
        Service::factory()->for($this->business)->create();
    }

    public function test_only_admins_get_in(): void
    {
        $this->get('/admin')->assertRedirect(route('login'));
        $this->actingAs(User::factory()->client()->create())->get('/admin')->assertNotFound();
        $this->actingAs($this->business->owner)->get('/admin')->assertNotFound();

        foreach (['/admin', '/admin/negocios', '/admin/utilizadores', '/admin/moderacao', '/admin/marcacoes', '/admin/registo'] as $page) {
            $this->actingAs($this->admin)->get($page)->assertOk();
        }

        $this->actingAs($this->admin)->get('/admin')->assertSee('Resumo')->assertSee('Clientes');
        $this->actingAs($this->admin)->get('/admin/negocios?q=Rainha')->assertSee('Salão Rainha');
    }

    public function test_suspend_hides_the_business_and_the_owner_sees_why(): void
    {
        $this->actingAs($this->admin);
        Volt::test('admin.businesses')->call('openSuspend', $this->business->id)->set('reason', 'Fotos de outro salão')->call('suspend')->assertHasNoErrors();

        $this->assertNotNull($this->business->fresh()->suspended_at);
        $this->assertSame(0, Business::query()->listed()->count());
        $this->assertSame('suspendeu negócio', AdminLog::sole()->action);

        auth()->logout();
        $this->get('/rainha')->assertNotFound();
        $this->get('/explorar')->assertDontSee('Salão Rainha');
        $this->actingAs($this->business->owner)->get(route('dashboard'))->assertSee('O seu negócio está suspenso')->assertSee('Fotos de outro salão');

        $this->actingAs($this->admin);
        Volt::test('admin.businesses')->call('restore', $this->business->id);
        $this->assertNull($this->business->fresh()->suspended_at);
        $this->get('/rainha')->assertOk();
    }

    public function test_blocked_users_are_logged_out(): void
    {
        $client = User::factory()->client()->create();

        $this->actingAs($this->admin);
        Volt::test('admin.users')->call('openBlock', $client->id)->set('reason', 'Marcações falsas')->call('block')->assertHasNoErrors();
        Volt::test('admin.users')->call('openBlock', $this->admin->id)->set('reason', 'x')->call('block')->assertHasErrors('reason');

        $this->actingAs($client->fresh())->get(route('client.home'))->assertRedirect(route('login'));
        $this->assertGuest();

        $this->actingAs($this->admin);
        Volt::test('admin.users')->call('unblock', $client->id);
        $this->actingAs($client->fresh())->get(route('client.home'))->assertOk();
    }

    public function test_reported_post_can_be_kept_or_deleted(): void
    {
        $publish = app(PublishPost::class);
        $post = $publish->publish($this->business, [UploadedFile::fake()->image('a.jpg')], 'Tranças');
        foreach (range(1, Post::REPORTS_TO_HIDE) as $i) {
            $publish->report(User::factory()->client()->create(), $post, 'not_theirs');
        }
        $this->assertNotNull($post->fresh()->hidden_at);

        $this->actingAs($this->admin);
        $this->get('/admin')->assertSee('1 publicação denunciada para rever');
        Volt::test('admin.moderation')->assertSee('Não é trabalho deste negócio ×3')->call('keep', $post->id)->assertSee('Sem denúncias por rever');

        $post->refresh();
        $this->assertNull($post->hidden_at);
        $this->assertSame(0, $post->reports_count);

        // Nova denúncia: volta à moderação; apagar tira de vez.
        $publish->report(User::factory()->client()->create(), $post, 'offensive');
        Volt::test('admin.moderation')->assertSee('Ofensivo ou impróprio')->call('deletePost', $post->id);
        $this->assertSame(0, Post::count());
    }

    public function test_admin_deletes_an_abusive_review(): void
    {
        $customer = $this->business->customers()->create(['name' => 'X', 'phone' => '923000111']);
        $booking = $this->business->bookings()->create(['customer_id' => $customer->id, 'code' => 'AJ-1', 'manage_token' => str()->random(48),
            'starts_at' => now()->subDay(), 'ends_at' => now()->subDay()->addHour(), 'occupied_until' => now()->subDay()->addHour(), 'total_price' => 1000, 'status' => 'completed']);
        $review = $this->business->reviews()->create(['booking_id' => $booking->id, 'customer_id' => $customer->id, 'rating' => 1, 'comment' => 'Palavrão']);

        $this->actingAs($this->admin);
        Volt::test('admin.moderation')->set('tab', 'avaliacoes')->assertSee('Palavrão')->call('deleteReview', $review->id);

        $this->assertSame(0, Review::count());
        $this->get('/admin/registo')->assertSee('apagou avaliação');
    }

    public function test_bookings_by_status_and_complaints_by_business(): void
    {
        $other = Business::factory()->create(['name' => 'Barbearia Longe']);
        $customer = $this->business->customers()->create(['name' => 'Maria Costa', 'phone' => '923000111']);
        $make = fn (Business $b, string $status, string $code) => $b->bookings()->create(['customer_id' => $customer->id, 'code' => $code, 'manage_token' => str()->random(48),
            'starts_at' => now()->subDay(), 'ends_at' => now()->subDay()->addHour(), 'occupied_until' => now()->subDay()->addHour(), 'total_price' => 1000, 'status' => $status]);
        $done = $make($this->business, 'completed', 'AJ-100');
        $make($this->business, 'cancelled', 'AJ-101');
        $make($this->business, 'no_show', 'AJ-102');
        $make($other, 'completed', 'AJ-200');
        $done->complaint()->make(['about' => 'service', 'body' => 'Atendimento demorado'])->forceFill(['business_id' => $this->business->id])->save();

        $this->actingAs($this->admin);

        // Lista de negócios: marcações, canceladas/faltas e reclamações abertas.
        $this->get('/admin/negocios?q=Rainha')->assertSee('1 canc. · 1 faltas')->assertSee('1 (1 abertas)');

        $this->get('/admin/marcacoes?negocio='.$this->business->id.'&periodo=todos')->assertOk()->assertSee('Só de')->assertSee('AJ-100')->assertDontSee('AJ-200');

        Volt::test('admin.bookings')->set('business', (string) $this->business->id)->set('period', 'todos')
            ->assertSee('Só de')->assertSee('AJ-100')->assertDontSee('AJ-200')
            ->assertSet('counts', ['confirmed' => 0, 'completed' => 1, 'cancelled' => 1, 'no_show' => 1])
            ->set('status', 'cancelled')->assertSee('AJ-101')->assertDontSee('AJ-100')
            ->set('tab', 'reclamacoes')->assertSee('Atendimento demorado');
    }
}
