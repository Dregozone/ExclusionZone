<?php

namespace App\Concerns;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

trait ThrottlesPasswordChecks
{
    /**
     * How many times a minute one account can have its current password checked, across every settings form.
     */
    public const PASSWORD_CHECKS_PER_MINUTE = 5;

    /**
     * Count this check before the password is looked at, so parallel requests can't slip past the limit.
     *
     * @throws ValidationException
     */
    protected function ensurePasswordNotCheckedTooOften(string $field): void
    {
        $key = $this->passwordCheckKey();

        if (RateLimiter::hit($key) > self::PASSWORD_CHECKS_PER_MINUTE) {
            throw ValidationException::withMessages([
                $field => __('Too many password attempts. Try again in :seconds seconds.', [
                    'seconds' => RateLimiter::availableIn($key),
                ]),
            ]);
        }
    }

    protected function clearPasswordChecks(): void
    {
        RateLimiter::clear($this->passwordCheckKey());
    }

    private function passwordCheckKey(): string
    {
        return 'password-checks:'.auth()->id();
    }
}
