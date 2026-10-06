<?php

namespace App\Http\Requests\Admin;

/**
 * Isi penghuni di rumah yang sedang kosong.
 */
class StartOccupancyRequest extends ResidentRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            ...$this->residentRules(),
            'starts_on' => ['required', 'date_format:Y-m-d'],
        ];
    }
}
