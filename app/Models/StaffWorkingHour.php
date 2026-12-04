<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Horário próprio de um funcionário num dia da semana (dentro do horário do negócio). */
class StaffWorkingHour extends Model
{
    public $timestamps = false;

    protected $fillable = ['weekday', 'starts_at', 'ends_at'];

    public function staffMember(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class);
    }
}
