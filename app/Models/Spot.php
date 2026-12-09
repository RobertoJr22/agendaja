<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Lugar que se reserva no modelo Mesa/lugar: uma mesa, um campo, uma sala. */
class Spot extends Model
{
    /** Máximo de lugares por negócio. */
    public const MAX = 150;

    protected $fillable = ['zone_id', 'name', 'min_seats', 'max_seats', 'is_active', 'position'];

    protected function casts(): array
    {
        return [
            'min_seats' => 'integer',
            'max_seats' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('id');
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** O grupo cabe neste lugar? */
    public function fits(int $people): bool
    {
        return $people >= $this->min_seats && $people <= $this->max_seats;
    }

    /** "até 4 pessoas", "2–4 pessoas" ou "8 pessoas". */
    public function seatsLabel(): string
    {
        return match (true) {
            $this->min_seats === $this->max_seats => $this->max_seats.' pessoas',
            $this->min_seats <= 1 => 'até '.$this->max_seats.' pessoas',
            default => $this->min_seats.'–'.$this->max_seats.' pessoas',
        };
    }
}
