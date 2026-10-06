<?php

namespace App\Http\Requests\Admin;

use App\Models\House;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Tambah / ubah rumah (F-02). Kode rumah = BLOK-NOMOR, unik per perumahan.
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
     * Blok dijadikan huruf besar; nomor yang murni angka dijadikan dua digit ("7" → "07")
     * supaya A-7 dan A-07 tidak menjadi dua rumah berbeda.
     */
    protected function prepareForValidation(): void
    {
        $block = mb_strtoupper(trim((string) $this->input('block')));
        $number = mb_strtoupper(trim((string) $this->input('number')));

        if ($number !== '' && ctype_digit($number)) {
            $number = str_pad(ltrim($number, '0'), 2, '0', STR_PAD_LEFT);
        }

        $this->merge(['block' => $block, 'number' => $number]);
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
                $validator->errors()->add('number', "Rumah {$code} sudah ada.");
            }
        });
    }

    public function code(): string
    {
        return $this->input('block').'-'.$this->input('number');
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
