<?php

namespace App\Models;

use App\Models\Concerns\FiltersContent;
use App\Support\ImageUpload;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Novidade de 24 h: uma vaga de última hora (com desconto opcional) ou uma novidade com texto e foto.
 * Some ao fim de 24 h, à hora da vaga, ou quando a vaga é marcada.
 */
class Deal extends Model
{
    use FiltersContent;

    /** Campos verificados pelo filtro de conteúdo (+18 e palavrões). */
    protected array $filtered = ['text'];

    public const DISCOUNTS = [10, 15, 20, 25, 30, 50];

    /** Máximo de novidades ativas ao mesmo tempo, por negócio. */
    public const MAX_ACTIVE = 5;

    protected $fillable = ['kind', 'text', 'photo_path', 'service_id', 'staff_member_id', 'starts_at', 'discount_percent', 'is_auto', 'expires_at'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'taken_at' => 'datetime',
            'is_auto' => 'boolean',
            'discount_percent' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::deleted(fn (Deal $deal) => ImageUpload::delete($deal->photo_path));
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function staffMember(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class);
    }

    /** Ainda a valer: não expirou e, se é vaga, ainda não foi marcada. */
    public function scopeActive(Builder $query): void
    {
        $query->where('expires_at', '>', now())->whereNull('taken_at');
    }

    public function isSlot(): bool
    {
        return $this->kind === 'slot';
    }

    public function isActive(): bool
    {
        return $this->expires_at->isFuture() && ! $this->taken_at;
    }

    public function photoUrl(): ?string
    {
        return ImageUpload::smallUrl($this->photo_path); // só aparece em miniatura
    }

    /** "Hoje às 15:00" / "Amanhã às 09:30". */
    public function whenLine(): ?string
    {
        if (! $this->starts_at) {
            return null;
        }

        $day = $this->starts_at->isToday() ? 'Hoje' : ($this->starts_at->isTomorrow() ? 'Amanhã' : ucfirst($this->starts_at->translatedFormat('l, j M')));

        return $day.' às '.$this->starts_at->format('H:i');
    }

    /** Preço do serviço com o desconto aplicado (ou null). */
    public function dealPrice(): ?float
    {
        if (! $this->service) {
            return null;
        }

        return round((float) $this->service->price * (100 - (int) $this->discount_percent) / 100, 2);
    }

    /** O título curto do círculo e do email: "Vaga hoje às 15:00 · −20%". */
    public function headline(): string
    {
        if (! $this->isSlot()) {
            return $this->text ?: 'Novidade';
        }

        return 'Vaga '.mb_strtolower((string) $this->whenLine()).($this->discount_percent ? ' · −'.$this->discount_percent.'%' : '');
    }

    /** Link para marcar a vaga (ou ver o negócio). */
    public function url(): string
    {
        return $this->isSlot()
            ? url($this->business->slug).'?'.http_build_query(['novidade' => $this->id])
            : url($this->business->slug);
    }
}
