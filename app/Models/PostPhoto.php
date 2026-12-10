<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** Uma foto de uma publicação do feed. */
class PostPhoto extends Model
{
    protected $fillable = ['path', 'position'];

    protected static function booted(): void
    {
        static::deleted(fn (PostPhoto $photo) => Storage::disk('public')->delete($photo->path));
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function url(): string
    {
        return Storage::disk('public')->url($this->path);
    }
}
