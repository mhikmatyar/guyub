<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateQuickAmountsRequest;
use App\Http\Requests\Admin\UpdateTenantProfileRequest;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantUrl;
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
        ]);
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
