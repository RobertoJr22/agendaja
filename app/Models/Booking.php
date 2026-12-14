<?php

namespace App\Models;

use App\Enums\BookingStatus;
use App\Enums\Party;
use App\Enums\PaymentMethod;
use App\Enums\ServiceLocation;
use App\Jobs\NotifyWaitlist;
use App\Models\Concerns\FiltersContent;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\URL;

class Booking extends Model
{
    use FiltersContent, HasFactory;

    /** Campos verificados pelo filtro de conteúdo (+18 e palavrões). */
    protected array $filtered = ['notes', 'guest_name'];

    protected $fillable = [
        'customer_id', 'user_id', 'staff_member_id', 'staff_requested', 'party_size', 'spot_id', 'zone_id', 'zone_requested', 'unit_type_id', 'unit_id', 'guests', 'stay_from', 'stay_to', 'nights', 'rent_period', 'code', 'manage_token', 'starts_at', 'ends_at', 'occupied_until',
        'status', 'cancelled_by', 'cancelled_at', 'notes', 'is_walk_in',
        'rules_accepted_at', 'total_price', 'arrived_at', 'late_minutes',
        'late_fee', 'late_fee_waived', 'paid_at', 'payment_method', 'amount_paid',
        'reminder_sent_at', 'reminder_soon_sent_at', 'review_requested_at', 'rebook_nudged_at', 'deal_id', 'promotion_id', 'promo_discount', 'discount', 'group_code', 'guest_name',
        'location', 'travel_minutes', 'travel_fee', 'home_municipality', 'home_neighborhood', 'home_address', 'home_landmark',
        'deposit_amount', 'deposit_status', 'deposit_due_at', 'deposit_proof_path', 'deposit_sent_at', 'deposit_received_at', 'deposit_refund_to',
    ];

    protected $attributes = ['location' => 'on_site', 'travel_minutes' => 0, 'travel_fee' => 0];

    protected $hidden = ['manage_token'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'occupied_until' => 'datetime',
            'occupied_from' => 'datetime',
            'location' => ServiceLocation::class,
            'travel_fee' => 'decimal:2',
            'cancelled_at' => 'datetime',
            'rules_accepted_at' => 'datetime',
            'arrived_at' => 'datetime',
            'paid_at' => 'datetime',
            'reminder_sent_at' => 'datetime',
            'reminder_soon_sent_at' => 'datetime',
            'review_requested_at' => 'datetime',
            'rebook_nudged_at' => 'datetime',
            'discount' => 'decimal:2',
            'promo_discount' => 'decimal:2',
            'status' => BookingStatus::class,
            'cancelled_by' => Party::class,
            'payment_method' => PaymentMethod::class,
            'is_walk_in' => 'boolean',
            'staff_requested' => 'boolean',
            'zone_requested' => 'boolean',
            'party_size' => 'integer',
            'guests' => 'integer',
            'nights' => 'integer',
            'stay_from' => 'immutable_date',
            'stay_to' => 'immutable_date',
            'late_fee_waived' => 'boolean',
            'total_price' => 'decimal:2',
            'late_fee' => 'decimal:2',
            'amount_paid' => 'decimal:2',
            'deposit_amount' => 'decimal:2',
            'deposit_due_at' => 'datetime',
            'deposit_sent_at' => 'datetime',
            'deposit_received_at' => 'datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** Mesa ou lugar (reservas do modelo Mesa/lugar). */
    public function spot(): BelongsTo
    {
        return $this->belongsTo(Spot::class);
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function unitType(): BelongsTo
    {
        return $this->belongsTo(UnitType::class);
    }

    /** Reserva sem hora marcada que se possa mudar online (mesa ou estadia): cancela-se e faz-se outra. */
    public function cannotReschedule(): bool
    {
        return $this->isReservation() || $this->isStay();
    }

    /** "14:00 – 15:00", ou numa estadia "5 dez – 8 dez". */
    public function timeLine(): string
    {
        if ($this->isStay()) {
            if ($this->rentPeriod() === 'hour') {
                return $this->starts_at->translatedFormat('j M').' · '.$this->starts_at->format('H:i').' – '.$this->ends_at->format('H:i');
            }

            $last = $this->rentPeriod() === 'day' && $this->business->chargesPerDay() ? $this->stay_to->subDay() : $this->stay_to;

            return $this->stay_from->translatedFormat('j M').' – '.$last->translatedFormat('j M');
        }

        return $this->starts_at->format('H:i').' – '.$this->ends_at->format('H:i');
    }

    /** Pagamentos apontados (modelo Quarto): aluguer, prolongamentos e extras. */
    public function payments(): HasMany
    {
        return $this->hasMany(BookingPayment::class)->orderBy('id');
    }

    /** Quanto do aluguer (com prolongamentos) ainda falta receber. Os extras não contam. */
    public function rentDue(): float
    {
        $paid = $this->relationLoaded('payments')
            ? $this->payments->where('kind', '!=', 'extra')->sum('amount')
            : $this->payments()->where('kind', '!=', 'extra')->sum('amount');

        return max(0, round((float) $this->total_price - (float) $paid, 2));
    }

    /** Aluguer do modelo Quarto: 'hour', 'day' (dias ou noites) ou 'month'. */
    public function rentPeriod(): string
    {
        return $this->rent_period ?: 'day';
    }

    /** "3 horas", "2 noites", "1 dia", "3 meses". */
    public function rentAmount(): string
    {
        $n = (int) $this->nights;

        return $n.' '.match ($this->rentPeriod()) {
            'hour' => $n === 1 ? 'hora' : 'horas',
            'month' => $n === 1 ? 'mês' : 'meses',
            default => $n === 1 ? $this->business->stayWords()['per'] : $this->business->stayWords()['pers'],
        };
    }

    /** É uma estadia (modelo Quarto: datas de entrada e saída)? */
    public function isStay(): bool
    {
        return $this->stay_from !== null;
    }

    /** É uma reserva de mesa/lugar (e não uma marcação de serviço)? */
    public function isReservation(): bool
    {
        return $this->party_size !== null;
    }

    /** "reserva" ou "marcação", para os textos. */
    public function word(): string
    {
        return $this->isReservation() || $this->isStay() ? 'reserva' : 'marcação';
    }

    /** O que foi marcado, numa linha: "Corte + Barba" ou "Mesa para 4 pessoas · Sala VIP". */
    public function summary(): string
    {
        if ($this->isStay()) {
            $w = $this->business->stayWords();
            $people = $this->guests === 1 ? '1 pessoa' : $this->guests.' pessoas';

            return ($this->unitType?->name ?? ucfirst($w['unit'])).' · '.$this->rentAmount().' · '.$people;
        }

        if (! $this->isReservation()) {
            return $this->items->pluck('name')->join(' + ').($this->guest_name ? ' · para '.$this->guest_name : '');
        }

        $people = $this->party_size === 1 ? '1 pessoa' : $this->party_size.' pessoas';

        return ucfirst($this->business->spotWord()).' para '.$people.($this->zone ? ' · '.$this->zone->name : '');
    }

    protected static function booted(): void
    {
        // Toda a marcação pertence a um funcionário; sem indicação, fica com o primeiro da equipa.
        static::creating(function (Booking $booking) {
            // Reservas de mesa não ocupam a agenda de nenhum profissional.
            if ($booking->party_size !== null || $booking->stay_from !== null) {
                return;
            }

            $booking->staff_member_id ??= StaffMember::query()
                ->where('business_id', $booking->business_id)
                ->active()
                ->ordered()
                ->value('id');
        });

        // Quem marca nesse dia já não precisa do aviso «Avisa-me se abrir vaga».
        static::created(function (Booking $booking) {
            if ($booking->user_id && $booking->starts_at) {
                WaitlistEntry::where('user_id', $booking->user_id)->where('business_id', $booking->business_id)
                    ->whereDate('date', $booking->starts_at->toDateString())->delete();
            }
        });

        // Abriu uma hora (cancelamento ou remarcação): avisa quem está à espera nesse dia.
        static::updated(function (Booking $booking) {
            if ($booking->isStay()) {
                return;
            }

            $cancelled = $booking->wasChanged('status') && $booking->status === BookingStatus::Cancelled
                && $booking->getOriginal('status') === BookingStatus::Confirmed;
            $moved = $booking->wasChanged('starts_at') && $booking->status === BookingStatus::Confirmed;
            $day = $moved ? CarbonImmutable::parse($booking->getOriginal('starts_at')) : $booking->starts_at;

            if (($cancelled || $moved) && $day && $day->isFuture()
                && WaitlistEntry::where('business_id', $booking->business_id)->whereDate('date', $day->toDateString())->waiting()->exists()) {
                NotifyWaitlist::dispatch($booking->business, $day->toDateString())->afterCommit();
            }
        });

        // O profissional fica ocupado desde a saída para o domicílio (deslocação antes do atendimento).
        static::saving(function (Booking $booking) {
            if ($booking->starts_at && ($booking->occupied_from === null || $booking->isDirty(['starts_at', 'travel_minutes']))) {
                $booking->occupied_from = $booking->starts_at->copy()->subMinutes((int) $booking->travel_minutes);
            }
        });
    }

    public function isAtHome(): bool
    {
        return $this->location === ServiceLocation::Home;
    }

    /** "Rua 5, casa 12, Morro Bento, Belas" */
    public function homeAddressLine(): ?string
    {
        return $this->isAtHome()
            ? collect([$this->home_address, $this->home_neighborhood, $this->home_municipality])->filter()->unique()->implode(', ')
            : null;
    }

    /** Conta Cliente da marcação (vazio nas marcações ao balcão e nas antigas ainda não recuperadas). */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function staffMember(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class);
    }

    /** IDs dos serviços da marcação que ainda existem. */
    public function serviceIds(): array
    {
        return $this->items->pluck('service_id')->filter()->map(fn ($id) => (int) $id)->values()->all();
    }

    public function items(): HasMany
    {
        return $this->hasMany(BookingService::class);
    }

    /** Reclamação privada do cliente (no máximo uma). */
    /** As outras marcações do mesmo grupo (marcar para várias pessoas). */
    public function groupMates(): Collection
    {
        return $this->group_code
            ? static::query()->where('business_id', $this->business_id)->where('group_code', $this->group_code)->whereKeyNot($this->id)->with('staffMember')->orderBy('id')->get()
            : new Collection;
    }

    /** Promoção que valeu nesta marcação (o dono aplica a oferta ao receber). */
    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class);
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }

    public function complaint(): HasOne
    {
        return $this->hasOne(Complaint::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(BookingMessage::class)->oldest();
    }

    /** Marcações que ocupam a agenda (confirmadas ou concluídas). */
    public function scopeOccupying(Builder $query): void
    {
        $query->whereIn('status', [BookingStatus::Confirmed, BookingStatus::Completed]);
    }

    // ── Sinal (App\Actions\HandleDeposit) ─────────────────────────

    /** Falta pagar o sinal ou o dono ainda não confirmou o comprovativo. */
    public function depositPending(): bool
    {
        return in_array($this->deposit_status, ['awaiting', 'sent'], true);
    }

    /** O cliente ainda tem de pagar e enviar o comprovativo. */
    public function depositAwaiting(): bool
    {
        return $this->deposit_status === 'awaiting';
    }

    /** Sinal já recebido pelo negócio (conta para o valor final). */
    public function depositPaid(): float
    {
        return $this->deposit_status === 'received' ? (float) $this->deposit_amount : 0.0;
    }

    /** "Falta o sinal", "Sinal recebido"… (null = sem sinal). */
    public function depositLabel(): ?string
    {
        return match ($this->deposit_status) {
            'awaiting' => 'Falta o sinal',
            'sent' => 'Comprovativo enviado',
            'received' => 'Sinal recebido',
            'to_refund' => 'Sinal por devolver',
            'refunded' => 'Sinal devolvido',
            'kept' => 'Sinal fica com o negócio',
            'expired' => 'Sinal não pago a tempo',
            'rejected' => 'Sinal não recebido',
            default => null,
        };
    }

    /** Link para ver o comprovativo (assinado, válido 30 minutos). */
    public function depositProofUrl(): ?string
    {
        return $this->deposit_proof_path
            ? URL::temporarySignedRoute('deposit.proof', now()->addMinutes(30), $this)
            : null;
    }

    /** O que falta pagar no local: valor a pagar menos o sinal já recebido. */
    public function leftToPay(): float
    {
        return max(0, round($this->amountDue() - $this->depositPaid(), 2));
    }

    /** Valor a pagar: serviços + multa (se não foi perdoada). */
    public function amountDue(): float
    {
        $fee = $this->late_fee_waived ? 0 : (float) $this->late_fee;

        return (float) $this->total_price + $fee;
    }
}
