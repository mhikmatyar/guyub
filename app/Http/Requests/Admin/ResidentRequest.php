<?php

namespace App\Http\Requests\Admin;

use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Dasar untuk form penghuni: nama dan nomor HP (opsional) dengan aturan yang sama.
 */
abstract class ResidentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    protected function residentRules(string $presence = 'required'): array
    {
        return [
            'resident_name' => [$presence, 'nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'regex:/^0[0-9]{7,14}$/'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $phone = $this->input('phone');

        $this->merge([
            'resident_name' => is_string($this->input('resident_name')) ? trim($this->input('resident_name')) : $this->input('resident_name'),
            'phone' => is_string($phone) && trim($phone) !== '' ? PhoneNumber::normalize($phone) : null,
        ]);
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'resident_name' => 'nama penghuni',
            'phone' => 'nomor HP',
            'starts_on' => 'tanggal mulai menghuni',
            'ends_on' => 'tanggal keluar',
            'next' => 'pilihan setelah penghuni keluar',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.regex' => 'Nomor HP tidak benar. Contoh: 081234567890.',
            'starts_on.date_format' => 'Tanggal mulai menghuni tidak benar.',
            'ends_on.date_format' => 'Tanggal keluar tidak benar.',
        ];
    }
}
