<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Nama dan logo perumahan (F-11).
 */
class UpdateTenantProfileRequest extends FormRequest
{
    /** Ukuran logo paling besar, dalam KB. */
    public const MAX_LOGO_KB = 1024;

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
            'name' => ['required', 'string', 'max:100'],
            // SVG sengaja tidak diterima: bisa membawa skrip.
            'logo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.self::MAX_LOGO_KB],
            'remove_logo' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nama perumahan',
            'logo' => 'logo',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'logo.image' => 'Logo harus berupa gambar JPG, PNG, atau WebP.',
            'logo.mimes' => 'Logo harus berupa gambar JPG, PNG, atau WebP.',
            'logo.max' => 'Ukuran logo paling besar 1 MB.',
            'logo.uploaded' => 'Logo gagal diunggah. Ukuran paling besar 1 MB.',
        ];
    }
}
