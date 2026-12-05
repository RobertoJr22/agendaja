<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Morada guardada por uma conta Cliente (serviços ao domicílio). */
class ClientAddress extends Model
{
    public const MAX_PER_USER = 5;

    protected $fillable = ['municipality', 'neighborhood', 'address', 'landmark'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** "Rua 5, casa 12 · Morro Bento, Belas" */
    public function line(): string
    {
        return $this->address.' · '.collect([$this->neighborhood, $this->municipality])->filter()->unique()->implode(', ');
    }
}
