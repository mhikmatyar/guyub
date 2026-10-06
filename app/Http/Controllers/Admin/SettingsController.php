<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateQuickAmountsRequest;
use App\Http\Requests\Admin\UpdateTenantProfileRequest;
use App\Models\BookClosing;
use App\Models\DuesRate;
use App\Models\DuesType;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantUrl;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pengaturan perumahan (F-11): nama, logo, dan tombol nominal cepat.
 */
class SettingsController extends Controller
{
    public function edit(TenantContext $context): Response
    {
        $tenant = $context->require();

        return Inertia::render('Admin/Settings', [
            'profile' => [
                'name' => $tenant->name,
                'max_logo_kb' => UpdateTenantProfileRequest::MAX_LOGO_KB,
            ],
            'quickAmounts' => [
                'amounts' => $tenant->quickAmounts(),
                'max_items' => UpdateQuickAmountsRequest::MAX_ITEMS,
            ],
            'rates' => $this->rates($tenant),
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

    public function updateQuickAmounts(UpdateQuickAmountsRequest $request, TenantContext $context): RedirectResponse
    {
        $context->require()
            ->mergeSettings(['quick_amounts' => $request->amounts()])
            ->save();

        return redirect(TenantUrl::route('admin.settings'))->with('status', 'Tombol nominal tersimpan.');
    }
}
