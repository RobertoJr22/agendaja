<?php

namespace App\Models;

use App\Enums\LateFeeType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Business extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'slug', 'phone', 'address', 'description', 'notice',
        'buffer_minutes', 'min_notice_minutes', 'max_days_ahead',
        'cancel_deadline_minutes', 'tolerance_minutes',
        'max_active_bookings_per_phone', 'no_show_block_threshold',
        'late_fee_enabled', 'late_fee_type', 'late_fee_value',
    ];

    /** Valores por defeito (iguais aos da base de dados), disponíveis logo após create(). */
    protected $attributes = [
        'buffer_minutes' => 0,
        'min_notice_minutes' => 60,
        'max_days_ahead' => 30,
        'cancel_deadline_minutes' => 120,
        'tolerance_minutes' => 15,
        'max_active_bookings_per_phone' => 2,
        'no_show_block_threshold' => 3,
        'late_fee_enabled' => false,
    ];

    protected function casts(): array
    {
        return [
            'late_fee_enabled' => 'boolean',
            'late_fee_type' => LateFeeType::class,
            'late_fee_value' => 'decimal:2',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    public function workingHours(): HasMany
    {
        return $this->hasMany(WorkingHour::class);
    }

    public function blockedPeriods(): HasMany
    {
        return $this->hasMany(BlockedPeriod::class);
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /** Horário inicial sugerido: seg–sex 08:00–12:00 e 13:00–17:00, sábado 08:00–13:00. */
    public function createDefaultSchedule(): void
    {
        $rows = [];

        foreach ([1, 2, 3, 4, 5] as $day) {
            $rows[] = ['weekday' => $day, 'opens_at' => '08:00', 'closes_at' => '12:00'];
            $rows[] = ['weekday' => $day, 'opens_at' => '13:00', 'closes_at' => '17:00'];
        }

        $rows[] = ['weekday' => 6, 'opens_at' => '08:00', 'closes_at' => '13:00'];

        $this->workingHours()->createMany($rows);
    }

    /** Endereços que não podem ser usados como link de negócio. */
    public const RESERVED_SLUGS = [
        'dashboard', 'login', 'register', 'logout', 'settings', 'servicos', 'horarios',
        'negocio', 'marcacoes', 'marcacao', 'admin', 'api', 'up', 'forgot-password',
        'reset-password', 'verify-email', 'confirm-password', 'livewire', 'flux', 'build', 'storage',
    ];

    /** Multa sugerida para um atraso, ou 0 se não se aplica. */
    public function lateFeeFor(int $lateMinutes, float $bookingTotal): float
    {
        if (! $this->late_fee_enabled || $lateMinutes <= $this->tolerance_minutes || ! $this->late_fee_value) {
            return 0.0;
        }

        return match ($this->late_fee_type) {
            LateFeeType::Fixed => (float) $this->late_fee_value,
            LateFeeType::Percent => round($bookingTotal * (float) $this->late_fee_value / 100, 2),
            default => 0.0,
        };
    }
}
