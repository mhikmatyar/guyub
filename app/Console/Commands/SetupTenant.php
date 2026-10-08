<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Http\Requests\Admin\ResetStaffPinRequest;
use App\Models\DuesType;
use App\Models\ExpenseCategory;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\PhoneNumber;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Membuat perumahan baru beserta admin pertamanya (di M1 belum ada panel Super Admin).
 *
 *   php artisan guyub:setup-tenant
 *   php artisan guyub:setup-tenant --name="Griya Asri" --slug=griya-asri --admin-name="Pak Budi" --admin-phone=081234567890
 *
 * Isian yang tidak diberikan lewat opsi ditanyakan. PIN sebaiknya tidak ditulis sebagai opsi
 * (tersimpan di riwayat terminal); tanpa opsi --pin, PIN ditanyakan tanpa ditampilkan.
 */
class SetupTenant extends Command
{
    /** Kata yang tidak boleh menjadi alamat perumahan karena dipakai aplikasi atau folder publik. */
    public const RESERVED_SLUGS = ['up', 'build', 'icons', 'storage', 'api', 'admin', 'login'];

    protected $signature = 'guyub:setup-tenant
        {--name= : Nama perumahan, mis. "Griya Asri"}
        {--slug= : Alamat perumahan di URL (huruf kecil, angka, tanda hubung); bawaan dari nama}
        {--admin-name= : Nama admin pertama}
        {--admin-phone= : Nomor HP admin pertama (dipakai untuk masuk)}
        {--pin= : PIN admin 6 angka; bila kosong akan ditanyakan}
        {--timezone=Asia/Jakarta : Zona waktu perumahan}';

    protected $description = 'Buat perumahan baru beserta admin pertamanya';

    public function handle(TenantContext $context, AuditLogger $audit): int
    {
        $name = trim((string) ($this->option('name') ?? $this->ask('Nama perumahan')));
        $slug = trim((string) ($this->option('slug') ?? $this->ask('Alamat di URL (slug)', Str::slug($name))));
        $adminName = trim((string) ($this->option('admin-name') ?? $this->ask('Nama admin pertama')));
        $phone = (string) ($this->option('admin-phone') ?? $this->ask('Nomor HP admin'));
        $pin = (string) ($this->option('pin') ?? $this->secret('PIN admin (6 angka, tidak ditampilkan)'));

        $data = [
            'name' => $name,
            'slug' => $slug,
            'admin_name' => $adminName,
            'admin_phone' => PhoneNumber::normalize($phone) ?: $phone,
            'pin' => $pin,
            'timezone' => (string) $this->option('timezone'),
        ];

        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:100'],
            // Bentuk yang sama dengan pola {tenant} di routes/web.php.
            'slug' => ['required', 'string', 'max:50', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::notIn(self::RESERVED_SLUGS), Rule::unique('tenants', 'slug')],
            'admin_name' => ['required', 'string', 'max:100'],
            'admin_phone' => ['required', 'string', 'regex:/^0[0-9]{7,14}$/'],
            'pin' => ResetStaffPinRequest::PIN_RULES,
            'timezone' => ['required', 'timezone:all'],
        ], [
            'name.required' => 'Nama perumahan wajib diisi.',
            'name.max' => 'Nama perumahan paling panjang 100 huruf.',
            'slug.required' => 'Alamat perumahan (slug) wajib diisi.',
            'slug.max' => 'Alamat perumahan (slug) paling panjang 50 huruf.',
            'slug.regex' => 'Alamat perumahan (slug) hanya boleh huruf kecil, angka, dan tanda hubung, mis. griya-asri.',
            'slug.not_in' => 'Alamat perumahan (slug) itu dipakai aplikasi. Pilih yang lain.',
            'slug.unique' => "Alamat perumahan [{$slug}] sudah dipakai perumahan lain.",
            'admin_name.required' => 'Nama admin wajib diisi.',
            'admin_name.max' => 'Nama admin paling panjang 100 huruf.',
            'admin_phone.required' => 'Nomor HP admin wajib diisi.',
            'admin_phone.regex' => 'Nomor HP admin tidak benar. Contoh: 081234567890.',
            'pin.*' => ResetStaffPinRequest::PIN_MESSAGE,
            'timezone.*' => 'Zona waktu tidak dikenal. Contoh: Asia/Jakarta.',
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            $this->line('Tidak ada yang dibuat.');

            return self::FAILURE;
        }

        $tenant = DB::transaction(function () use ($data, $context, $audit): Tenant {
            $tenant = Tenant::query()->create([
                'name' => $data['name'],
                'slug' => $data['slug'],
                'timezone' => $data['timezone'],
                // Tanggal mulai pakai, tarif, rumah, dan kelompok diisi admin dari aplikasi.
                'settings' => [],
            ]);

            // Command tidak punya perumahan aktif; semua baris berikut milik perumahan baru ini.
            $context->run($tenant, function () use ($data, $tenant, $audit): void {
                $admin = User::query()->create([
                    'name' => $data['admin_name'],
                    'phone' => $data['admin_phone'],
                    'pin_hash' => $data['pin'],
                    'roles' => [Role::Admin->value],
                ]);

                DuesType::jimpitan();

                foreach (ExpenseCategory::DEFAULTS as $index => $category) {
                    ExpenseCategory::query()->create(['name' => $category, 'sort' => $index + 1]);
                }

                // Pelaku kosong = sistem (dibuat dari terminal server). PIN tidak pernah dicatat.
                $audit->record('tenant.created', $tenant, newValues: [
                    'name' => $tenant->name,
                    'slug' => $tenant->slug,
                    'admin' => $admin->name,
                    'admin_phone' => $admin->phone,
                ]);
            });

            return $tenant;
        });

        $this->info("Perumahan [{$tenant->name}] dibuat.");
        $this->line('Halaman masuk : '.rtrim((string) config('app.url'), '/')."/{$tenant->slug}/login");
        $this->line("Admin         : {$data['admin_name']} ({$data['admin_phone']}), masuk dengan nomor HP + PIN.");
        $this->line('Langkah berikutnya (oleh admin): isi rumah & penghuni, tarif, kelompok ronda, akun bendahara, lalu saldo awal dan tanggal mulai pakai.');

        return self::SUCCESS;
    }
}
