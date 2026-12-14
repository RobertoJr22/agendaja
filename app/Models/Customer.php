<?php

namespace App\Models;

use App\Models\Concerns\FiltersContent;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Notifications\Notifiable;

class Customer extends Model
{
    use FiltersContent, HasFactory, Notifiable;

    /** Campos verificados pelo filtro de conteúdo (+18 e palavrões). */
    protected array $filtered = ['name'];

    protected $fillable = ['name', 'phone', 'email', 'no_show_count', 'is_blocked', 'loyalty_redeemed'];

    protected function casts(): array
    {
        return ['is_blocked' => 'boolean'];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /** SMS/WhatsApp: o telefone indicado na marcação. */
    public function routeNotificationForText(): ?string
    {
        return $this->phone;
    }

    /** "João Manuel" → "JM" */
    public function initials(): string
    {
        return collect(preg_split('/\s+/', trim($this->name)))
            ->filter()->take(2)
            ->map(fn (string $part) => mb_strtoupper(mb_substr($part, 0, 1)))
            ->implode('');
    }
}
