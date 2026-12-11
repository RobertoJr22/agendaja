<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Uma notificação no sininho do app. */
class AppNotification extends Model
{
    /**
     * Categorias. As «essenciais» não se desligam (só o push das outras é que se pode desligar).
     * [rótulo, descrição, essencial?, só para donos?]
     */
    public const CATEGORIES = [
        'bookings' => ['Marcações', 'Confirmações, alterações, cancelamentos e lembretes.', true, false],
        'messages' => ['Mensagens', 'Mensagens e notas de voz sobre uma marcação.', false, false],
        'queue' => ['Fila', 'Quando está quase a sua vez e quando chega a sua vez.', true, false],
        'promos' => ['Novidades e vagas', 'Vagas de última hora e novidades dos negócios que segue, lembretes para voltar e pedidos de avaliação.', false, false],
        'social' => ['Seguidores e respostas', 'Novos seguidores, guardados e respostas às suas avaliações.', false, false],
        'business' => ['O meu negócio', 'Novas marcações, cancelamentos, reclamações e avaliações.', false, true],
        'summary' => ['Resumo da semana', 'O resumo de segunda-feira do seu negócio.', false, true],
        'agendaja' => ['Equipa do AgendaJá', 'Avisos da equipa e o estado dos seus reportes.', true, false],
    ];

    /** Quantas se guardam por pessoa (as mais antigas apagam-se). */
    public const KEEP = 100;

    protected $fillable = ['user_id', 'category', 'icon', 'title', 'body', 'url'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeUnread(Builder $query): Builder
    {
        return $query->whereNull('read_at');
    }

    public static function isEssential(string $category): bool
    {
        return (bool) (self::CATEGORIES[$category][2] ?? false);
    }

    /** As categorias que esta pessoa vê nas preferências. */
    public static function categoriesFor(User $user): array
    {
        return array_filter(self::CATEGORIES, fn (array $c) => ! $c[3] || ! $user->isClient());
    }
}
