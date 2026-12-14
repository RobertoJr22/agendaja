<?php

namespace App\Models;

use App\Models\Concerns\FiltersContent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Avaliação pública de um cliente atendido (1 a 5 estrelas e um comentário opcional). */
class Review extends Model
{
    use FiltersContent;

    /** Campos verificados pelo filtro de conteúdo (+18 e palavrões). */
    protected array $filtered = ['comment', 'reply'];

    protected $fillable = ['business_id', 'booking_id', 'customer_id', 'rating', 'comment', 'reply', 'replied_at'];

    protected function casts(): array
    {
        return ['rating' => 'integer', 'replied_at' => 'datetime'];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** "Maria K." — só o primeiro nome e a inicial, para a página pública. */
    public function authorName(): string
    {
        $parts = preg_split('/\s+/', trim((string) $this->customer?->name)) ?: [];
        $first = $parts[0] ?? 'Cliente';
        $last = count($parts) > 1 ? ' '.mb_strtoupper(mb_substr(end($parts), 0, 1)).'.' : '';

        return $first.$last;
    }
}
