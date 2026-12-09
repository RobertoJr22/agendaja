<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Zona de um negócio do modelo Mesa/lugar: Sala principal, Esplanada, Sala VIP, Campo 1… */
class Zone extends Model
{
    /** Máximo de zonas por negócio. */
    public const MAX = 20;

    protected $fillable = ['name', 'description', 'min_spend', 'min_party', 'accepts_online', 'position'];

    protected function casts(): array
    {
        return [
            'min_spend' => 'decimal:2',
            'min_party' => 'integer',
            'accepts_online' => 'boolean',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function spots(): HasMany
    {
        return $this->hasMany(Spot::class)->ordered();
    }

    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('id');
    }

    /** Aceita reservas online e o grupo tem o mínimo de pessoas da zona. */
    public function takesParty(int $people): bool
    {
        return $this->accepts_online && $people >= ($this->min_party ?? 1);
    }

    /** As regras da zona numa frase, como o cliente as vê: "Consumo mínimo 50.000 Kz por mesa · Grupos de 6 ou mais". */
    public function rulesLine(): ?string
    {
        return collect([
            $this->min_spend !== null && (float) $this->min_spend > 0 ? 'Consumo mínimo '.format_kz($this->min_spend).' por mesa' : null,
            $this->min_party > 1 ? "Grupos de {$this->min_party} ou mais" : null,
        ])->filter()->implode(' · ') ?: null;
    }
}
