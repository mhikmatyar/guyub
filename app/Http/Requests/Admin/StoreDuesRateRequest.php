<?php

namespace App\Http\Requests\Admin;

use App\Models\BookClosing;
use App\Models\DuesType;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Tarif harian jimpitan baru dengan tanggal mulai berlaku (F-11).
 */
class StoreDuesRateRequest extends FormRequest
{
    public const MIN_AMOUNT = 100;

    public const MAX_AMOUNT = 1000000;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'integer', 'min:'.self::MIN_AMOUNT, 'max:'.self::MAX_AMOUNT],
            'effective_from' => [
                'required',
                'date_format:Y-m-d',
                Rule::unique('dues_rates', 'effective_from')->where('dues_type_id', $this->duesType()->getKey()),
                // Bulan yang sudah tutup buku terkunci: tarifnya tidak boleh berubah.
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (BookClosing::query()->where('month', '>=', substr((string) $value, 0, 7))->exists()) {
                        $fail('Tanggal berlaku jatuh di bulan yang sudah tutup buku.');
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'amount' => 'tarif',
            'effective_from' => 'tanggal berlaku',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amount.integer' => 'Tarif harus bilangan bulat rupiah, tanpa koma atau titik.',
            'amount.min' => 'Tarif paling kecil Rp 100.',
            'amount.max' => 'Tarif paling besar Rp 1.000.000.',
            'effective_from.date_format' => 'Tanggal berlaku tidak benar.',
            'effective_from.unique' => 'Sudah ada tarif dengan tanggal berlaku itu.',
        ];
    }

    /**
     * Jenis iuran jimpitan perumahan ini; dibuat bila belum ada.
     */
    public function duesType(): DuesType
    {
        return DuesType::jimpitan();
    }
}
