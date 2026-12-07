<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** Foto da galeria do negócio (trabalhos feitos, espaço). */
class BusinessPhoto extends Model
{
    protected $fillable = ['path', 'position'];

    protected static function booted(): void
    {
        // Ao apagar a foto, apaga também o ficheiro.
        static::deleted(fn (BusinessPhoto $photo) => Storage::disk('public')->delete($photo->path));
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function url(): string
    {
        return Storage::disk('public')->url($this->path);
    }
}
