<?php

namespace App\Models;

use App\Models\Concerns\FiltersContent;
use App\Support\ImageUpload;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/** Tipo de unidade no modelo Quarto: "Quarto duplo", "Suite", "Toyota Hilux", "Salão principal". */
class UnitType extends Model
{
    use FiltersContent;

    /** Campos verificados pelo filtro de conteúdo (+18 e palavrões). */
    protected array $filtered = ['name', 'description'];

    /** Máximo de tipos por negócio. */
    public const MAX = 30;

    /** Máximo de fotos por tipo. */
    public const MAX_PHOTOS = 4;

    protected $fillable = ['name', 'description', 'amenities', 'photos', 'max_guests', 'price', 'price_hour', 'price_month', 'is_active', 'position'];

    /** Coluna do preço de cada período. */
    public const PRICE_COLUMNS = ['hour' => 'price_hour', 'day' => 'price', 'month' => 'price_month'];

    protected function casts(): array
    {
        return [
            'amenities' => 'array',
            'photos' => 'array',
            'max_guests' => 'integer',
            'price' => 'decimal:2',
            'price_hour' => 'decimal:2',
            'price_month' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function units(): HasMany
    {
        return $this->hasMany(Unit::class)->ordered();
    }

    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('id');
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** @return list<string> */
    public function photoUrls(): array
    {
        return array_map(fn (string $path) => Storage::disk('public')->url($path), $this->photos ?? []);
    }

    /** Cópias pequenas, para os cartões. */
    public function photoSmallUrls(): array
    {
        return array_map(fn (string $path) => ImageUpload::smallUrl($path), $this->photos ?? []);
    }

    /** Preço deste tipo num período (hour, day, month); null = não aluga assim. */
    public function priceFor(string $period): ?float
    {
        $value = $this->{self::PRICE_COLUMNS[$period]};

        return $value === null ? null : (float) $value;
    }

    public function guestsLabel(): string
    {
        return $this->max_guests === 1 ? '1 pessoa' : 'até '.$this->max_guests.' pessoas';
    }
}
