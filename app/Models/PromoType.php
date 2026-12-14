<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tipo de promoção que a equipa do AgendaJá oferece aos donos. A «mecânica» diz como funciona
 * (está no código); o nome, a explicação e o exemplo são da equipa (/admin/promocoes).
 */
class PromoType extends Model
{
    public const MECHANICS = [
        'birthday' => ['Aniversário', 'Parabéns ao cliente na semana dos anos, com a oferta.', 'cake'],
        'first_visit' => ['Primeira visita', 'Vale na primeira marcação de cada cliente.', 'sparkles'],
        'limited' => ['Tempo limitado', 'Com data de início e fim; a equipa avisa os clientes.', 'clock'],
    ];

    protected $fillable = ['mechanic', 'name', 'description', 'example', 'is_active', 'sort'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function promotions(): HasMany
    {
        return $this->hasMany(Promotion::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort')->orderBy('id');
    }

    public function icon(): string
    {
        return self::MECHANICS[$this->mechanic][2] ?? 'gift';
    }

    public function mechanicLabel(): string
    {
        return self::MECHANICS[$this->mechanic][0] ?? $this->mechanic;
    }
}
