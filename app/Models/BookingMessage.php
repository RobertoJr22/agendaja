<?php

namespace App\Models;

use App\Enums\Party;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookingMessage extends Model
{
    protected $fillable = ['sender', 'body', 'late_minutes', 'read_at'];

    protected function casts(): array
    {
        return [
            'sender' => Party::class,
            'read_at' => 'datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
