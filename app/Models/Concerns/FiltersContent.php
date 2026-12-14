<?php

namespace App\Models\Concerns;

use App\Support\ContentFilter;
use Illuminate\Validation\ValidationException;

/**
 * Rede de segurança: nenhum texto impróprio chega à base de dados, venha de que formulário vier.
 * O modelo diz que campos verificar em $filtered.
 */
trait FiltersContent
{
    public static function bootFiltersContent(): void
    {
        static::saving(function ($model) {
            foreach ($model->filtered ?? [] as $attribute) {
                if ($model->isDirty($attribute) && ! ContentFilter::isClean((string) $model->getAttribute($attribute))) {
                    throw ValidationException::withMessages([$attribute => ContentFilter::MESSAGE]);
                }
            }
        });
    }
}
