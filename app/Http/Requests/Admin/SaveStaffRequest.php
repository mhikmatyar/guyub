<?php

namespace App\Http\Requests\Admin;

use App\Enums\Role;
use App\Models\User;
use App\Support\PhoneNumber;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Tambah / ubah akun pengurus (F-01). Satu orang boleh merangkap admin dan bendahara.
 * PIN hanya diisi saat menambah; penggantiannya lewat ResetStaffPinRequest.
 */
class SaveStaffRequest extends FormRequest
{
    /** Role yang boleh diberikan admin perumahan (super admin tidak termasuk). */
    public const ASSIGNABLE_ROLES = [Role::Admin, Role::Treasurer];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $user = $this->route('user');

        return [
            'name' => ['required', 'string', 'max:100'],
            'phone' => [
                'required',
                'string',
                'regex:/^0[0-9]{7,14}$/',
                Rule::unique('users', 'phone')
                    ->where('tenant_id', app(TenantContext::class)->require()->getKey())
                    ->ignore($user instanceof User ? $user->getKey() : null),
            ],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', 'distinct', Rule::in(self::assignableRoleValues())],
            ...($user instanceof User ? [] : ['pin' => ResetStaffPinRequest::PIN_RULES]),
        ];
    }

    protected function prepareForValidation(): void
    {
        $name = $this->input('name');
        $phone = $this->input('phone');

        $this->merge([
            'name' => is_string($name) ? trim($name) : $name,
            // Isian tanpa angka sama sekali dibiarkan apa adanya supaya ditolak.
            'phone' => is_string($phone) && trim($phone) !== '' ? (PhoneNumber::normalize($phone) ?: $phone) : $phone,
        ]);
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $user = $this->route('user');

            // Admin tidak bisa mencabut role admin miliknya sendiri, supaya perumahan tidak kehilangan admin.
            if ($user instanceof User
                && $user->is($this->user())
                && is_array($this->input('roles'))
                && ! in_array(Role::Admin->value, $this->input('roles'), true)) {
                $validator->errors()->add('roles', 'Anda tidak bisa mencabut role admin dari akun Anda sendiri.');
            }
        });
    }

    /**
     * Role yang dipilih, dalam urutan baku.
     *
     * @return list<string>
     */
    public function roleValues(): array
    {
        return array_values(array_intersect(self::assignableRoleValues(), (array) $this->input('roles')));
    }

    /**
     * @return list<string>
     */
    public static function assignableRoleValues(): array
    {
        return array_map(fn (Role $role) => $role->value, self::ASSIGNABLE_ROLES);
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nama',
            'phone' => 'nomor HP',
            'roles' => 'role',
            'pin' => 'PIN',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.regex' => 'Nomor HP tidak benar. Contoh: 081234567890.',
            'phone.unique' => 'Nomor HP itu sudah dipakai akun lain di perumahan ini.',
            'roles.required' => 'Pilih paling sedikit satu role.',
            'roles.min' => 'Pilih paling sedikit satu role.',
            'roles.array' => 'Pilih paling sedikit satu role.',
            'roles.*.in' => 'Role tidak dikenal.',
            'pin.digits' => ResetStaffPinRequest::PIN_MESSAGE,
            'pin.string' => ResetStaffPinRequest::PIN_MESSAGE,
        ];
    }
}
