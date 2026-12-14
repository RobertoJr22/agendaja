<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Denúncia de uma publicação (Post::REPORT_REASONS). */
class PostReport extends Model
{
    protected $fillable = ['user_id', 'post_id', 'reason', 'note'];

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }
}
