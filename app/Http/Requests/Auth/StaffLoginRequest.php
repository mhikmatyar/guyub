<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\Auth\Concerns\ThrottlesLogins;
use App\Support\PhoneNumber;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Login pengurus (admin/bendahara): nomor HP + PIN 6 digit.
 */
class StaffLoginRequest extends FormRequest
{
    use ThrottlesLogins;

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
        $key = $this->throttleKey();

        $this->ensureIsNotRateLimited($key, 'phone');

        $guard = Auth::guard('web');
        $guard->setRememberDuration(self::REMEMBER_MINUTES);

        // Pencarian pengguna otomatis dibatasi ke perumahan aktif (TenantScope).
        $authenticated = $guard->attempt([
            'phone' => $this->string('phone')->toString(),
            'password' => $this->string('pin')->toString(),
            'is_active' => true,
        ], remember: true);

        if (! $authenticated) {
            $this->failLogin($key, 'phone', trans('auth.failed'));
        }

        $this->clearLoginAttempts($key);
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
