<?php

namespace App\Models;

use App\Enums\LateFeeType;
use Illuminate\Database\Eloquent\Collection;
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

    protected static function booted(): void
    {
        // Todo o negócio começa com um funcionário (com o nome do dono), para poder receber marcações.
        static::created(function (Business $business) {
            $business->staffMembers()->create(['name' => $business->owner?->name ?: $business->name]);
        });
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

    public function staffMembers(): HasMany
    {
        return $this->hasMany(StaffMember::class);
    }

    /** Funcionários ativos que fazem todos estes serviços, pela ordem da equipa. */
    public function eligibleStaff(array $serviceIds = []): Collection
    {
        return $this->staffMembers()->active()->doingAll($serviceIds)->ordered()->get();
    }

    public function complaints(): HasMany
    {
        return $this->hasMany(Complaint::class);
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
        'reset-password', 'verify-email', 'confirm-password', 'clientes', 'equipa', 'termos', 'privacidade', 'reclamacoes', 'conta', 'livewire', 'flux', 'build', 'storage',
    ];

    /**
     * As regras em frases simples, como o cliente as vê antes de confirmar.
     *
     * @return array<int, array{icon: string, text: string, highlight?: bool}>
     */
    public function publicRules(?float $bookingTotal = null): array
    {
        $rules = [];

        $rules[] = ['icon' => 'clock', 'text' => $this->tolerance_minutes > 0
            ? "Tolerância de {$this->tolerance_minutes} min para atrasos. Atrasos podem encurtar o atendimento."
            : 'Sem tolerância para atrasos. Atrasos podem encurtar o atendimento.'];

        if ($this->late_fee_enabled && $this->late_fee_value) {
            $fee = $this->late_fee_type === LateFeeType::Percent
                ? rtrim(rtrim(number_format((float) $this->late_fee_value, 2, ',', ''), '0'), ',').'% do valor'
                : format_kz($this->late_fee_value);

            if ($bookingTotal !== null && $this->late_fee_type === LateFeeType::Percent) {
                $fee .= ' ('.format_kz(round($bookingTotal * (float) $this->late_fee_value / 100, 2)).')';
            }

            $rules[] = ['icon' => 'exclamation-triangle', 'highlight' => true,
                'text' => "Atrasos superiores a {$this->tolerance_minutes} min têm multa de {$fee}."];
        }

        $deadline = $this->cancel_deadline_minutes;
        $plural = fn (int $n, string $one, string $many) => $n.' '.($n === 1 ? $one : $many);

        $rules[] = ['icon' => 'x-circle', 'text' => match (true) {
            $deadline === 0 => 'Pode cancelar ou remarcar a qualquer momento.',
            $deadline % 1440 === 0 => 'Pode cancelar ou remarcar até '.$plural($deadline / 1440, 'dia', 'dias').' antes.',
            $deadline % 60 === 0 => 'Pode cancelar ou remarcar até '.$plural($deadline / 60, 'hora', 'horas').' antes.',
            default => "Pode cancelar ou remarcar até {$deadline} min antes.",
        }];

        $rules[] = ['icon' => 'user-minus', 'text' => "Após {$this->no_show_block_threshold} faltas sem aviso, deixa de poder marcar online."];
        $rules[] = ['icon' => 'banknotes', 'text' => 'O pagamento é feito no local, depois do atendimento.'];

        return $rules;
    }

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
