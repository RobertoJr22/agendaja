<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Uma pessoa na fila virtual de hoje (ver HandleQueue). */
class QueueEntry extends Model
{
    public const WAITING = 'waiting';

    public const CALLED = 'called';

    public const SERVED = 'served';

    public const LEFT = 'left';

    public const NO_SHOW = 'no_show';

    protected $fillable = ['user_id', 'service_id', 'name', 'token', 'number', 'status'];

    protected function casts(): array
    {
        return [
            'called_at' => 'datetime',
            'done_at' => 'datetime',
            'soon_notified_at' => 'datetime',
            'number' => 'integer',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** As de hoje que ainda contam: à espera ou chamadas. */
    public function scopeActive(Builder $query): void
    {
        $query->whereIn('status', [self::WAITING, self::CALLED])->where('created_at', '>=', today());
    }

    public function isWaiting(): bool
    {
        return $this->status === self::WAITING;
    }

    public function isCalled(): bool
    {
        return $this->status === self::CALLED;
    }

    public function isActive(): bool
    {
        return in_array($this->status, [self::WAITING, self::CALLED], true) && $this->created_at->isToday();
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::WAITING => 'À espera',
            self::CALLED => 'Chamado',
            self::SERVED => 'Atendido',
            self::LEFT => 'Saiu da fila',
            default => 'Não apareceu',
        };
    }
}
