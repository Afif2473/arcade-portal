<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class MaxJsonSize implements ValidationRule
{
    public function __construct(private int $maxBytes)
    {
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // Same encoding as the SDK's JSON.stringify check, so both sides agree on the size
        $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($json === false || strlen($json) > $this->maxBytes) {
            $fail("The :attribute must not be larger than {$this->maxBytes} bytes.");
        }
    }
}
