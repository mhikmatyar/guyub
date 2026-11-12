<?php

namespace App\Http\Requests\Admin;

use App\Models\House;
use App\Support\HouseCode;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Tambah / ubah rumah (F-02). Kode rumah = BLOK-NOMOR atau nomor saja (format perumahan, T-68), unik per perumahan.
 */
class SaveHouseRequest extends FormRequest
{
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
            'block' => ['required', 'string', 'max:10', 'regex:/^[A-Z0-9]+$/'],
            'number' => ['required', 'string', 'max:10', 'regex:/^[A-Z0-9]+$/'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * Blok dijadikan huruf besar; nomor angka diseragamkan sesuai format kode perumahan
     * ("7" → "07" untuk blok-nomor, "007" → "7" untuk nomor saja).
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'block' => HouseCode::block($this->input('block')),
            'number' => HouseCode::number($this->input('number'), HouseCode::currentFormat()),
        ]);
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $code = $this->code();
            $current = $this->route('house');

            $exists = House::query()
                ->where('code', $code)
                ->when($current instanceof House, fn ($query) => $query->whereKeyNot($current->getKey()))
                ->exists();

            if ($exists) {
                $validator->errors()->add('number', HouseCode::currentFormat() === HouseCode::FORMAT_NUMBER
                    ? "Nomor rumah {$code} sudah dipakai. Di perumahan ini nomor rumah tidak boleh kembar, walau bloknya beda."
                    : "Rumah {$code} sudah ada.");
            }
        });
    }

    public function code(): string
    {
        return HouseCode::code($this->input('block'), $this->input('number'), HouseCode::currentFormat());
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'block' => 'blok',
            'number' => 'nomor rumah',
            'notes' => 'catatan',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'block.regex' => 'Blok hanya boleh huruf dan angka, tanpa spasi.',
            'number.regex' => 'Nomor rumah hanya boleh huruf dan angka, tanpa spasi.',
        ];
    }
}
