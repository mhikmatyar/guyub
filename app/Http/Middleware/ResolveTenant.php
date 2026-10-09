<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantSlug;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menetapkan perumahan aktif dari slug di URL: /{tenant}/...
 */
class ResolveTenant
{
    public function __construct(private readonly TenantContext $context) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $slug = $request->route('tenant');

        $tenant = is_string($slug) ? Tenant::query()->where('slug', $slug)->first() : null;

        // Alamat lama setelah admin mengganti alamat perumahan (F-11).
        if ($tenant === null && is_string($slug) && ($moved = TenantSlug::tenantForOldSlug($slug)) !== null) {
            // Membuka halaman: dialihkan ke alamat baru, sisa alamat dan parameternya tetap.
            if ($request->isMethodSafe()) {
                $path = '/'.$moved->slug.substr('/'.ltrim($request->path(), '/'), strlen('/'.$slug));
                $query = $request->getQueryString();

                return redirect($path.($query === null ? '' : '?'.$query));
            }

            // Kiriman data (mis. catatan dari HP yang masih memakai alamat lama) tidak bisa dialihkan
            // tanpa kehilangan isinya, jadi langsung diterima sebagai milik perumahan itu.
            $tenant = $moved;
        }

        abort_if($tenant === null, 404);

        $this->context->set($tenant);

        // Controller tidak perlu menerima slug sebagai argumen; tenant diambil dari TenantContext.
        $request->route()->forgetParameter('tenant');

        return $next($request);
    }

    /**
     * Kosongkan tenant setelah respons terkirim (pengaman tambahan selain binding `scoped`).
     */
    public function terminate(Request $request, Response $response): void
    {
        app(TenantContext::class)->forget();
    }
}
