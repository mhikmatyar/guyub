<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ResetStaffPinRequest;
use App\Http\Requests\Admin\SaveStaffRequest;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\StaffAccess;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Akun pengurus perumahan (F-01): admin dan bendahara. Akun tidak dihapus, hanya
 * dinonaktifkan, supaya catatan "dicatat oleh" di transaksi dan jejak audit tetap utuh.
 */
class StaffController extends Controller
{
    public function index(Request $request, TenantContext $context): Response
    {
        $timezone = $context->require()->timezone;

        return Inertia::render('Admin/Staff/Index', [
            'roles' => SaveStaffRequest::assignableRoleValues(),
            'currentUserId' => $request->user()->getKey(),
            'staff' => User::query()
                ->orderByDesc('is_active')
                ->orderBy('name')
                ->get()
                ->map(fn (User $user) => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'phone' => $user->phone,
                    'roles' => array_values(array_intersect(SaveStaffRequest::assignableRoleValues(), $user->roles ?? [])),
                    'is_active' => $user->is_active,
                    'last_login_on' => $user->last_login_at?->timezone($timezone)->toDateString(),
                ])
                ->all(),
        ]);
    }

    public function store(SaveStaffRequest $request, AuditLogger $audit): RedirectResponse
    {
        $user = DB::transaction(function () use ($request, $audit): User {
            $user = User::query()->create([
                'name' => $request->string('name')->toString(),
                'phone' => $request->string('phone')->toString(),
                'pin_hash' => $request->string('pin')->toString(),
                'roles' => $request->roleValues(),
                'is_active' => true,
            ]);

            $audit->record('user.created', $user, newValues: ['name' => $user->name, 'phone' => $user->phone, 'roles' => $user->roles]);

            return $user;
        });

        return back()->with('status', "Akun {$user->name} dibuat. Beri tahu PIN-nya kepada yang bersangkutan.");
    }

    public function update(SaveStaffRequest $request, User $user, AuditLogger $audit): RedirectResponse
    {
        DB::transaction(function () use ($request, $user, $audit): void {
            $old = ['name' => $user->name, 'phone' => $user->phone, 'roles' => $user->roles];

            $user->update([
                'name' => $request->string('name')->toString(),
                'phone' => $request->string('phone')->toString(),
                'roles' => $request->roleValues(),
            ]);

            $new = ['name' => $user->name, 'phone' => $user->phone, 'roles' => $user->roles];

            if ($old !== $new) {
                $audit->record('user.updated', $user, $old, $new);
            }
        });

        return back()->with('status', "Akun {$user->name} diperbarui.");
    }

    /**
     * Reset PIN. PIN lama langsung tidak berlaku, termasuk di perangkat yang masih login.
     */
    public function resetPin(ResetStaffPinRequest $request, User $user, AuditLogger $audit): RedirectResponse
    {
        DB::transaction(function () use ($request, $user, $audit): void {
            $user->update(['pin_hash' => $request->string('pin')->toString()]);
            StaffAccess::invalidateRememberCookies($user);

            // PIN-nya sendiri tidak pernah dicatat.
            $audit->record('user.pin_reset', $user);
        });

        // Admin yang mengganti PIN-nya sendiri tetap masuk di perangkat ini.
        if ($user->is($request->user())) {
            StaffAccess::remember($request->session(), $user);
        }

        return back()->with('status', "PIN {$user->name} diganti. Beri tahu PIN barunya kepada yang bersangkutan.");
    }

    /**
     * Nonaktifkan / aktifkan lagi akun.
     */
    public function updateStatus(Request $request, User $user, AuditLogger $audit): RedirectResponse
    {
        $active = $request->validate(['is_active' => ['required', 'boolean']])['is_active'];
        $active = filter_var($active, FILTER_VALIDATE_BOOLEAN);

        if (! $active && $user->is($request->user())) {
            return back()->withErrors(['staff' => 'Anda tidak bisa menonaktifkan akun Anda sendiri.']);
        }

        if ($user->is_active !== $active) {
            DB::transaction(function () use ($user, $active, $audit): void {
                $user->update(['is_active' => $active]);

                if (! $active) {
                    StaffAccess::invalidateRememberCookies($user);
                }

                $audit->record($active ? 'user.activated' : 'user.deactivated', $user);
            });
        }

        return back()->with('status', $active
            ? "Akun {$user->name} diaktifkan lagi."
            : "Akun {$user->name} dinonaktifkan dan tidak bisa masuk lagi.");
    }
}
