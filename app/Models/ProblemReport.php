<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** Um problema reportado à equipa do AgendaJá (página «Reportar um problema»). */
class ProblemReport extends Model
{
    /** Assuntos para todos (clientes, negócios e visitantes). */
    public const CATEGORIES = [
        'booking' => ['Problema com uma marcação ou reserva', 'calendar-days'],
        'business_conduct' => ['Um negócio não cumpriu ou portou-se mal', 'building-storefront'],
        'fraud' => ['Burla, negócio falso ou pedido de dinheiro suspeito', 'shield-exclamation'],
        'price' => ['Preço ou cobrança diferente do que estava no app', 'banknotes'],
        'content' => ['Conteúdo impróprio (foto, avaliação, novidade, mensagem)', 'flag'],
        'safety' => ['Senti-me em perigo ou fui assediado(a)', 'exclamation-triangle'],
        'account' => ['Não consigo entrar ou problema com a minha conta', 'user-circle'],
        'privacy' => ['Os meus dados ou a minha privacidade', 'lock-closed'],
        'bug' => ['Algo no app não funciona', 'bug-ant'],
        'suggestion' => ['Sugestão para melhorar o AgendaJá', 'light-bulb'],
        'other' => ['Outro assunto', 'ellipsis-horizontal'],
    ];

    /** Assuntos a mais para quem tem um negócio. */
    public const BUSINESS_CATEGORIES = [
        'abusive_customer' => ['Cliente abusivo ou marcações falsas', 'user-minus'],
        'unfair_review' => ['Avaliação falsa ou injusta', 'star'],
        'appeal' => ['O meu negócio foi suspenso e quero pedir revisão', 'scale'],
    ];

    public const STATUSES = [
        'new' => 'Recebido',
        'reviewing' => 'Em análise',
        'resolved' => 'Resolvido',
        'dismissed' => 'Arquivado',
    ];

    protected $fillable = ['user_id', 'role', 'category', 'body', 'business_id', 'booking_code', 'screenshot_path', 'page_url'];

    protected function casts(): array
    {
        return ['handled_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::deleted(fn (ProblemReport $r) => $r->screenshot_path && Storage::disk('local')->delete($r->screenshot_path));
    }

    /** Os assuntos que esta pessoa pode escolher. */
    public static function categoriesFor(?User $user): array
    {
        return $user && ! $user->isClient() ? self::CATEGORIES + self::BUSINESS_CATEGORIES : self::CATEGORIES;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    public function categoryLabel(): string
    {
        return (self::CATEGORIES + self::BUSINESS_CATEGORIES)[$this->category][0] ?? $this->category;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    /** Os mais graves aparecem primeiro no painel. */
    public function isUrgent(): bool
    {
        return in_array($this->category, ['safety', 'fraud'], true);
    }
}
