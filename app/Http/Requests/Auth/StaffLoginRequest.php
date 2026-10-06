<?php

namespace App\Http\Requests\Auth;

use App\Support\PhoneNumber;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Login pengurus (admin/bendahara): nomor HP + PIN 6 digit.
 */
class StaffLoginRequest extends FormRequest
{
    public const MAX_ATTEMPTS = 5;

    public const DECAY_SECONDS = 300;

    /** Masa berlaku cookie "ingat saya": 30 hari. */
    public const REMEMBER_MINUTES = 60 * 24 * 30;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'phone' => ['required', 'string', 'max:20'],
            'pin' => ['required', 'string', 'digits:6'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('phone'))) {
            $this->merge(['phone' => PhoneNumber::normalize($this->input('phone'))]);
        }
    }

    /**
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        $guard = Auth::guard('web');
        $guard->setRememberDuration(self::REMEMBER_MINUTES);

        // Pencarian pengguna otomatis dibatasi ke perumahan aktif (TenantScope).
        $authenticated = $guard->attempt([
            'phone' => $this->string('phone')->toString(),
            'password' => $this->string('pin')->toString(),
            'is_active' => true,
        ], remember: true);

        if (! $authenticated) {
            RateLimiter::hit($this->throttleKey(), self::DECAY_SECONDS);

            throw ValidationException::withMessages(['phone' => trans('auth.failed')]);
        }

        RateLimiter::clear($this->throttleKey());
    }

    /**
     * @throws ValidationException
     */
    private function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), self::MAX_ATTEMPTS)) {
            return;
        }

        $minutes = (int) ceil(RateLimiter::availableIn($this->throttleKey()) / 60);

        throw ValidationException::withMessages([
            'phone' => trans('auth.throttle', ['minutes' => max(1, $minutes)]),
        ]);
    }

    /**
     * Dibatasi per perumahan + nomor HP + alamat IP.
     */
    private function throttleKey(): string
    {
        return implode('|', [
            'staff-login',
            app(TenantContext::class)->require()->getKey(),
            $this->string('phone')->toString(),
            $this->ip(),
        ]);
    }
}
