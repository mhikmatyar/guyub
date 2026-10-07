<?php

namespace App\Http\Requests\Treasurer;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Pengeluaran kas (F-16). Aturan yang bergantung pada data (kategori aktif, tanggal mulai
 * pakai, bulan tertutup) diperiksa di ExpenseService.
 */
class StoreExpenseRequest extends FormRequest
{
    public const MAX_AMOUNT = 1000000000;

    public const MAX_DESCRIPTION = 150;

    /** Ukuran foto nota paling besar, dalam KB (batas unggah PHP bawaan 2 MB). */
    public const MAX_RECEIPT_KB = 2048;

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
            'expense_category_id' => ['required', 'integer'],
            'amount' => ['required', 'integer', 'min:1', 'max:'.self::MAX_AMOUNT],
            'date' => ['required', 'date_format:Y-m-d'],
            'description' => ['required', 'string', 'max:'.self::MAX_DESCRIPTION],
            // Isi file diperiksa (bukan hanya ekstensinya); hanya foto JPG atau PNG.
            'receipt' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png', 'max:'.self::MAX_RECEIPT_KB],
            'client_uuid' => ['required', 'uuid'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'expense_category_id.required' => 'Pilih kategorinya dulu.',
            'expense_category_id.integer' => 'Pilih kategorinya dulu.',
            'amount.required' => 'Isi nominal pengeluaran.',
            'amount.integer' => 'Nominal harus bilangan bulat rupiah, tanpa koma atau titik.',
            'amount.min' => 'Nominal harus lebih dari Rp 0.',
            'amount.max' => 'Nominal paling besar Rp 1.000.000.000.',
            'date.required' => 'Isi tanggal pengeluaran.',
            'date.date_format' => 'Tanggal tidak dikenali.',
            'description.required' => 'Isi keterangan pengeluarannya.',
            'description.max' => 'Keterangan paling panjang '.self::MAX_DESCRIPTION.' huruf.',
            'receipt.file' => 'Foto nota gagal diunggah. Coba lagi.',
            'receipt.image' => 'Foto nota harus berupa gambar JPG atau PNG.',
            'receipt.mimes' => 'Foto nota harus berupa gambar JPG atau PNG.',
            'receipt.max' => 'Ukuran foto nota paling besar 2 MB.',
            'receipt.uploaded' => 'Foto nota gagal diunggah. Ukuran paling besar 2 MB.',
            'client_uuid.required' => 'Muat ulang halaman lalu coba lagi.',
            'client_uuid.uuid' => 'Muat ulang halaman lalu coba lagi.',
        ];
    }
}
