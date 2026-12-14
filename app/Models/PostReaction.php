<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Uma reação a uma publicação da Vitrine (uma por pessoa; Post::REACTIONS). */
class PostReaction extends Model
{
    protected $fillable = ['user_id', 'emoji'];

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
