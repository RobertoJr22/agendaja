<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Código de entrada enviado por SMS/WhatsApp (só se guarda o hash). */
class PhoneCode extends Model
{
    protected $fillable = ['phone', 'code_hash', 'attempts', 'expires_at', 'used_at'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime'];
    }
}
