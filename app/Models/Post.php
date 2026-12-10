<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Um trabalho publicado no feed: até 5 fotos, uma legenda e, opcionalmente,
 * o serviço/prato/tipo e o profissional (para «Quero este»).
 */
class Post extends Model
{
    public const MAX_PHOTOS = 5;

    /** Denúncias que escondem a publicação até ser revista. */
    public const REPORTS_TO_HIDE = 3;

    /** A partir de quantos guardados se mostra o número. */
    public const SHOW_SAVES_FROM = 5;

    public const REPORT_REASONS = [
        'not_theirs' => 'Não é trabalho deste negócio',
        'offensive' => 'Ofensivo ou impróprio',
        'spam' => 'Publicidade enganosa ou spam',
    ];

    protected $fillable = ['staff_member_id', 'service_id', 'catalog_item_id', 'unit_type_id', 'caption'];

    protected function casts(): array
    {
        return ['hidden_at' => 'datetime', 'moderated_at' => 'datetime', 'saves_count' => 'integer', 'reports_count' => 'integer'];
    }

    protected static function booted(): void
    {
        // As fotos apagam o ficheiro ao serem apagadas (PostPhoto::booted).
        static::deleting(fn (Post $post) => $post->photos->each->delete());
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(PostPhoto::class)->orderBy('position');
    }

    public function staffMember(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function catalogItem(): BelongsTo
    {
        return $this->belongsTo(CatalogItem::class);
    }

    public function unitType(): BelongsTo
    {
        return $this->belongsTo(UnitType::class);
    }

    public function saves(): HasMany
    {
        return $this->hasMany(PostSave::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(PostReport::class);
    }

    /** Visíveis no feed: não escondidas e de negócios que aparecem no Explorar. */
    public function scopeVisible(Builder $query): void
    {
        $query->whereNull('hidden_at')->whereHas('business', fn (Builder $b) => $b->listed());
    }

    /** "Corte + barba", "Muamba de galinha", "SUV" — o que é, se o dono indicou. */
    public function itemName(): ?string
    {
        return $this->service?->name ?? $this->catalogItem?->name ?? $this->unitType?->name;
    }

    /** "5.000 Kz", "45.000 Kz por dia" ou null. */
    public function priceLine(): ?string
    {
        if ($this->service) {
            return format_kz($this->service->price);
        }

        if ($this->catalogItem && $this->catalogItem->price !== null) {
            return format_kz($this->catalogItem->price);
        }

        if ($this->unitType) {
            foreach ($this->business->rentPeriods() as $period) {
                if (($price = $this->unitType->priceFor($period)) !== null) {
                    return format_kz($price).' por '.$this->business->periodWord($period);
                }
            }
        }

        return null;
    }

    /** Link de «Quero este»: a página do negócio, com o serviço e o profissional já escolhidos. */
    public function bookUrl(): string
    {
        $query = array_filter([
            'servicos' => $this->service?->is_active ? $this->service_id : null,
            'com' => $this->service?->is_active ? $this->staff_member_id : null,
        ]);

        return url($this->business->slug).($query ? '?'.http_build_query($query) : '');
    }

    public function shareUrl(): string
    {
        return route('feed', ['trabalho' => $this->id]);
    }
}
