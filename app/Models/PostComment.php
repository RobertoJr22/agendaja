<?php

namespace App\Models;

use App\Models\Concerns\FiltersContent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Comentário numa publicação da Vitrine. Quem escreveu edita ou apaga; o dono do negócio apaga
 * qualquer um na sua publicação; todos podem denunciar (com várias denúncias, fica escondido).
 */
class PostComment extends Model
{
    use FiltersContent;

    public const MAX_LENGTH = 300;

    /** Denúncias que escondem o comentário até a equipa o rever. */
    public const REPORTS_TO_HIDE = 2;

    public const REPORT_REASONS = [
        'adult' => 'Conteúdo para adultos',
        'offensive' => 'Ofensivo ou insultuoso',
        'spam' => 'Spam ou publicidade',
        'other' => 'Outro',
    ];

    /** Campos verificados pelo filtro de conteúdo (+18 e palavrões). */
    protected array $filtered = ['body'];

    protected $fillable = ['user_id', 'body'];

    protected function casts(): array
    {
        return ['edited_at' => 'datetime', 'hidden_at' => 'datetime', 'moderated_at' => 'datetime', 'reports_count' => 'integer', 'reactions_count' => 'integer'];
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reactions(): HasMany
    {
        return $this->hasMany(CommentReaction::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(CommentReport::class);
    }

    public function scopeVisible(Builder $query): void
    {
        $query->whereNull('hidden_at');
    }

    /** Escrito pelo dono do negócio da publicação? */
    public function byOwner(): bool
    {
        return $this->user_id === $this->post->business->user_id;
    }
}
