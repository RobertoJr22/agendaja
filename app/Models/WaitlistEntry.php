<?php

namespace App\Models;

use App\Services\Availability;
use App\Services\TableAvailability;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * «Avisa-me se abrir vaga»: o cliente quer ser avisado se abrir uma hora neste dia.
 * Quando uma marcação é cancelada ou remarcada (App\Jobs\NotifyWaitlist), quem está
 * à espera e cabe na hora que abriu recebe um aviso. Quem marcar primeiro fica com ela.
 */
class WaitlistEntry extends Model
{
    use MassPrunable;

    /** Avisos ativos por cliente, ao mesmo tempo. */
    public const MAX_ACTIVE = 5;

    /** Partes do dia: [nome, hora de início, hora de fim). */
    public const PERIODS = [
        'any' => ['Qualquer hora', 0, 24],
        'morning' => ['Manhã', 0, 12],
        'afternoon' => ['Tarde', 12, 18],
        'evening' => ['Noite', 18, 24],
    ];

    protected $fillable = ['user_id', 'business_id', 'date', 'period', 'service_ids', 'staff_member_id', 'party_size', 'zone_id', 'notified_at'];

    protected function casts(): array
    {
        return [
            'date' => 'immutable_date',
            'service_ids' => 'array',
            'party_size' => 'integer',
            'notified_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function staffMember(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class);
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    /** Ainda à espera (não avisado e o dia ainda não passou). */
    public function scopeWaiting(Builder $query): void
    {
        $query->whereNull('notified_at')->whereDate('date', '>=', today());
    }

    /** Os dias que já passaram apagam-se sozinhos (model:prune). */
    public function prunable(): Builder
    {
        return static::query()->whereDate('date', '<', today()->subDays(7));
    }

    /** "Manhã", "Qualquer hora"… */
    public function periodLabel(): string
    {
        return self::PERIODS[$this->period][0] ?? 'Qualquer hora';
    }

    /** "Corte + Barba", "Mesa para 4 pessoas". */
    public function what(): string
    {
        if ($this->party_size) {
            return ucfirst($this->business->spotWord()).' para '.$this->party_size.($this->party_size === 1 ? ' pessoa' : ' pessoas');
        }

        return $this->business->services()->whereIn('id', $this->service_ids ?? [])->pluck('name')->join(' + ') ?: 'Serviço';
    }

    /**
     * Horas livres agora que servem a este cliente (dia, parte do dia, serviços,
     * profissional ou nº de pessoas).
     *
     * @return Collection<int, CarbonImmutable>
     */
    public function freeTimes(): Collection
    {
        $business = $this->business;
        [, $from, $to] = self::PERIODS[$this->period] ?? self::PERIODS['any'];

        if ($this->party_size) {
            $slots = (new TableAvailability($business))->slotsFor($this->date, $this->party_size, $this->zone_id);
        } else {
            $ids = $this->service_ids ?? [];
            $services = $business->services()->active()->whereIn('id', $ids)->get();

            if ($services->isEmpty() || $services->count() !== count(array_unique($ids))) {
                return collect();
            }

            $staff = $business->eligibleStaff($services->pluck('id')->all());
            $staff = $this->staff_member_id ? $staff->where('id', $this->staff_member_id)->values() : $staff;

            if ($staff->isEmpty()) {
                return collect();
            }

            $slots = (new Availability($business))->slotsFor($this->date, (int) $services->sum('duration_minutes'), staff: $staff);
        }

        return collect($slots)->filter(fn ($slot) => $slot->hour >= $from && $slot->hour < $to)->values();
    }

    /** Link para a página do negócio, já no dia (e com os serviços ou pessoas escolhidos). */
    public function bookingUrl(): string
    {
        return route('booking.public', array_filter([
            'business' => $this->business->slug,
            'dia' => $this->date->toDateString(),
            'servicos' => $this->service_ids ? implode(',', $this->service_ids) : null,
            'pessoas' => $this->party_size,
            'com' => $this->staff_member_id,
        ]));
    }
}
