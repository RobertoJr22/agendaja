<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Denúncia de um comentário (PostComment::REPORT_REASONS). */
class CommentReport extends Model
{
    protected $fillable = ['user_id', 'reason', 'note'];

    public function comment(): BelongsTo
    {
        return $this->belongsTo(PostComment::class, 'post_comment_id');
    }
}
