<?php

namespace App\Http\Requests\Admin;

/**
 * Ganti penghuni atau kosongkan rumah: tanggal keluar penghuni lama,
 * lalu data penghuni baru bila `next` = "new".
 */
class ReplaceOccupancyRequest extends ResidentRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'ends_on' => ['required', 'date_format:Y-m-d'],
            'next' => ['required', 'in:new,vacant'],
            ...$this->residentRules('required_if:next,new'),
            'starts_on' => ['required_if:next,new', 'nullable', 'date_format:Y-m-d'],
        ];
    }

    public function wantsNewResident(): bool
    {
        return $this->input('next') === 'new';
    }
}
