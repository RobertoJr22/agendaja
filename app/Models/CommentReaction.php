<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Uma reação a um comentário da Vitrine (uma por pessoa; Post::REACTIONS). */
class CommentReaction extends Model
{
    protected $fillable = ['user_id', 'emoji'];

    public function comment(): BelongsTo
    {
        return $this->belongsTo(PostComment::class, 'post_comment_id');
    }
}
