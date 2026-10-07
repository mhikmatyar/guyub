<?php

namespace App\Http\Requests\Treasurer;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Konfirmasi setoran sesi ronda oleh bendahara (F-05). Wajibnya keterangan saat ada
 * selisih diputuskan di PatrolSessionService::confirm, yang tahu total catatan petugas.
 */
class ConfirmSessionRequest extends FormRequest
{
    public const MAX_AMOUNT = 100000000;

    public const MAX_NOTE = 500;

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
            'received_amount' => ['required', 'integer', 'min:0', 'max:'.self::MAX_AMOUNT],
            'difference_note' => ['nullable', 'string', 'max:'.self::MAX_NOTE],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'received_amount.required' => 'Isi jumlah uang yang diterima.',
            'received_amount.integer' => 'Jumlah uang harus bilangan bulat rupiah, tanpa koma atau titik.',
            'received_amount.min' => 'Jumlah uang tidak boleh kurang dari 0.',
            'received_amount.max' => 'Jumlah uang paling besar Rp 100.000.000.',
            'difference_note.max' => 'Keterangan paling panjang '.self::MAX_NOTE.' huruf.',
        ];
    }
}
