<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Registo do que os administradores fizeram no painel. */
class AdminLog extends Model
{
    protected $fillable = ['user_id', 'action', 'subject', 'note'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function record(string $action, string $subject, ?string $note = null): void
    {
        static::create(['user_id' => auth()->id(), 'action' => $action, 'subject' => mb_substr($subject, 0, 200), 'note' => $note ? mb_substr($note, 0, 200) : null]);
    }
}
