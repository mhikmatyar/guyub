<?php

namespace App\Http\Requests\Admin;

use App\Models\PatrolGroup;
use App\Models\PatrolMember;
use App\Support\PhoneNumber;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Tambah / ubah anggota kelompok ronda (F-03). Saat mengubah, anggota boleh
 * dipindah ke kelompok lain dalam periode jadwal yang sama.
 */
class SavePatrolMemberRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'regex:/^0[0-9]{7,14}$/'],
            'patrol_group_id' => ['nullable', 'integer'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $name = $this->input('name');
        $phone = $this->input('phone');

        $this->merge([
            'name' => is_string($name) ? trim($name) : $name,
            // Isian tanpa angka sama sekali dibiarkan apa adanya supaya ditolak, bukan diam-diam dikosongkan.
            'phone' => is_string($phone) && trim($phone) !== '' ? (PhoneNumber::normalize($phone) ?: $phone) : null,
        ]);
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $group = $this->targetGroup();

            if ($group === null) {
                $validator->errors()->add('patrol_group_id', 'Kelompok tujuan tidak ada di periode jadwal ini.');

                return;
            }

            $member = $this->route('member');

            $duplicate = PatrolMember::query()
                ->where('patrol_group_id', $group->getKey())
                ->where('name', $this->string('name')->toString())
                ->when($member instanceof PatrolMember, fn ($query) => $query->whereKeyNot($member->getKey()))
                ->exists();

            if ($duplicate) {
                $validator->errors()->add('name', "Nama itu sudah ada di {$group->display_name}.");
            }
        });
    }

    /**
     * Kelompok tempat anggota akan berada setelah disimpan; null bila tujuan pindahnya tidak sah.
     */
    public function targetGroup(): ?PatrolGroup
    {
        $member = $this->route('member');

        if (! $member instanceof PatrolMember) {
            return $this->route('group');
        }

        $current = $member->group;

        if (! $this->filled('patrol_group_id') || $this->integer('patrol_group_id') === $current->getKey()) {
            return $current;
        }

        return PatrolGroup::query()
            ->where('patrol_period_id', $current->patrol_period_id)
            ->find($this->integer('patrol_group_id'));
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nama anggota',
            'phone' => 'nomor HP',
            'patrol_group_id' => 'kelompok',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.regex' => 'Nomor HP tidak benar. Contoh: 081234567890.',
        ];
    }
}
