<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The password rule for customers on the website: register, change password and reset password.
 * The forms use the same HTML_PATTERN and MESSAGE, so the browser and the server always agree.
 */
class StrongPassword implements ValidationRule
{
    /** 6 to 50 characters with a capital letter, a number and a special character (a space does not count) */
    public const HTML_PATTERN = '(?=.*[A-Z])(?=.*[0-9])(?=.*[^A-Za-z0-9\s]).{6,50}';

    public const MESSAGE = 'Password must be 6 to 50 characters, with at least one capital letter, one number and one special character (e.g. ! @ # $ %).';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!is_string($value) || !preg_match('~^' . self::HTML_PATTERN . '$~Du', $value)) {
            $fail(self::MESSAGE);
        }
    }
}
