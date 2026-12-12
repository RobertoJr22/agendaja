<?php

namespace App\Models;

use App\Support\ImageUpload;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** Uma foto de uma publicação do feed. */
class PostPhoto extends Model
{
    protected $fillable = ['path', 'position'];

    protected static function booted(): void
    {
        static::deleted(fn (PostPhoto $photo) => ImageUpload::delete($photo->path));
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function url(): string
    {
        return Storage::disk('public')->url($this->path);
    }

    /** Cópia pequena, para o feed e as grelhas (a grande só ao abrir). */
    public function smallUrl(): string
    {
        return ImageUpload::smallUrl($this->path);
    }
}
