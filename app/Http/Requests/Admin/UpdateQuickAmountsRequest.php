<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Daftar nominal tombol cepat di layar petugas (F-11).
 */
class UpdateQuickAmountsRequest extends FormRequest
{
    public const MAX_ITEMS = 6;

    public const MIN_AMOUNT = 100;

    public const MAX_AMOUNT = 1000000;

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
            'amounts' => ['required', 'array', 'min:1', 'max:'.self::MAX_ITEMS],
            'amounts.*' => ['required', 'integer', 'distinct', 'min:'.self::MIN_AMOUNT, 'max:'.self::MAX_AMOUNT],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'amounts' => 'tombol nominal',
            'amounts.*' => 'nominal',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amounts.required' => 'Isi paling sedikit satu nominal.',
            'amounts.min' => 'Isi paling sedikit satu nominal.',
            'amounts.max' => 'Paling banyak '.self::MAX_ITEMS.' tombol nominal.',
            'amounts.*.integer' => 'Nominal harus bilangan bulat rupiah, tanpa koma atau titik.',
            'amounts.*.distinct' => 'Nominal tidak boleh ada yang sama.',
            'amounts.*.min' => 'Nominal paling kecil Rp 100.',
            'amounts.*.max' => 'Nominal paling besar Rp 1.000.000.',
        ];
    }

    /**
     * Nominal tervalidasi, urut naik.
     *
     * @return list<int>
     */
    public function amounts(): array
    {
        $amounts = array_map('intval', $this->validated('amounts'));
        sort($amounts);

        return $amounts;
    }
}
