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
    /** Como funciona cada modelo: [nome, explicação, ícone]. «custom» é a promoção criada fora dos modelos. */
    public const MECHANICS = [
        'birthday' => ['Aniversário', 'Vale nos dias a seguir aos anos do cliente.', 'cake'],
        'first_visit' => ['Primeira visita', 'Vale na primeira marcação de cada cliente.', 'sparkles'],
        'limited' => ['Tempo limitado', 'Vale entre duas datas.', 'clock'],
        'weekdays' => ['Dias da semana', 'Vale em certos dias (e horas) da semana.', 'calendar-days'],
        'custom' => ['À medida', 'Criada pelo dono, com as regras que escolher.', 'pencil-square'],
    ];

    /** Os que a equipa pode usar nos modelos. */
    public const TEMPLATE_MECHANICS = ['birthday', 'first_visit', 'limited', 'weekdays'];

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
