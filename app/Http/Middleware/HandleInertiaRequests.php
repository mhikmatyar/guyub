<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * @return array{name: string, roles: list<string>}|null
     */
    private function currentUser(Request $request): ?array
    {
        // Tanpa perumahan aktif tidak ada pengguna yang bisa dimuat (users ter-scope tenant).
        if (! app(TenantContext::class)->has()) {
            return null;
        }

        $user = $request->user();

        return $user === null ? null : [
            'name' => $user->name,
            'roles' => array_values($user->roles ?? []),
        ];
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            // Closure: dievaluasi saat respons dirender, setelah ResolveTenant dan auth berjalan.
            'tenant' => function (): ?array {
                $tenant = app(TenantContext::class)->get();

                return $tenant === null ? null : [
                    'name' => $tenant->name,
                    'slug' => $tenant->slug,
                ];
            },
            'auth' => fn (): array => [
                // Hanya data tampilan; PIN dan token tidak pernah dikirim ke browser.
                'user' => $this->currentUser($request),
            ],
        ];
    }
}
