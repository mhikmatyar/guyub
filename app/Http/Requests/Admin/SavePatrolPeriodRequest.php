<?php

namespace App\Http\Requests\Admin;

use App\Models\PatrolPeriod;
use App\Models\PatrolSession;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Buat / ubah periode jadwal ronda (F-03). Periode tidak boleh beririsan satu sama lain,
 * supaya tiap malam hanya punya satu susunan kelompok.
 */
class SavePatrolPeriodRequest extends FormRequest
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
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            // Rotasi: susunan kelompok periode lain dijadikan titik awal periode baru.
            'copy_from' => ['nullable', 'integer'],
            'copy_members' => ['nullable', 'boolean'],
        ];
    }

    /**
     * Periode yang susunannya disalin (hanya saat membuat periode baru), atau null.
     */
    public function copySource(): ?PatrolPeriod
    {
        return $this->filled('copy_from') ? PatrolPeriod::query()->find($this->integer('copy_from')) : null;
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $startsOn = $this->string('starts_on')->toString();
            $endsOn = $this->string('ends_on')->toString();
            $current = $this->route('period');

            if ($this->filled('copy_from') && $this->copySource() === null) {
                $validator->errors()->add('copy_from', 'Periode yang mau disalin tidak ditemukan.');
            }

            $overlapping = PatrolPeriod::query()
                ->whereDate('starts_on', '<=', $endsOn)
                ->whereDate('ends_on', '>=', $startsOn)
                ->when($current instanceof PatrolPeriod, fn ($query) => $query->whereKeyNot($current->getKey()))
                ->orderBy('starts_on')
                ->first();

            if ($overlapping !== null) {
                $validator->errors()->add('starts_on', sprintf(
                    'Tanggal beririsan dengan periode %s – %s.',
                    $overlapping->starts_on->format('d/m/Y'),
                    $overlapping->ends_on->format('d/m/Y'),
                ));

                return;
            }

            if ($current instanceof PatrolPeriod) {
                $this->ensureSessionsStayInside($validator, $current, $startsOn, $endsOn);
            }
        });
    }

    /**
     * Sesi ronda yang sudah tercatat tidak boleh jadi berada di luar periodenya.
     */
    private function ensureSessionsStayInside(Validator $validator, PatrolPeriod $period, string $startsOn, string $endsOn): void
    {
        $outside = PatrolSession::query()
            ->whereIn('patrol_group_id', $period->groups()->select('id'))
            ->where(fn ($query) => $query->whereDate('date', '<', $startsOn)->orWhereDate('date', '>', $endsOn))
            ->orderBy('date')
            ->first();

        if ($outside !== null) {
            $validator->errors()->add(
                $outside->date->toDateString() < $startsOn ? 'starts_on' : 'ends_on',
                'Sudah ada sesi ronda tanggal '.$outside->date->format('d/m/Y').' di periode ini.',
            );
        }
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'starts_on' => 'tanggal mulai',
            'ends_on' => 'tanggal selesai',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'starts_on.date_format' => 'Tanggal mulai tidak benar.',
            'ends_on.date_format' => 'Tanggal selesai tidak benar.',
            'ends_on.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
        ];
    }
}
