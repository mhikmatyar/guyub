<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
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
