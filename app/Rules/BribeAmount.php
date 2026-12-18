<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class BribeAmount implements ValidationRule
{
    public const CATEGORIES = ['Bribery', 'Extortion'];

    public const MAX = '9999999999.99';

    public function __construct(private readonly mixed $category) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! in_array($this->category, self::CATEGORIES, true)) {
            $fail(__('report_making.validation.bribe_amount_category'));

            return;
        }

        // Decimal strings or integers only: never round binary floating inputs.
        // Ten whole digits and at most two fractional digits fit DECIMAL(12,2).
        if ((! is_string($value) && ! is_int($value))
            || preg_match('/\A(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?\z/', (string) $value) !== 1) {
            $fail(__('report_making.validation.bribe_amount'));
        }
    }
}
