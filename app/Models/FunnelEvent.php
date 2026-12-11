<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/** Um passo do funil da marcação (ver App\Support\Funnel). Sem dados pessoais. */
class FunnelEvent extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    /** Guarda-se meio ano: chega para comparar meses. */
    public const KEEP_DAYS = 180;

    /** Os passos, por ordem. */
    public const STEPS = ['opened', 'step2', 'step3', 'confirm', 'booked'];

    /** Passos à parte: o código por SMS/WhatsApp de quem marca sem conta. */
    public const CODE_STEPS = ['code_sent', 'code_ok'];

    public const MODELS = ['service' => 'Serviços', 'table' => 'Mesas', 'stay' => 'Quartos e alugueres'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['day' => 'date'];
    }

    public function prunable(): Builder
    {
        return static::query()->where('day', '<', now()->subDays(self::KEEP_DAYS)->toDateString());
    }

    /** O nome do passo, com as palavras do modelo do negócio. */
    public static function label(string $step, ?string $model = null): string
    {
        return match ($step) {
            'opened' => 'Abriu a página de marcação',
            'step2' => match ($model) {
                'table' => 'Escolheu as pessoas',
                'stay' => 'Escolheu as datas',
                'service' => 'Escolheu o serviço',
                default => 'Passou o 1.º passo',
            },
            'step3' => match ($model) {
                'stay' => 'Escolheu o quarto / viatura',
                'table', 'service' => 'Escolheu dia e hora',
                default => 'Chegou aos dados',
            },
            'confirm' => 'Carregou em «Confirmar»',
            'booked' => 'Marcação feita',
            'code_sent' => 'Pediu o código por SMS',
            'code_ok' => 'Escreveu o código certo',
            default => $step,
        };
    }
}
