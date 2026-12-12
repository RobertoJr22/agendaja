<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Um pagamento apontado pelo dono numa reserva do modelo Quarto:
 * o aluguer (rent), um prolongamento (extension) ou um extra na devolução (extra).
 */
class BookingPayment extends Model
{
    protected $fillable = ['kind', 'amount', 'method', 'note'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'method' => PaymentMethod::class,
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** "Aluguer", "Prolongamento" ou o motivo do extra. */
    public function label(): string
    {
        return match ($this->kind) {
            'extension' => 'Prolongamento',
            'deposit' => 'Sinal',
            'extra' => $this->note ?: 'Extra',
            default => 'Aluguer',
        };
    }
}
