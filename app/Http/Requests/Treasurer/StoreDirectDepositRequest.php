<?php

namespace App\Http\Requests\Treasurer;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Setoran langsung ke bendahara (F-06). Aturan yang bergantung pada data (penghuni aktif,
 * tanggal mulai pakai, bulan tertutup) diperiksa di DirectDepositService.
 */
class StoreDirectDepositRequest extends FormRequest
{
    public const MAX_AMOUNT = 10000000;

    public const MAX_NOTE = 150;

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
            'house_id' => ['required', 'integer'],
            'amount' => ['required', 'integer', 'min:1', 'max:'.self::MAX_AMOUNT],
            'date' => ['required', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:'.self::MAX_NOTE],
            'client_uuid' => ['required', 'uuid'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'house_id.required' => 'Pilih rumahnya dulu.',
            'house_id.integer' => 'Pilih rumahnya dulu.',
            'amount.required' => 'Isi nominal setoran.',
            'amount.integer' => 'Nominal harus bilangan bulat rupiah, tanpa koma atau titik.',
            'amount.min' => 'Nominal harus lebih dari Rp 0.',
            'amount.max' => 'Nominal paling besar Rp 10.000.000.',
            'date.required' => 'Isi tanggal setoran.',
            'date.date_format' => 'Tanggal tidak dikenali.',
            'note.max' => 'Keterangan paling panjang '.self::MAX_NOTE.' huruf.',
            'client_uuid.required' => 'Muat ulang halaman lalu coba lagi.',
            'client_uuid.uuid' => 'Muat ulang halaman lalu coba lagi.',
        ];
    }
}
