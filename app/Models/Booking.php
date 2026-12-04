<?php

namespace App\Models;

use App\Enums\BookingStatus;
use App\Enums\Party;
use App\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Booking extends Model
{
    use HasFactory;

    protected $fillable = [
        'customer_id', 'code', 'manage_token', 'starts_at', 'ends_at', 'occupied_until',
        'status', 'cancelled_by', 'cancelled_at', 'notes', 'is_walk_in',
        'rules_accepted_at', 'total_price', 'arrived_at', 'late_minutes',
        'late_fee', 'late_fee_waived', 'paid_at', 'payment_method', 'amount_paid',
        'reminder_sent_at',
    ];

    protected $hidden = ['manage_token'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'occupied_until' => 'datetime',
            'cancelled_at' => 'datetime',
            'rules_accepted_at' => 'datetime',
            'arrived_at' => 'datetime',
            'paid_at' => 'datetime',
            'reminder_sent_at' => 'datetime',
            'status' => BookingStatus::class,
            'cancelled_by' => Party::class,
            'payment_method' => PaymentMethod::class,
            'is_walk_in' => 'boolean',
            'late_fee_waived' => 'boolean',
            'total_price' => 'decimal:2',
            'late_fee' => 'decimal:2',
            'amount_paid' => 'decimal:2',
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

    public function items(): HasMany
    {
        return $this->hasMany(BookingService::class);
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

    /** Valor a pagar: serviços + multa (se não foi perdoada). */
    public function amountDue(): float
    {
        $fee = $this->late_fee_waived ? 0 : (float) $this->late_fee;

        return (float) $this->total_price + $fee;
    }
}
