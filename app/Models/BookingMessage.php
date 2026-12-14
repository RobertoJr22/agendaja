<?php

namespace App\Models;

use App\Enums\Party;
use App\Models\Concerns\FiltersContent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

class BookingMessage extends Model
{
    use FiltersContent;

    /** Campos verificados pelo filtro de conteúdo (+18 e palavrões). */
    protected array $filtered = ['body'];

    protected $fillable = ['sender', 'body', 'late_minutes', 'read_at', 'audio_path', 'audio_seconds'];

    protected function casts(): array
    {
        return [
            'sender' => Party::class,
            'read_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::deleted(fn (BookingMessage $m) => $m->audio_path && Storage::disk('local')->delete($m->audio_path));
    }

    /** Link para ouvir a nota de voz (assinado, válido por 1 dia). */
    public function audioUrl(): ?string
    {
        return $this->audio_path ? URL::temporarySignedRoute('voice.play', now()->addDay(), ['message' => $this->id]) : null;
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
