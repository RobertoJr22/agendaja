<?php

namespace App\Models;

use App\Models\Concerns\FiltersContent;
use App\Support\ImageUpload;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Artigo do menu ou catálogo de um negócio (modelo Contacto). */
class CatalogItem extends Model
{
    use FiltersContent;

    /** Campos verificados pelo filtro de conteúdo (+18 e palavrões). */
    protected array $filtered = ['name', 'description'];

    /** Máximo de artigos por negócio. */
    public const MAX = 100;

    protected $fillable = ['name', 'description', 'price', 'photo_path', 'position', 'is_active'];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // Ao apagar o artigo, apaga também a foto.
        static::deleted(function (CatalogItem $item) {
            if ($item->photo_path) {
                ImageUpload::delete($item->photo_path);
            }
        });
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('id');
    }

    public function photoUrl(): ?string
    {
        return ImageUpload::smallUrl($this->photo_path); // só aparece em miniatura
    }
}
