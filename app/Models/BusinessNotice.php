<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Aviso da equipa do AgendaJá a um negócio. O dono lê e confirma; não responde. */
class BusinessNotice extends Model
{
    public const LEVELS = [
        'info' => 'Informação',
        'warning' => 'Advertência',
        'final' => 'Último aviso antes de suspensão',
    ];

    protected $fillable = ['business_id', 'sent_by', 'problem_report_id', 'level', 'body'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function scopeUnread(Builder $query): Builder
    {
        return $query->whereNull('read_at');
    }

    public function levelLabel(): string
    {
        return self::LEVELS[$this->level] ?? $this->level;
    }

    /** Cor do selo/faixa: azul, âmbar ou vermelho. */
    public function color(): string
    {
        return match ($this->level) {
            'final' => 'red',
            'warning' => 'amber',
            default => 'blue',
        };
    }
}
