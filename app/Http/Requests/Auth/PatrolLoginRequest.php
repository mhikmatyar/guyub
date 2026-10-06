<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\Auth\Concerns\ThrottlesLogins;
use App\Models\PatrolGroup;
use App\Support\PatrolAccess;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Login petugas ronda: pilih kelompok + PIN kelompok (6 digit).
 */
class PatrolLoginRequest extends FormRequest
{
    use ThrottlesLogins;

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
            'group_id' => ['required', 'integer'],
            'group_pin' => ['required', 'string', 'digits:6'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'group_id' => 'kelompok',
            'group_pin' => 'PIN',
        ];
    }

    /**
     * @throws ValidationException
     */
    public function authenticate(): PatrolGroup
    {
        $key = $this->throttleKey();

        $this->ensureIsNotRateLimited($key, 'group_pin');

        // Hanya kelompok periode aktif perumahan ini yang bisa login.
        $group = PatrolAccess::loginableGroups()->find($this->integer('group_id'));

        if ($group === null || ! Hash::check($this->string('group_pin')->toString(), $group->pin_hash)) {
            $this->failLogin($key, 'group_pin', trans('auth.patrol_failed'));
        }

        $this->clearLoginAttempts($key);

        return $group;
    }

    /**
     * Dibatasi per perumahan + kelompok + alamat IP.
     */
    private function throttleKey(): string
    {
        return implode('|', [
            'patrol-login',
            app(TenantContext::class)->require()->getKey(),
            $this->integer('group_id'),
            $this->ip(),
        ]);
    }
}
