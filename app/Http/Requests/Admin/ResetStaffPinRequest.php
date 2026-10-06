<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Reset PIN akun pengurus oleh admin (F-01).
 */
class ResetStaffPinRequest extends FormRequest
{
    public const PIN_RULES = ['required', 'string', 'digits:6'];

    public const PIN_MESSAGE = 'PIN harus 6 angka.';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['pin' => self::PIN_RULES];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['pin' => 'PIN'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'pin.digits' => self::PIN_MESSAGE,
            'pin.string' => self::PIN_MESSAGE,
        ];
    }
}
