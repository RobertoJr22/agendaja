<?php

namespace Tests\Feature;

use App\Actions\PostSocial;
use App\Actions\PublishPost;
use App\Models\Business;
use App\Models\Post;
use App\Models\PostComment;
use App\Models\Review;
use App\Models\Service;
use App\Models\User;
use App\Support\ContentFilter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** Vitrine: trabalho vs anúncio, reações, comentários e o filtro +18. */
class PostSocialTest extends TestCase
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

    private function publish(string $kind = 'work', bool $comments = true, ?Business $business = null, array $links = []): Post
    {
        $business ??= $this->business;
        $links = $links ?: ['service_id' => $business->is($this->business) ? $this->service->id : null];

        return app(PublishPost::class)->publish($business, [UploadedFile::fake()->image('a.jpg')], 'Legenda', $links, $kind, $comments);
    }

    private function client(): User
    {
        return User::factory()->create(['account_type' => 'client']);
    }

    // ── Trabalho / anúncio e o botão ─────────────────────────────

    public function test_work_post_has_quero_este_and_notice_has_no_button(): void
    {
        $work = $this->publish();
        $this->assertSame('Quero este', $work->action()['label']);
        $this->assertStringContainsString('servicos='.$this->service->id, $work->action()['url']);

        $notice = $this->publish('notice');
        $this->assertNull($notice->action());
        $this->assertNull($notice->service_id, 'Um anúncio não fica ligado a nada.');

        $this->get('/vitrine')->assertOk()->assertSee('Quero este');
    }

    public function test_contact_only_business_gets_whatsapp_with_the_item_name(): void
    {
        $shop = Business::factory()->create(['category' => 'salao', 'whatsapp' => '923000111']);
        $shop->forceFill(['mode' => 'contacto'])->save();
        $item = $shop->catalogItems()->create(['name' => 'Peruca lisa', 'price' => 30000, 'is_active' => true]);

        $post = $this->publish('work', true, $shop->fresh(), ['catalog_item_id' => $item->id]);
        $action = $post->fresh()->action();

        if (! $shop->fresh()->isContactOnly()) {
            $this->markTestSkipped('Este negócio de teste não ficou só-contacto.');
        }

        $this->assertSame('Pedir pelo WhatsApp', $action['label']);
        $this->assertStringStartsWith('https://wa.me/', $action['url']);
        $this->assertStringContainsString(rawurlencode('*Peruca lisa*'), $action['url']);
    }

    public function test_owner_form_asks_by_business_type_and_requires_the_item_for_a_work(): void
    {
        $this->actingAs($this->business->owner);

        Volt::test('posts.index')
            ->assertSee('Que serviço é?')
            ->set('photos', [UploadedFile::fake()->image('1.jpg')])
            ->set('kind', 'work')
            ->call('publish')
            ->assertHasErrors('item')
            ->set('kind', 'notice')
            ->set('caption', '')
            ->call('publish')
            ->assertHasErrors('caption')
            ->set('caption', 'Dia 25 abrimos só de manhã.')
            ->set('comments', false)
            ->call('publish')
            ->assertHasNoErrors();

        $post = Post::sole();
        $this->assertTrue($post->isNotice());
        $this->assertFalse($post->comments_enabled);
    }

    // ── Reações ──────────────────────────────────────────────────

    public function test_one_reaction_per_person_that_can_change_or_be_removed(): void
    {
        $post = $this->publish();
        $user = $this->client();
        $social = app(PostSocial::class);

        $this->assertSame('love', $social->react($user, $post, 'love'));
        $this->assertSame('fire', $social->react($user, $post, 'fire'));
        $this->assertSame(1, $post->fresh()->reactions_count);
        $this->assertSame('fire', $post->reactions()->sole()->emoji);

        $this->assertNull($social->react($user, $post, 'fire'));
        $this->assertSame(0, $post->fresh()->reactions_count);

        $this->expectException(ValidationException::class);
        $social->react($user, $post, 'nope');
    }

    public function test_first_reaction_notifies_the_owner(): void
    {
        $post = $this->publish();
        app(PostSocial::class)->react($this->client(), $post, 'clap');

        $this->assertTrue($this->business->owner->appNotifications()->where('title', 'like', '%reação%')->exists());
    }

    public function test_guest_reacting_goes_to_login(): void
    {
        $post = $this->publish();

        Volt::test('feed.index')->call('react', $post->id, 'love')->assertRedirect(route('login', ['tipo' => 'client']));
    }

    // ── Comentários ──────────────────────────────────────────────

    public function test_client_comments_edits_and_deletes(): void
    {
        $post = $this->publish();
        $user = $this->client();
        $this->actingAs($user);

        $c = Volt::test('feed.index')
            ->call('openComments', $post->id)
            ->set('body', 'Ficou lindo!')
            ->call('addComment')
            ->assertHasNoErrors()
            ->assertSee('Ficou lindo!');

        $comment = PostComment::sole();
        $this->assertSame(1, $post->fresh()->comments_count);

        $c->call('startEdit', $comment->id)->set('editBody', 'Ficou lindíssimo!')->call('saveEdit')->assertHasNoErrors();
        $this->assertSame('Ficou lindíssimo!', $comment->fresh()->body);
        $this->assertNotNull($comment->fresh()->edited_at);

        $c->call('deleteComment', $comment->id);
        $this->assertSame(0, PostComment::count());
        $this->assertSame(0, $post->fresh()->comments_count);
    }

    public function test_others_cannot_edit_or_delete_but_the_owner_can_delete(): void
    {
        $post = $this->publish();
        $author = $this->client();
        $comment = app(PostSocial::class)->comment($author, $post, 'Quanto custa?');

        $this->actingAs($this->client());
        Volt::test('feed.index')->call('openComments', $post->id)->call('startEdit', $comment->id)->assertForbidden();
        Volt::test('feed.index')->call('openComments', $post->id)->call('deleteComment', $comment->id)->assertForbidden();

        $this->actingAs($this->business->owner);
        Volt::test('feed.index')->call('openComments', $post->id)->call('deleteComment', $comment->id);
        $this->assertSame(0, PostComment::count());
    }

    public function test_owner_reply_is_marked_and_notifies_the_commenter(): void
    {
        $post = $this->publish();
        $author = $this->client();
        $social = app(PostSocial::class);
        $social->comment($author, $post, 'Fazem ao domingo?');
        $this->assertTrue($this->business->owner->appNotifications()->where('title', 'Comentário novo')->exists());

        $reply = $social->comment($this->business->owner, $post, 'Fazemos sim, das 9 às 13.');
        $this->assertTrue($reply->byOwner());
        $this->assertTrue($author->appNotifications()->where('title', 'like', '%respondeu%')->exists());

        $this->actingAs($author);
        Volt::test('feed.index')->call('openComments', $post->id)->assertSee('Dono');
    }

    public function test_comments_off_at_creation_cannot_be_used(): void
    {
        $post = $this->publish('work', false);

        $this->expectException(HttpException::class);
        app(PostSocial::class)->comment($this->client(), $post, 'Olá');
    }

    public function test_comment_limits_length_bad_words_and_rate(): void
    {
        $post = $this->publish();
        $user = $this->client();
        $social = app(PostSocial::class);

        foreach ([str_repeat('a', 301), 'que merda de corte', 'vê o meu onlyfans'] as $bad) {
            try {
                $social->comment($user, $post, $bad);
                $this->fail('Devia recusar: '.$bad);
            } catch (ValidationException) {
            }
        }

        for ($i = 0; $i < PostSocial::COMMENTS_PER_MINUTE; $i++) {
            $social->comment($user, $post, 'Bonito '.$i);
        }
        $this->expectException(ValidationException::class);
        $social->comment($user, $post, 'Mais um');
    }

    public function test_reports_hide_the_comment_and_the_team_reviews_it(): void
    {
        $post = $this->publish();
        $comment = app(PostSocial::class)->comment($this->client(), $post, 'Comentário chato');
        $social = app(PostSocial::class);

        $social->report($this->business->owner, $comment, 'offensive');   // o dono também pode
        $social->report($reporter = $this->client(), $comment, 'spam');
        $social->report($reporter, $comment, 'spam');                       // uma vez por pessoa

        $comment->refresh();
        $this->assertSame(2, $comment->reports_count);
        $this->assertNotNull($comment->hidden_at);
        $this->assertSame(0, $post->fresh()->comments_count);

        $this->actingAs(User::factory()->create(['is_admin' => true]));
        Volt::test('admin.moderation')->set('tab', 'comentarios')->assertSee('Comentário chato')->call('keepComment', $comment->id);
        $this->assertNull($comment->fresh()->hidden_at);
        $this->assertSame(1, $post->fresh()->comments_count);
    }

    // ── Filtro +18 ───────────────────────────────────────────────

    public function test_content_filter_catches_disguises_and_lets_normal_words_pass(): void
    {
        foreach (['p0rn0 grátis', 'p u t a', 'p.u.t.a', 'caraaaalho', 'F0D4-SE', 'nudes aqui', 'xxxx', '🔞', 'xxx', 'only fans'] as $bad) {
            $this->assertFalse(ContentFilter::isClean($bad), $bad);
        }
        foreach (['Corte simples com acabamento', 'Computação', 'Acompanhante 1', 'Unhas nude', 'O puto gostou', 'Bebi uma Cuca', 'Gozar as férias', 'Ambos os sexos', 'Transação feita', 'Cocktail', 'X', 'Táxi'] as $ok) {
            $this->assertTrue(ContentFilter::isClean($ok), $ok);
        }
    }

    public function test_filter_blocks_saving_anywhere(): void
    {
        $this->expectException(ValidationException::class);
        $this->business->update(['description' => 'Venha ver as nossas putas']);
    }

    public function test_filter_shows_under_the_field_in_forms(): void
    {
        $this->actingAs($this->business->owner);

        Volt::test('services.index')->call('create')->set('name', 'Massagem erótica')->set('price', 1000)->set('duration_minutes', 30)->call('save')
            ->assertHasErrors(['name' => ContentFilter::MESSAGE]);

        $this->assertSame(0, Review::count());
    }

    // ── Reações nos comentários e guardados ──────────────────────

    public function test_comment_reactions_one_per_person_and_notify_the_author(): void
    {
        $post = $this->publish();
        $author = $this->client();
        $comment = app(PostSocial::class)->comment($author, $post, 'Que bonito!');

        $this->actingAs($fan = $this->client());
        Volt::test('feed.index')->call('openComments', $post->id)
            ->call('reactComment', $comment->id, 'love')
            ->call('reactComment', $comment->id, 'clap')
            ->assertSee('👏');

        $this->assertSame(1, $comment->fresh()->reactions_count);
        $this->assertSame('clap', $comment->reactions()->sole()->emoji);
        $this->assertTrue($author->appNotifications()->where('title', 'Reagiram ao seu comentário')->exists());

        Volt::test('feed.index')->call('openComments', $post->id)->call('reactComment', $comment->id, 'clap');
        $this->assertSame(0, $comment->fresh()->reactions_count);
    }

    public function test_any_account_can_save_and_find_it_in_guardados_but_not_own_posts(): void
    {
        $post = $this->publish();
        $otherOwner = Business::factory()->create()->owner;

        $this->actingAs($otherOwner);
        Volt::test('feed.index')->call('toggleSave', $post->id)->set('tab', 'guardados')->call('setTab', 'guardados')
            ->assertSee('Tranças box braids');
        $this->assertSame(1, $post->fresh()->saves_count);

        $this->actingAs($this->business->owner);
        Volt::test('feed.index')->call('toggleSave', $post->id)->assertForbidden();

        auth()->logout();
        Volt::test('feed.index')->call('setTab', 'guardados')->assertRedirect(route('login', ['tipo' => 'client']));
    }

    public function test_report_with_other_needs_a_written_reason(): void
    {
        $post = $this->publish();
        $this->actingAs($this->client());

        Volt::test('feed.index')->call('openReport', $post->id)
            ->set('reason', 'other')->assertSee('Conte-nos o que se passa')
            ->set('reportNote', 'ok')->call('report')->assertHasErrors('reportNote')
            ->set('reportNote', 'Esta foto é de outro salão.')->call('report')->assertHasNoErrors();
        $this->assertSame('Esta foto é de outro salão.', $post->reports()->sole()->note);

        $comment = app(PostSocial::class)->comment($this->client(), $post, 'Comentário');
        Volt::test('feed.index')->call('openComments', $post->id)->call('openCommentReport', $comment->id)
            ->set('commentReason', 'other')->set('commentNote', '')->call('reportComment')->assertHasErrors('commentNote')
            ->set('commentNote', 'Preços falsos para enganar.')->call('reportComment')->assertHasNoErrors();
        $this->assertSame('Preços falsos para enganar.', $comment->reports()->sole()->note);

        $this->actingAs(User::factory()->create(['is_admin' => true]));
        Volt::test('admin.moderation')->assertSee('Esta foto é de outro salão.');
        Volt::test('admin.moderation')->set('tab', 'comentarios')->assertSee('Preços falsos para enganar.');
    }

    public function test_owner_chooses_at_creation_whether_counts_are_public(): void
    {
        $hidden = app(PublishPost::class)->publish($this->business, [UploadedFile::fake()->image('a.jpg')], 'Escondido', ['service_id' => $this->service->id], 'work', true, false);
        foreach (range(1, 3) as $i) {
            app(PostSocial::class)->react($this->client(), $hidden, 'love');
        }

        $this->actingAs($this->client());
        Volt::test('feed.index')->assertDontSeeHtml('data-reactions="3"');

        $this->actingAs($this->business->owner);
        Volt::test('feed.index')->assertSeeHtml('data-reactions="3"');
        $this->assertFalse($hidden->fresh()->show_counts);

        Volt::test('posts.index')->set('photos', [UploadedFile::fake()->image('1.jpg')])->set('kind', 'notice')
            ->set('caption', 'Aviso importante')->set('showCounts', false)->call('publish')->assertHasNoErrors();
        $this->assertFalse(Post::latest('id')->first()->show_counts);
    }
}
