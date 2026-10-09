<?php

namespace App\Http\Requests\Admin;

use App\Enums\PatrolSessionStatus;
use App\Models\PatrolSession;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantSlug;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Ganti alamat perumahan di URL (F-11). Hanya admin (dijaga middleware rute).
 */
class UpdateTenantSlugRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return ['slug' => TenantSlug::rules(app(TenantContext::class)->require())];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return TenantSlug::messages();
    }

    protected function prepareForValidation(): void
    {
        $slug = $this->input('slug');

        $this->merge(['slug' => is_string($slug) ? trim($slug) : $slug]);
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            // Catatan petugas yang belum terkirim tersimpan di HP di bawah alamat lama. Selama masih
            // ada sesi ronda yang belum diserahkan, alamat tidak boleh berganti supaya tidak ada yang tertinggal.
            if ($validator->errors()->isEmpty() && PatrolSession::query()->where('status', PatrolSessionStatus::Open)->exists()) {
                $validator->errors()->add('slug', 'Masih ada sesi ronda yang belum diserahkan. Ganti alamat setelah petugas menyerahkan laporannya.');
            }
        });
    }
}
