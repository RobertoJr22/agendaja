<?php

namespace App\Models;

use App\Support\ImageUpload;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Promoção de um negócio, de um tipo escolhido pelo dono (PromoType). Fica «Em análise» até a
 * equipa do AgendaJá a rever: a equipa escreve o título e o texto da publicidade, pode juntar uma
 * imagem, aprova (ou recusa com motivo) e, nas de tempo limitado, avisa os clientes.
 */
class Promotion extends Model
{
    public const STATUSES = [
        'pending' => ['Em análise', 'amber'],
        'active' => ['Ativa', 'emerald'],
        'paused' => ['Pausada', 'zinc'],
        'rejected' => ['Recusada', 'red'],
        'ended' => ['Terminada', 'zinc'],
    ];

    /** Aniversário: quantos dias vale a oferta, a contar do dia dos anos. */
    public const BIRTHDAY_DAYS = [1, 3, 7, 15, 30];

    protected $fillable = ['promo_type_id', 'offer', 'conditions', 'valid_days', 'starts_on', 'ends_on', 'owner_note', 'status', 'headline', 'text', 'image_path', 'reject_reason'];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'approved_at' => 'datetime',
            'published_at' => 'datetime',
            'valid_days' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::deleted(fn (Promotion $p) => ImageUpload::delete($p->image_path));
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(PromoType::class, 'promo_type_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** Aprovada e ainda a valer (as de tempo limitado acabam no último dia). */
    public function scopeLive(Builder $query): void
    {
        $query->where('status', 'active')->where(fn (Builder $q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', today()));
    }

    /** Ainda conta (para não pedir duas do mesmo tipo): em análise, ativa ou pausada. */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', ['pending', 'active', 'paused']);
    }

    public function mechanic(): string
    {
        return $this->type?->mechanic ?? '';
    }

    public function isLive(): bool
    {
        return $this->status === 'active' && (! $this->ends_on || $this->ends_on->endOfDay()->isFuture());
    }

    /** O que o cliente vê como título: o da equipa, ou a oferta do dono. */
    public function title(): string
    {
        return $this->headline ?: $this->offer;
    }

    public function statusLabel(): string
    {
        if ($this->status === 'active' && ! $this->isLive()) {
            return 'Terminada';
        }

        return self::STATUSES[$this->status][0] ?? $this->status;
    }

    public function statusColor(): string
    {
        return $this->status === 'active' && ! $this->isLive() ? 'zinc' : (self::STATUSES[$this->status][1] ?? 'zinc');
    }

    /** "Na semana dos anos", "Na primeira visita", "De 15 a 22 dez". */
    public function whenLine(): string
    {
        return match ($this->mechanic()) {
            'birthday' => match ($this->valid_days ?: 7) {
                1 => 'No dia dos anos',
                7 => 'Na semana dos anos',
                default => 'Nos '.$this->valid_days.' dias a seguir aos anos',
            },
            'first_visit' => 'Na primeira visita',
            'limited' => $this->starts_on && $this->ends_on
                ? ($this->starts_on->isSameDay($this->ends_on) ? 'Só '.$this->starts_on->translatedFormat('j M') : 'De '.$this->starts_on->translatedFormat('j M').' a '.$this->ends_on->translatedFormat('j M'))
                : 'Por tempo limitado',
            default => '',
        };
    }

    public function imageUrl(): ?string
    {
        return ImageUpload::smallUrl($this->image_path);
    }
}
