<?php

namespace App\Rules;

use App\Services\Orders\CheckoutService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** A US phone number (we only deliver and text inside the US). Same check as checkout. */
class UsPhone implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! CheckoutService::isUsPhone((string) $value)) {
            $fail('Enter a US phone number, like (555) 123-4567.');
        }
    }

    /** What we store: "+15125550100", or null when the box is empty. */
    public static function clean(?string $phone): ?string
    {
        return filled($phone) ? CheckoutService::cleanPhone((string) $phone) : null;
    }

    /** "+15125550100" → "(512) 555-0100" for showing in a box; anything else unchanged. */
    public static function display(?string $phone): string
    {
        $d = preg_replace('/\D/', '', (string) $phone);
        if (strlen($d) === 11 && $d[0] === '1') {
            $d = substr($d, 1);
        }

        return strlen($d) === 10 ? sprintf('(%s) %s-%s', substr($d, 0, 3), substr($d, 3, 3), substr($d, 6)) : (string) $phone;
    }
}
