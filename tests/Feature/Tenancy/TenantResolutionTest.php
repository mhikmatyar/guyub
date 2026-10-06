<?php

namespace Tests\Feature\Tenancy;

use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TenantResolutionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(['web', 'tenant'])
            ->prefix('{tenant}')
            ->get('/_test/context', fn (TenantContext $context) => [
                'tenant_id' => $context->id(),
                'slug' => $context->get()?->slug,
            ]);

        Route::middleware('web')
            ->get('/_test/no-tenant', fn (TenantContext $context) => ['has_tenant' => $context->has()]);
    }

    // TEN-01
    public function test_valid_slug_sets_the_active_tenant(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'griya-demo']);

        $this->getJson('/griya-demo/_test/context')
            ->assertOk()
            ->assertExactJson(['tenant_id' => $tenant->id, 'slug' => 'griya-demo']);
    }

    // TEN-02
    public function test_unknown_slug_returns_404(): void
    {
        Tenant::factory()->create(['slug' => 'griya-demo']);

        $this->get('/slug-ngawur/_test/context')->assertNotFound();
    }

    // TEN-05
    public function test_tenant_does_not_leak_into_the_next_request(): void
    {
        $tenantA = Tenant::factory()->create(['slug' => 'perumahan-a']);
        $tenantB = Tenant::factory()->create(['slug' => 'perumahan-b']);

        $this->getJson('/perumahan-a/_test/context')->assertJson(['tenant_id' => $tenantA->id]);
        $this->getJson('/_test/no-tenant')->assertExactJson(['has_tenant' => false]);
        $this->getJson('/perumahan-b/_test/context')->assertJson(['tenant_id' => $tenantB->id]);
        $this->getJson('/_test/no-tenant')->assertExactJson(['has_tenant' => false]);

        $this->assertFalse($this->app->make(TenantContext::class)->has());
    }

    // TEN-05: Octane membuang instance `scoped` di akhir tiap request.
    public function test_tenant_context_is_a_scoped_binding(): void
    {
        $context = $this->app->make(TenantContext::class);
        $context->set(Tenant::factory()->create());

        $this->assertSame($context, $this->app->make(TenantContext::class));

        $this->app->forgetScopedInstances();

        $fresh = $this->app->make(TenantContext::class);

        $this->assertNotSame($context, $fresh);
        $this->assertFalse($fresh->has());
    }

    public function test_run_restores_the_previous_tenant(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $context = $this->app->make(TenantContext::class);

        $context->set($tenantA);

        $insideId = $context->run($tenantB, fn () => $context->id());

        $this->assertSame($tenantB->id, $insideId);
        $this->assertSame($tenantA->id, $context->id());
    }
}
