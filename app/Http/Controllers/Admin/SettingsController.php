<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateQuickAmountsRequest;
use App\Http\Requests\Admin\UpdateTenantProfileRequest;
use App\Http\Requests\Admin\UpdateTenantSlugRequest;
use App\Models\BookClosing;
use App\Models\DuesRate;
use App\Models\DuesType;
use App\Models\Tenant;
use App\Services\HouseCodeFormatService;
use App\Services\WhatsAppMessageBuilder;
use App\Support\HouseCode;
use App\Support\PublicInfoAccess;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantSlug;
use App\Support\Tenancy\TenantUrl;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pengaturan perumahan (F-11): nama, logo, tombol nominal cepat, dan format pesan laporan WA (F-15).
 */
class SettingsController extends Controller
{
    public function edit(TenantContext $context, WhatsAppMessageBuilder $whatsapp): Response
    {
        $tenant = $context->require();

        return Inertia::render('Admin/Settings', [
            'profile' => [
                'name' => $tenant->name,
                'slug' => $tenant->slug,
                'max_slug_length' => TenantSlug::MAX_LENGTH,
                'max_logo_kb' => UpdateTenantProfileRequest::MAX_LOGO_KB,
            ],
            'houseCode' => [
                'format' => HouseCode::formatOf($tenant),
            ],
            'quickAmounts' => [
                'amounts' => $tenant->quickAmounts(),
                'max_items' => UpdateQuickAmountsRequest::MAX_ITEMS,
            ],
            'rates' => $this->rates($tenant),
            'whatsapp' => [
                'template' => $whatsapp->template($tenant),
                'default_template' => WhatsAppMessageBuilder::DEFAULT_TEMPLATE,
                'is_default' => $whatsapp->template($tenant) === WhatsAppMessageBuilder::DEFAULT_TEMPLATE,
                'max_length' => WhatsAppMessageBuilder::MAX_LENGTH,
                'placeholders' => collect(WhatsAppMessageBuilder::PLACEHOLDERS)
                    ->map(fn (string $description, string $name) => ['name' => $name, 'description' => $description])
                    ->values()
                    ->all(),
                // Contoh nilai untuk pratinjau di halaman pengaturan.
                'sample' => [
                    'perumahan' => $tenant->name,
                    'tanggal' => 'Senin, 5 Okt 2026',
                    'kelompok' => 'Kelompok 1',
                    'petugas' => 'Pak Anwar, Pak Budi',
                    'total' => 'Rp 48.500',
                    'rumah_setor' => '71',
                    'rumah_kosong' => '25',
                    'status' => $whatsapp->statusLabels()['submitted'],
                    'saldo_kas' => 'Rp 2.350.000',
                    'tautan_info' => TenantUrl::route('public.info'),
                ],
            ],
            // Halaman info kas warga (F-12). Kode akses tidak pernah dikirim ke browser, hanya statusnya.
            'publicInfo' => [
                'url' => TenantUrl::route('public.info'),
                'has_code' => PublicInfoAccess::isProtected($tenant),
                'min_length' => PublicInfoAccess::MIN_LENGTH,
                'max_length' => PublicInfoAccess::MAX_LENGTH,
            ],
        ]);
    }

    /**
     * Tarif jimpitan: yang berlaku hari ini, yang akan datang, dan riwayatnya (terbaru di atas).
     *
     * @return array<string, mixed>
     */
    private function rates(Tenant $tenant): array
    {
        $today = CarbonImmutable::now($tenant->timezone)->toDateString();
        $rates = DuesRate::query()
            ->whereHas('duesType', fn (Builder $type) => $type->where('code', DuesType::JIMPITAN))
            ->orderByDesc('effective_from')
            ->get();

        $current = $rates->first(fn (DuesRate $rate) => $rate->effective_from->toDateString() <= $today);

        return [
            'today' => $today,
            'go_live_date' => $tenant->go_live_date?->toDateString(),
            'last_closed_month' => BookClosing::query()->max('month'),
            'current' => $current === null ? null : [
                'amount' => $current->amount,
                'effective_from' => $current->effective_from->toDateString(),
            ],
            'history' => $rates->map(fn (DuesRate $rate) => [
                'id' => $rate->id,
                'amount' => $rate->amount,
                'effective_from' => $rate->effective_from->toDateString(),
                'status' => match (true) {
                    $rate->effective_from->toDateString() > $today => 'upcoming',
                    $current !== null && $rate->is($current) => 'current',
                    default => 'past',
                },
            ])->all(),
        ];
    }

    public function updateProfile(UpdateTenantProfileRequest $request, TenantContext $context): RedirectResponse
    {
        $tenant = $context->require();
        $oldLogo = $tenant->logoPath();
        $newLogo = $oldLogo;

        if ($request->hasFile('logo')) {
            // Nama file acak; folder per perumahan.
            $newLogo = $request->file('logo')->store("tenants/{$tenant->getKey()}/logo");
        } elseif ($request->boolean('remove_logo')) {
            $newLogo = null;
        }

        $tenant->name = $request->string('name')->trim()->toString();
        $tenant->mergeSettings(['logo_path' => $newLogo])->save();

        if ($oldLogo !== null && $oldLogo !== $newLogo) {
            Storage::delete($oldLogo);
        }

        return redirect(TenantUrl::route('admin.settings'))->with('status', 'Data perumahan tersimpan.');
    }

    /**
     * Ganti alamat perumahan di URL. Alamat lama tetap dialihkan ke alamat baru.
     */
    public function updateSlug(UpdateTenantSlugRequest $request, TenantContext $context, TenantSlug $slugs): RedirectResponse
    {
        $changed = $slugs->change($context->require(), $request->string('slug')->toString());

        // Tautan dibuat dari perumahan aktif, jadi sudah memakai alamat baru.
        return redirect(TenantUrl::route('admin.settings'))->with('status', $changed
            ? 'Alamat perumahan diganti. Alamat lama otomatis dialihkan ke alamat baru.'
            : 'Alamat perumahan tidak berubah.');
    }

    /**
     * Template pesan laporan harian ke grup WA (F-15). Template kosong = kembali ke bawaan.
     */
    public function updateWhatsAppTemplate(Request $request, TenantContext $context, WhatsAppMessageBuilder $whatsapp): RedirectResponse
    {
        $data = $request->validate([
            'template' => [
                'nullable',
                'string',
                'max:'.WhatsAppMessageBuilder::MAX_LENGTH,
                function (string $attribute, mixed $value, Closure $fail) use ($whatsapp): void {
                    $unknown = $whatsapp->unknownPlaceholders((string) $value);

                    if ($unknown !== []) {
                        $fail('Kode isian tidak dikenal: '.implode(', ', array_map(fn (string $name) => '{'.$name.'}', $unknown)).'. Pakai kode dari daftar di bawah.');
                    }
                },
            ],
        ], [], ['template' => 'isi pesan']);

        // Baris baru diseragamkan; template kosong atau sama dengan bawaan tidak disimpan.
        $template = trim(str_replace(["\r\n", "\r"], "\n", (string) ($data['template'] ?? '')));
        $custom = $template === '' || $template === WhatsAppMessageBuilder::DEFAULT_TEMPLATE ? null : $template;

        $context->require()->mergeSettings([WhatsAppMessageBuilder::SETTINGS_KEY => $custom])->save();

        return redirect(TenantUrl::route('admin.settings'))->with('status', $custom === null
            ? 'Pesan laporan WA memakai format bawaan.'
            : 'Format pesan laporan WA tersimpan.');
    }

    /**
     * Kode akses halaman info warga (F-12, opsional). Disimpan sebagai hash; mengganti atau menghapus
     * kode membuat HP yang sudah pernah masuk harus memasukkan kode lagi.
     */
    public function updatePublicInfo(Request $request, TenantContext $context): RedirectResponse
    {
        $tenant = $context->require();

        if ($request->boolean('remove')) {
            $tenant->forceFill(['public_access_code' => null])->save();

            return redirect(TenantUrl::route('admin.settings'))->with('status', 'Kode akses dihapus. Halaman info warga bisa dibuka siapa saja yang punya link.');
        }

        $data = $request->validate([
            'code' => ['required', 'string', 'min:'.PublicInfoAccess::MIN_LENGTH, 'max:'.PublicInfoAccess::MAX_LENGTH, 'regex:/^\S+$/'],
        ], ['code.regex' => 'Kode akses tidak boleh memakai spasi.'], ['code' => 'kode akses']);

        $tenant->forceFill(['public_access_code' => Hash::make($data['code'])])->save();

        return redirect(TenantUrl::route('admin.settings'))->with('status', 'Kode akses tersimpan. Bagikan kodenya ke warga bersama link info kas.');
    }

    /**
     * Format kode rumah (T-68): blok-nomor ("A-07") atau nomor saja ("165"). Kode semua rumah dihitung ulang.
     */
    public function updateHouseCodeFormat(Request $request, TenantContext $context, HouseCodeFormatService $formats): RedirectResponse
    {
        $data = $request->validate([
            'format' => ['required', 'string', Rule::in(HouseCode::FORMATS)],
        ], [], ['format' => 'format kode rumah']);

        $changed = $formats->change($context->require(), $data['format']);

        return redirect(TenantUrl::route('admin.settings'))->with('status', match (true) {
            ! $changed => 'Format kode rumah tidak berubah.',
            $data['format'] === HouseCode::FORMAT_NUMBER => 'Kode rumah sekarang memakai nomor saja. Blok bisa diganti tanpa mengubah kode rumah.',
            default => 'Kode rumah sekarang memakai blok dan nomor.',
        });
    }

    public function updateQuickAmounts(UpdateQuickAmountsRequest $request, TenantContext $context): RedirectResponse
    {
        $context->require()
            ->mergeSettings(['quick_amounts' => $request->amounts()])
            ->save();

        return redirect(TenantUrl::route('admin.settings'))->with('status', 'Tombol nominal tersimpan.');
    }
}
