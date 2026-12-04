<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Serviço incluído numa marcação, com nome/duração/preço do momento da marcação. */
class BookingService extends Model
{
    protected $table = 'booking_service';

    public $timestamps = false;

    protected $fillable = ['service_id', 'name', 'duration_minutes', 'price'];

    protected function casts(): array
    {
        return ['price' => 'decimal:2'];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }
}
