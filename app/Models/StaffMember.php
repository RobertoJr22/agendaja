<?php

namespace App\Models;

use App\Enums\BookingStatus;
use App\Models\Concerns\FiltersContent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Funcionário de um negócio (Fase 1: um registo, sem conta).
 * Cada funcionário tem a sua agenda: duas marcações à mesma hora
 * só são possíveis com funcionários diferentes.
 */
class StaffMember extends Model
{
    use FiltersContent;

    /** Campos verificados pelo filtro de conteúdo (+18 e palavrões). */
    protected array $filtered = ['name'];

    protected $fillable = ['name', 'color', 'is_active', 'uses_business_hours', 'sort_order'];

    /** Iguais aos da base de dados, disponíveis logo após create(). */
    protected $attributes = [
        'color' => 'teal',
        'is_active' => true,
        'uses_business_hours' => true,
        'sort_order' => 0,
    ];

    /** Cores da agenda. Classes completas para o Tailwind as encontrar. */
    public const COLORS = [
        'teal' => ['label' => 'Verde-água', 'dot' => 'bg-teal-500', 'soft' => 'bg-teal-50 text-teal-800 ring-teal-200 dark:bg-teal-500/10 dark:text-teal-200 dark:ring-teal-500/30'],
        'sky' => ['label' => 'Azul', 'dot' => 'bg-sky-500', 'soft' => 'bg-sky-50 text-sky-800 ring-sky-200 dark:bg-sky-500/10 dark:text-sky-200 dark:ring-sky-500/30'],
        'violet' => ['label' => 'Violeta', 'dot' => 'bg-violet-500', 'soft' => 'bg-violet-50 text-violet-800 ring-violet-200 dark:bg-violet-500/10 dark:text-violet-200 dark:ring-violet-500/30'],
        'amber' => ['label' => 'Âmbar', 'dot' => 'bg-amber-500', 'soft' => 'bg-amber-50 text-amber-800 ring-amber-200 dark:bg-amber-500/10 dark:text-amber-200 dark:ring-amber-500/30'],
        'rose' => ['label' => 'Rosa', 'dot' => 'bg-rose-500', 'soft' => 'bg-rose-50 text-rose-800 ring-rose-200 dark:bg-rose-500/10 dark:text-rose-200 dark:ring-rose-500/30'],
        'lime' => ['label' => 'Lima', 'dot' => 'bg-lime-500', 'soft' => 'bg-lime-50 text-lime-800 ring-lime-200 dark:bg-lime-500/10 dark:text-lime-200 dark:ring-lime-500/30'],
        'orange' => ['label' => 'Laranja', 'dot' => 'bg-orange-500', 'soft' => 'bg-orange-50 text-orange-800 ring-orange-200 dark:bg-orange-500/10 dark:text-orange-200 dark:ring-orange-500/30'],
        'fuchsia' => ['label' => 'Fúcsia', 'dot' => 'bg-fuchsia-500', 'soft' => 'bg-fuchsia-50 text-fuchsia-800 ring-fuchsia-200 dark:bg-fuchsia-500/10 dark:text-fuchsia-200 dark:ring-fuchsia-500/30'],
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'uses_business_hours' => 'boolean',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class);
    }

    public function workingHours(): HasMany
    {
        return $this->hasMany(StaffWorkingHour::class);
    }

    public function blockedPeriods(): HasMany
    {
        return $this->hasMany(BlockedPeriod::class);
    }

    public function complaints(): HasMany
    {
        return $this->hasMany(Complaint::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('id');
    }

    /** Funcionários que fazem todos estes serviços. */
    public function scopeDoingAll(Builder $query, array $serviceIds): void
    {
        $serviceIds = array_values(array_unique(array_map('intval', $serviceIds)));

        if ($serviceIds === []) {
            return;
        }

        $query->whereHas('services', fn ($q) => $q->whereIn('services.id', $serviceIds), '=', count($serviceIds));
    }

    public function futureBookingsCount(): int
    {
        return $this->bookings()
            ->where('status', BookingStatus::Confirmed)
            ->where('starts_at', '>=', now())
            ->count();
    }

    public function colorClasses(string $variant = 'dot'): string
    {
        return (self::COLORS[$this->color] ?? self::COLORS['teal'])[$variant];
    }

    public function initials(): string
    {
        return str($this->name)->explode(' ')->filter()->take(2)->map(fn ($p) => mb_substr($p, 0, 1))->implode('');
    }

    public function firstName(): string
    {
        return (string) str($this->name)->before(' ');
    }
}
