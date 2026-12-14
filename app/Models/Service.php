<?php

namespace App\Models;

use App\Enums\ServiceLocation;
use App\Models\Concerns\FiltersContent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Service extends Model
{
    use FiltersContent, HasFactory;

    /** Campos verificados pelo filtro de conteúdo (+18 e palavrões). */
    protected array $filtered = ['name', 'description'];

    protected $fillable = ['name', 'description', 'duration_minutes', 'price', 'is_active', 'location'];

    protected $attributes = ['location' => 'on_site'];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'is_active' => 'boolean',
            'location' => ServiceLocation::class,
        ];
    }

    protected static function booted(): void
    {
        // Um serviço novo fica, por defeito, com todos os funcionários ativos.
        static::created(function (Service $service) {
            $service->staffMembers()->attach($service->business->staffMembers()->active()->pluck('id'));
        });
    }

    public function staffMembers(): BelongsToMany
    {
        return $this->belongsToMany(StaffMember::class);
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** Serviços que se podem fazer ao domicílio (só ao domicílio ou nos dois). */
    public function scopeAtHome(Builder $query): void
    {
        $query->whereIn('location', [ServiceLocation::Home, ServiceLocation::Both]);
    }
}
