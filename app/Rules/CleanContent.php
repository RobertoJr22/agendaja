<?php

namespace App\Rules;

use App\Support\ContentFilter;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Recusa texto com conteúdo para adultos ou palavrões (ContentFilter). */
class CleanContent implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && ! ContentFilter::isClean($value)) {
            $fail(ContentFilter::MESSAGE);
        }
    }
}
