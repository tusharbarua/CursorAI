<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Restricts accounting-enabled documents to BDT until multi-currency GL is implemented.
 */
class BdtCurrencyOnly implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if (strtoupper((string) $value) !== 'BDT') {
            $fail('Multi-currency accounting is not yet enabled. Only BDT documents can be created.');
        }
    }
}
