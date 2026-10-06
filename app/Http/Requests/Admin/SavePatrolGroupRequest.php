<?php

namespace App\Http\Requests\Admin;

use App\Models\PatrolGroup;
use App\Models\PatrolPeriod;
use App\Support\Weekday;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Tambah / ubah kelompok ronda (F-03). Dalam satu periode, nomor dan hari tugas
 * masing-masing hanya boleh dipakai satu kelompok. PIN hanya diisi saat menambah;
 * penggantiannya lewat UpdatePatrolGroupPinRequest.
 */
class SavePatrolGroupRequest extends FormRequest
{
    public const MAX_NUMBER = 7;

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
            'number' => ['required', 'integer', 'between:1,'.self::MAX_NUMBER],
            'weekday' => ['required', 'integer', 'between:0,6'],
            'display_name' => ['nullable', 'string', 'max:50'],
            ...($this->isCreating() ? ['pin' => UpdatePatrolGroupPinRequest::PIN_RULES] : []),
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $current = $this->route('group');
            $siblings = PatrolGroup::query()
                ->where('patrol_period_id', $this->periodId())
                ->when($current instanceof PatrolGroup, fn ($query) => $query->whereKeyNot($current->getKey()))
                ->get();

            if ($siblings->contains('number', $this->integer('number'))) {
                $validator->errors()->add('number', 'Nomor kelompok '.$this->integer('number').' sudah dipakai di periode ini.');
            }

            $sameDay = $siblings->firstWhere('weekday', $this->integer('weekday'));

            if ($sameDay !== null) {
                $validator->errors()->add(
                    'weekday',
                    'Hari '.Weekday::label($this->integer('weekday'))." sudah menjadi hari tugas {$sameDay->display_name}.",
                );
            }
        });
    }

    /**
     * Nama tampil; bila dikosongkan memakai "Kelompok N".
     */
    public function displayName(): string
    {
        $name = trim((string) $this->input('display_name'));

        return $name === '' ? 'Kelompok '.$this->integer('number') : $name;
    }

    private function isCreating(): bool
    {
        return ! $this->route('group') instanceof PatrolGroup;
    }

    private function periodId(): int
    {
        $group = $this->route('group');
        $period = $this->route('period');

        return $group instanceof PatrolGroup
            ? $group->patrol_period_id
            : ($period instanceof PatrolPeriod ? $period->getKey() : 0);
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'number' => 'nomor kelompok',
            'weekday' => 'hari tugas',
            'display_name' => 'nama tampil',
            'pin' => 'PIN',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'number.between' => 'Nomor kelompok harus antara 1 dan '.self::MAX_NUMBER.'.',
            'weekday.between' => 'Pilih hari tugas.',
            'weekday.integer' => 'Pilih hari tugas.',
            'pin.digits' => UpdatePatrolGroupPinRequest::PIN_MESSAGE,
            'pin.string' => UpdatePatrolGroupPinRequest::PIN_MESSAGE,
        ];
    }
}
