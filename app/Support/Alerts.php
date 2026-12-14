<?php

namespace App\Support;

use App\Jobs\NotifyPostFollowers;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Post;
use App\Models\PostComment;
use App\Models\Review;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * Notificações do sininho para momentos que não têm email/SMS próprio:
 * avaliações, seguidores, guardados, cartão de fidelidade, moderação, etc.
 * Uma falha aqui nunca estraga a ação principal.
 */
class Alerts
{
    // ── Para o dono ─────────────────────────────────────────────

    public static function reviewReceived(Review $review): void
    {
        $business = $review->business;

        self::to($business->owner, 'business', 'star', 'Nova avaliação: '.str_repeat('★', $review->rating),
            ($review->customer?->name ?? 'Um cliente').($review->comment ? ': «'.$review->comment.'»' : ' avaliou a visita.'),
            Route::has('reviews.index') ? route('reviews.index') : route('dashboard'));
    }

    public static function followed(User $follower, Business $business): void
    {
        // Uma vez por dia por pessoa (seguir/deixar de seguir não enche o sininho).
        if (! Cache::add('alert:follow:'.$business->id.':'.$follower->id, 1, now()->addDay())) {
            return;
        }

        $total = $business->favorites()->whereNull('service_id')->count();

        self::to($business->owner, 'social', 'heart', 'Novo seguidor',
            str($follower->name)->before(' ').' começou a seguir '.$business->name.'. Já tem '.$total.' '.($total === 1 ? 'seguidor' : 'seguidores').'.',
            route('posts.index'));
    }

    public static function postSaved(Post $post): void
    {
        $n = (int) $post->saves_count;

        if (! in_array($n, [5, 10, 25, 50, 100, 250, 500, 1000], true) || ! Cache::add('alert:saves:'.$post->id.':'.$n, 1, now()->addYear())) {
            return;
        }

        self::to($post->business->owner, 'social', 'bookmark', 'O seu trabalho está a fazer sucesso',
            $n.' pessoas guardaram uma das suas publicações.', route('posts.index'));
    }

    /** Reações: aviso agrupado, só em marcos (1.ª, 5, 10, 25…), para não encher o sininho. */
    public static function postReacted(Post $post, User $by): void
    {
        $n = (int) $post->fresh()->reactions_count;

        if ($by->id === $post->business->user_id || ! in_array($n, [1, 5, 10, 25, 50, 100, 250, 500, 1000], true)
            || ! Cache::add('alert:reactions:'.$post->id.':'.$n, 1, now()->addYear())) {
            return;
        }

        self::to($post->business->owner, 'social', 'heart', $n === 1 ? 'Primeira reação na sua publicação' : $n.' reações numa publicação',
            $n === 1 ? str($by->name)->before(' ').' reagiu a uma publicação sua.' : 'Os clientes estão a gostar do que publicou.',
            route('feed', ['trabalho' => $post->id]));
    }

    /** Reações num comentário: avisa quem o escreveu na 1.ª, 5.ª, 10.ª… */
    public static function commentReacted(PostComment $comment, User $by): void
    {
        $n = (int) $comment->fresh()->reactions_count;

        if ($by->id === $comment->user_id || ! in_array($n, [1, 5, 10, 25, 50, 100], true)
            || ! Cache::add('alert:comment-reactions:'.$comment->id.':'.$n, 1, now()->addYear())) {
            return;
        }

        self::to($comment->user, 'social', 'heart', $n === 1 ? 'Reagiram ao seu comentário' : $n.' reações no seu comentário',
            '«'.str($comment->body)->limit(80).'»', route('feed', ['trabalho' => $comment->post_id, 'comentarios' => 1]));
    }

    /**
     * Comentário novo: avisa o dono (no máximo 1 aviso por publicação por hora).
     * Quando é o dono a responder, avisa quem já comentou (1 vez por dia por publicação).
     */
    public static function postCommented(PostComment $comment): void
    {
        $post = $comment->post;
        $owner = $post->business->owner;
        $url = route('feed', ['trabalho' => $post->id, 'comentarios' => 1]);

        if ($comment->user_id !== $owner?->id) {
            if (Cache::add('alert:comment:'.$post->id.':'.now()->format('YmdH'), 1, now()->addHour())) {
                self::to($owner, 'social', 'chat-bubble-left', 'Comentário novo',
                    str($comment->user->name)->before(' ').': «'.str($comment->body)->limit(80).'»', $url);
            }

            return;
        }

        $post->comments()->where('user_id', '!=', $owner->id)->whereNull('hidden_at')->with('user')->latest()->limit(50)->get()
            ->pluck('user')->unique('id')
            ->each(function (User $user) use ($post, $comment, $url) {
                if (Cache::add('alert:reply:'.$post->id.':'.$user->id.':'.now()->toDateString(), 1, now()->addDay())) {
                    self::to($user, 'social', 'chat-bubble-left-right', $post->business->name.' respondeu',
                        '«'.str($comment->body)->limit(80).'»', $url);
                }
            });
    }

    public static function businessSuspended(Business $business): void
    {
        self::to($business->owner, 'agendaja', 'no-symbol', 'O seu negócio foi suspenso',
            'Deixou de aparecer aos clientes'.($business->suspended_reason ? ': '.$business->suspended_reason : '.').' Pode pedir revisão.',
            route('report', ['assunto' => 'appeal']));
    }

    public static function businessRestored(Business $business): void
    {
        self::to($business->owner, 'agendaja', 'check-circle', 'O seu negócio voltou a estar visível',
            $business->name.' aparece outra vez no Explorar e na Vitrine.', route('dashboard'));
    }

    public static function postRemoved(Post $post): void
    {
        self::to($post->business->owner, 'agendaja', 'trash', 'Uma publicação foi removida',
            'A equipa do AgendaJá removeu uma publicação por não cumprir as regras'.($post->caption ? ' («'.str($post->caption)->limit(60).'»)' : '').'.',
            route('posts.index'));
    }

    // ── Para o cliente ──────────────────────────────────────────

    public static function reviewReplied(Review $review): void
    {
        if (! $review->reply) {
            return;
        }

        $booking = $review->booking;

        self::to($booking?->user, 'social', 'chat-bubble-left-ellipsis', $review->business->name.' respondeu à sua avaliação',
            '«'.$review->reply.'»', $booking ? route('booking.show', $booking->manage_token) : url($review->business->slug));
    }

    public static function reviewRemoved(Review $review): void
    {
        self::to($review->booking?->user, 'agendaja', 'trash', 'A sua avaliação foi removida',
            'A sua avaliação de '.$review->business->name.' foi removida por não cumprir as regras do AgendaJá.', route('report'));
    }

    /** Depois de uma visita concluída: falta 1 carimbo, ou o prémio está pronto. */
    public static function loyalty(Booking $booking): void
    {
        $card = Loyalty::card($booking->business, $booking->customer);

        if (! $card || ! $booking->user) {
            return;
        }

        $raw = $card['visits'] - (int) $booking->customer->loyalty_redeemed * $card['every'];

        if ($raw === $card['every']) {
            self::to($booking->user, 'promos', 'gift', 'Ganhou um prémio! 🎉',
                'O seu cartão de '.$booking->business->name.' está completo: '.$card['reward'].'. Mostre-o na próxima visita.', url($booking->business->slug));
        } elseif ($raw === $card['every'] - 1) {
            self::to($booking->user, 'promos', 'gift', 'Só falta uma visita',
                'Na próxima visita a '.$booking->business->name.' ganha: '.$card['reward'].'.', url($booking->business->slug));
        }
    }

    public static function unitChanged(Booking $booking): void
    {
        self::to($booking->user, 'bookings', 'key', 'Mudança na sua reserva',
            $booking->business->name.' passou a sua reserva para '.$booking->unit?->name.'.', route('booking.show', $booking->manage_token));
    }

    public static function stayExtended(Booking $booking): void
    {
        self::to($booking->user, 'bookings', 'arrow-path', ucfirst($booking->word()).' prolongada',
            $booking->business->name.': '.$booking->timeLine().'.', route('booking.show', $booking->manage_token));
    }

    public static function extraCharged(Booking $booking, float $extra, ?string $note): void
    {
        self::to($booking->user, 'bookings', 'banknotes', 'Extra registado',
            $booking->business->name.' registou '.format_kz($extra).($note ? ' ('.$note.')' : '').' na sua '.$booking->word().'.', route('booking.show', $booking->manage_token));
    }

    /** Um negócio que a pessoa segue publicou um trabalho (no máximo 1 por negócio por dia). */
    public static function postPublished(Post $post): void
    {
        $business = $post->business;

        if (! Cache::add('alert:posted:'.$business->id.':'.now()->toDateString(), 1, now()->endOfDay())) {
            return;
        }

        // Na fila: com muitos seguidores, o dono não fica à espera ao publicar.
        NotifyPostFollowers::dispatch($post)->afterCommit();
    }

    /** Corre na fila (App\Jobs\NotifyPostFollowers). */
    public static function sendPostToFollowers(Post $post): void
    {
        $business = $post->business;

        User::query()
            ->whereIn('id', $business->favorites()->whereNull('service_id')->select('user_id'))
            ->lazyById(200)
            ->each(fn (User $user) => self::to($user, 'promos', 'photo', $business->name.' publicou um trabalho novo',
                $post->caption ? str($post->caption)->limit(120)->toString() : 'Veja as fotos novas na Vitrine.', route('feed')));
    }

    // ── Para os administradores ─────────────────────────────────

    public static function admins(string $icon, string $title, string $body, string $url): void
    {
        User::query()->where('is_admin', true)->get()->each(fn (User $admin) => self::to($admin, 'agendaja', $icon, $title, $body, $url));
    }

    public static function newBusiness(Business $business): void
    {
        self::admins('building-storefront', 'Novo negócio: '.$business->name, ($business->categoryLabel() ?? 'Negócio').($business->municipality ? ' · '.$business->municipality : '').'.',
            route('admin.businesses', ['q' => $business->slug]));
    }

    public static function postHidden(Post $post): void
    {
        self::admins('flag', 'Publicação escondida por denúncias', $post->business->name.' · '.$post->reports_count.' denúncias. Reveja na Moderação.', route('admin.moderation'));
    }

    // ────────────────────────────────────────────────────────────

    private static function to(?User $user, string $category, string $icon, string $title, string $body, ?string $url): void
    {
        try {
            Inbox::add($user, compact('category', 'icon', 'title', 'body', 'url'));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
