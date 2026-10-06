<?php

namespace App\Http\Requests\Auth\Concerns;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Pembatas percobaan login: 5 kali gagal per 5 menit per kunci (perumahan + akun + IP).
 */
trait ThrottlesLogins
{
    public const MAX_ATTEMPTS = 5;

    public const DECAY_SECONDS = 300;

    /**
     * @throws ValidationException
     */
    protected function ensureIsNotRateLimited(string $key, string $field): void
    {
        if (! RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            return;
        }

        $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);

        throw ValidationException::withMessages([
            $field => trans('auth.throttle', ['minutes' => max(1, $minutes)]),
        ]);
    }

    /**
     * @throws ValidationException
     */
    protected function failLogin(string $key, string $field, string $message): never
    {
        RateLimiter::hit($key, self::DECAY_SECONDS);

        throw ValidationException::withMessages([$field => $message]);
    }

    protected function clearLoginAttempts(string $key): void
    {
        RateLimiter::clear($key);
    }
}
