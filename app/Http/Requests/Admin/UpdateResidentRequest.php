<?php

namespace App\Http\Requests\Admin;

/**
 * Ubah nama / nomor HP penghuni (tanggal dan saldo tidak berubah).
 */
class UpdateResidentRequest extends ResidentRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return $this->residentRules();
    }
}
