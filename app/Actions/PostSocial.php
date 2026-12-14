<?php

namespace App\Actions;

use App\Models\Post;
use App\Models\PostComment;
use App\Models\User;
use App\Support\Alerts;
use App\Support\ContentFilter;
use App\Support\ReportNote;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Vitrine: reações e comentários.
 * - Reação: uma por pessoa; tocar na mesma tira, noutra troca.
 * - Comentário: quem escreveu edita ou apaga; o dono do negócio apaga qualquer um na sua publicação;
 *   todos podem denunciar. Os comentários só existem se o dono os ligou ao publicar.
 */
class PostSocial
{
    /** Comentários por pessoa, por minuto (contra spam). */
    public const COMMENTS_PER_MINUTE = 5;

    /** Devolve a reação que ficou (ou null, se a tirou). */
    public function react(User $user, Post $post, string $key): ?string
    {
        if (! isset(Post::REACTIONS[$key])) {
            throw ValidationException::withMessages(['reaction' => 'Reação inválida.']);
        }

        return DB::transaction(function () use ($user, $post, $key) {
            $current = $post->reactions()->where('user_id', $user->id)->lockForUpdate()->first();

            if ($current && $current->emoji === $key) {
                $current->delete();
                $post->decrement('reactions_count');

                return null;
            }

            if ($current) {
                $current->update(['emoji' => $key]);
            } else {
                $post->reactions()->create(['user_id' => $user->id, 'emoji' => $key]);
                $post->increment('reactions_count');
                DB::afterCommit(fn () => Alerts::postReacted($post, $user));
            }

            return $key;
        });
    }

    /** Reagir a um comentário (as mesmas reações; uma por pessoa). Devolve a que ficou, ou null. */
    public function reactComment(User $user, PostComment $comment, string $key): ?string
    {
        if (! isset(Post::REACTIONS[$key])) {
            throw ValidationException::withMessages(['reaction' => 'Reação inválida.']);
        }

        return DB::transaction(function () use ($user, $comment, $key) {
            $current = $comment->reactions()->where('user_id', $user->id)->lockForUpdate()->first();

            if ($current && $current->emoji === $key) {
                $current->delete();
                $comment->decrement('reactions_count');

                return null;
            }

            if ($current) {
                $current->update(['emoji' => $key]);
            } else {
                $comment->reactions()->create(['user_id' => $user->id, 'emoji' => $key]);
                $comment->increment('reactions_count');
                DB::afterCommit(fn () => Alerts::commentReacted($comment, $user));
            }

            return $key;
        });
    }

    public function comment(User $user, Post $post, string $body): PostComment
    {
        abort_unless($post->comments_enabled, 403);

        $body = $this->clean($body);

        $key = 'comment:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, self::COMMENTS_PER_MINUTE)) {
            throw ValidationException::withMessages(['body' => 'Está a comentar muito depressa. Espere um minuto.']);
        }
        RateLimiter::hit($key, 60);

        $comment = DB::transaction(function () use ($user, $post, $body) {
            $comment = $post->comments()->create(['user_id' => $user->id, 'body' => $body]);
            $post->increment('comments_count');

            return $comment;
        });

        Alerts::postCommented($comment);

        return $comment;
    }

    /** Só quem escreveu. */
    public function edit(User $user, PostComment $comment, string $body): void
    {
        abort_unless($comment->user_id === $user->id, 403);

        $comment->update(['body' => $this->clean($body)]);
        $comment->forceFill(['edited_at' => now()])->save();
    }

    /** Quem escreveu, ou o dono do negócio da publicação. */
    public function delete(User $user, PostComment $comment): void
    {
        abort_unless($this->canDelete($user, $comment), 403);

        DB::transaction(function () use ($comment) {
            $post = $comment->post;
            $comment->delete();
            if ($post->comments_count > 0) {
                $post->decrement('comments_count');
            }
        });
    }

    public function canDelete(?User $user, PostComment $comment): bool
    {
        return $user && ($comment->user_id === $user->id || $comment->post->business->user_id === $user->id);
    }

    /** Uma vez por pessoa. Com várias denúncias, o comentário esconde-se até a equipa o rever. */
    public function report(User $user, PostComment $comment, string $reason, ?string $note = null): void
    {
        if (! isset(PostComment::REPORT_REASONS[$reason])) {
            throw ValidationException::withMessages(['commentReason' => 'Escolha o motivo.']);
        }

        $note = ReportNote::check($reason, $note, 'commentNote');

        if ($comment->user_id === $user->id || $comment->reports()->where('user_id', $user->id)->exists()) {
            return;
        }

        $comment->reports()->create(['user_id' => $user->id, 'reason' => $reason, 'note' => $note]);
        $comment->increment('reports_count');
        $comment->forceFill(['moderated_at' => null])->save();

        if ($comment->reports_count >= PostComment::REPORTS_TO_HIDE && ! $comment->hidden_at) {
            $comment->forceFill(['hidden_at' => now()])->save();
            $comment->post->decrement('comments_count');
            Alerts::admins('flag', 'Comentário escondido por denúncias', $comment->post->business->name.' · «'.str($comment->body)->limit(60).'». Reveja na Moderação.', route('admin.moderation', ['ver' => 'comentarios']));
        }
    }

    private function clean(string $body): string
    {
        $body = trim(preg_replace("/\n{3,}/", "\n\n", $body));

        if ($body === '') {
            throw ValidationException::withMessages(['body' => 'Escreva o comentário.']);
        }
        if (mb_strlen($body) > PostComment::MAX_LENGTH) {
            throw ValidationException::withMessages(['body' => 'No máximo '.PostComment::MAX_LENGTH.' letras.']);
        }
        if (! ContentFilter::isClean($body)) {
            throw ValidationException::withMessages(['body' => ContentFilter::MESSAGE]);
        }

        return $body;
    }
}
