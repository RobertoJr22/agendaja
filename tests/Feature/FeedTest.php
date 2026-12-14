<?php

namespace Tests\Feature;

use App\Actions\PublishPost;
use App\Models\Business;
use App\Models\Post;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use Tests\TestCase;

/** Feed de trabalhos: publicar, ver, guardar, seguir, denunciar e «Quero este». */
class FeedTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        $this->business = Business::factory()->create(['name' => 'Salão Rainha', 'slug' => 'rainha', 'category' => 'salao', 'municipality' => 'Talatona']);
        $this->service = Service::factory()->for($this->business)->create(['name' => 'Tranças box braids', 'price' => 15000]);
    }

    private function publish(?Business $business = null, string $caption = 'Tranças com pontas encaracoladas'): Post
    {
        $business ??= $this->business;

        return app(PublishPost::class)->publish($business, [UploadedFile::fake()->image('a.jpg', 800, 1000)], $caption,
            ['service_id' => $business->is($this->business) ? $this->service->id : null]);
    }

    private function client(): User
    {
        return User::factory()->create(['account_type' => 'client']);
    }

    public function test_owner_publishes_from_the_panel(): void
    {
        $this->actingAs($this->business->owner);

        Volt::test('posts.index')
            ->call('openNew')
            ->set('photos', [UploadedFile::fake()->image('1.jpg'), UploadedFile::fake()->image('2.jpg')])
            ->set('caption', 'Nagô com missangas')
            ->set('item', 'service:'.$this->service->id)
            ->call('publish')
            ->assertHasNoErrors()
            ->assertSee('Nagô com missangas');

        $post = Post::sole();
        $this->assertSame(2, $post->photos()->count());
        $this->assertSame($this->service->id, $post->service_id);
        Storage::disk('public')->assertExists($post->photos->first()->path);

        Volt::test('posts.index')->call('delete', $post->id);
        $this->assertSame(0, Post::count());
    }

    public function test_cannot_link_another_business_service(): void
    {
        $other = Service::factory()->for(Business::factory()->create())->create();
        $post = app(PublishPost::class)->publish($this->business, [UploadedFile::fake()->image('a.jpg')], null, ['service_id' => $other->id]);

        $this->assertNull($post->service_id);
    }

    public function test_anyone_sees_the_feed_and_the_book_button_preselects_the_service(): void
    {
        $post = $this->publish();

        $this->get('/vitrine')->assertOk()
            ->assertSee('Salão Rainha')->assertSee('Tranças com pontas encaracoladas')->assertSee('Tranças box braids')
            ->assertSee('15.000 Kz')->assertSee('Quero este')->assertSee('servicos='.$this->service->id, false);

        $this->get('/rainha')->assertOk()->assertSee('Vitrine')->assertSee('trabalho='.$post->id, false);
    }

    public function test_guests_must_sign_in_to_save(): void
    {
        $post = $this->publish();

        Volt::test('feed.index')->call('toggleSave', $post->id)->assertRedirect(route('login', ['tipo' => 'client']));
        $this->assertSame(0, $post->fresh()->saves_count);
    }

    public function test_client_saves_follows_and_sees_followed_tab_and_ideas(): void
    {
        $post = $this->publish();
        $other = Business::factory()->create(['name' => 'Barbearia Longe', 'category' => 'barbearia', 'municipality' => 'Viana']);
        Service::factory()->for($other)->create();
        $this->publish($other, 'Degradê');
        $client = $this->client();
        $this->actingAs($client);

        Volt::test('feed.index')
            ->call('toggleSave', $post->id)
            ->assertSee('Guardado')
            ->call('toggleFollow', $this->business->id)
            ->assertSee('A seguir')
            ->call('setTab', 'seguir')
            ->assertSee('Tranças com pontas encaracoladas')
            ->assertDontSee('Degradê');

        $this->assertSame(1, $post->fresh()->saves_count);
        $this->assertTrue($client->favorites()->where('business_id', $this->business->id)->whereNull('service_id')->exists());
        $this->get(route('client.favorites'))->assertOk()->assertSee('As minhas ideias')->assertSee('Negócios que segue');
    }

    public function test_save_count_only_shows_from_five(): void
    {
        $post = $this->publish();
        $post->forceFill(['saves_count' => 4])->save();
        $this->get('/vitrine')->assertDontSee('4 guardaram');

        $post->forceFill(['saves_count' => 5])->save();
        $this->get('/vitrine')->assertSee('5 guardaram');
    }

    public function test_three_reports_hide_the_post(): void
    {
        $post = $this->publish();

        foreach (range(1, 3) as $i) {
            $this->actingAs($this->client());
            Volt::test('feed.index')->call('openReport', $post->id)->set('reason', 'not_theirs')->call('report')->assertSee('Obrigado pela denúncia');
        }

        $this->assertNotNull($post->fresh()->hidden_at);
        $this->get('/vitrine')->assertDontSee('Tranças com pontas encaracoladas');

        $this->actingAs($this->business->owner);
        Volt::test('posts.index')->assertSee('Escondida: várias denúncias');
    }

    public function test_followed_and_nearby_come_first(): void
    {
        $far = Business::factory()->create(['name' => 'Longe', 'category' => 'barbearia', 'municipality' => 'Viana']);
        Service::factory()->for($far)->create();
        $this->publish($this->business, 'Perto e antigo')->forceFill(['created_at' => now()->subDays(2)])->save();
        $this->publish($far, 'Longe e novo');

        Volt::test('feed.index', ['municipality' => 'Talatona'])->assertSeeInOrder(['Perto e antigo', 'Longe e novo']);
    }

    public function test_quero_este_opens_the_booking_with_the_staff_member(): void
    {
        $staff = $this->business->staffMembers()->create(['name' => 'Joana']);
        $staff->services()->attach($this->service->id);

        // O estado do componente vai na página: o serviço e a Joana já escolhidos.
        $this->get('/rainha?servicos='.$this->service->id.'&com='.$staff->id)->assertOk()
            ->assertSee('&quot;staffId&quot;:'.$staff->id, false)
            ->assertSee('aria-pressed="true"', false);
    }

    public function test_old_link_goes_to_the_vitrine(): void
    {
        $this->get('/trabalhos?trabalho=5')->assertRedirect('/vitrine?trabalho=5');
    }
}
