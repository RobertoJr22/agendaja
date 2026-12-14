<?php

namespace App\Actions;

use App\Models\Business;
use App\Models\Post;
use App\Models\User;
use App\Support\Alerts;
use App\Support\ImageUpload;
use App\Support\ReportNote;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Vitrine: publicar (o dono), guardar e denunciar (os clientes).
 * Seguir um negócio = favorito sem serviço (User::favorites).
 */
class PublishPost
{
    /**
     * @param  list<UploadedFile>  $photos
     * @param  array{service_id?: ?int, staff_member_id?: ?int, catalog_item_id?: ?int, unit_type_id?: ?int}  $links
     * @param  string  $kind  work (trabalho, com botão) | notice (anúncio, só informa)
     * @param  bool  $comments  comentários ligados (escolhe-se aqui; não muda depois)
     * @param  bool  $showCounts  os clientes veem o número de reações e de comentários (idem)
     */
    public function publish(Business $business, array $photos, ?string $caption, array $links = [], string $kind = 'work', bool $comments = true, bool $showCounts = true): Post
    {
        $kind = isset(Post::KINDS[$kind]) ? $kind : 'work';

        if ($photos === [] || count($photos) > Post::MAX_PHOTOS) {
            throw ValidationException::withMessages(['photos' => 'Junte de 1 a '.Post::MAX_PHOTOS.' fotos.']);
        }

        // Só coisas deste negócio (um anúncio não liga a nada).
        $links = $kind === 'notice' ? [] : [
            'service_id' => $this->own($business->services(), $links['service_id'] ?? null),
            'staff_member_id' => $this->own($business->staffMembers(), $links['staff_member_id'] ?? null),
            'catalog_item_id' => $this->own($business->catalogItems(), $links['catalog_item_id'] ?? null),
            'unit_type_id' => $this->own($business->unitTypes(), $links['unit_type_id'] ?? null),
        ];

        $paths = array_map(fn (UploadedFile $file) => ImageUpload::store($file, 'posts/'.$business->id, 1600), $photos);

        $post = DB::transaction(function () use ($business, $paths, $caption, $links, $kind, $comments, $showCounts) {
            $post = $business->posts()->create($links + ['caption' => trim((string) $caption) ?: null, 'kind' => $kind, 'comments_enabled' => $comments, 'show_counts' => $showCounts]);

            foreach ($paths as $i => $path) {
                $post->photos()->create(['path' => $path, 'position' => $i]);
            }

            return $post;
        });

        DB::afterCommit(fn () => Alerts::postPublished($post));

        return $post;
    }

    /** Guardar ou deixar de guardar. Devolve se ficou guardado. */
    public function toggleSave(User $user, Post $post): bool
    {
        $save = $user->postSaves()->where('post_id', $post->id)->first();

        if ($save) {
            $save->delete();
            $post->decrement('saves_count');

            return false;
        }

        $user->postSaves()->create(['post_id' => $post->id]);
        $post->increment('saves_count');
        Alerts::postSaved($post);

        return true;
    }

    /** Seguir ou deixar de seguir o negócio. Devolve se ficou a seguir. */
    public function toggleFollow(User $user, Business $business): bool
    {
        $follow = $user->favorites()->where('business_id', $business->id)->whereNull('service_id')->first();

        if ($follow) {
            $follow->delete();

            return false;
        }

        $user->favorites()->create(['business_id' => $business->id, 'service_id' => null]);
        Alerts::followed($user, $business);

        return true;
    }

    /** Denunciar (uma vez por pessoa). Com várias denúncias, a publicação fica escondida. */
    public function report(User $user, Post $post, string $reason, ?string $note = null): void
    {
        if (! isset(Post::REPORT_REASONS[$reason])) {
            throw ValidationException::withMessages(['reason' => 'Escolha o motivo.']);
        }

        $note = ReportNote::check($reason, $note, 'reportNote');

        if ($post->business->user_id === $user->id || $post->reports()->where('user_id', $user->id)->exists()) {
            return;
        }

        $post->reports()->create(['user_id' => $user->id, 'reason' => $reason, 'note' => $note]);
        $post->increment('reports_count');
        $post->forceFill(['moderated_at' => null])->save(); // volta à fila de moderação

        if ($post->reports_count >= Post::REPORTS_TO_HIDE && ! $post->hidden_at) {
            $post->forceFill(['hidden_at' => now()])->save();
            Alerts::postHidden($post);
        }
    }

    private function own($relation, ?int $id): ?int
    {
        return $id && $relation->whereKey($id)->exists() ? $id : null;
    }
}
