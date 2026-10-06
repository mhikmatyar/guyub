<?php

namespace Tests\Feature\Tenancy;

use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantNotSetException;
use App\Support\Tenancy\TenantScope;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class TenantScopeTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private TenantContext $context;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantA = Tenant::factory()->create();
        $this->tenantB = Tenant::factory()->create();
        $this->context = $this->app->make(TenantContext::class);
    }

    // TEN-03
    public function test_queries_only_return_rows_of_the_active_tenant(): void
    {
        $userA = User::factory()->forTenant($this->tenantA)->create();
        $userB = User::factory()->forTenant($this->tenantB)->create();

        $this->context->set($this->tenantA);

        $this->assertSame([$userA->id], User::query()->pluck('id')->all());
        $this->assertNull(User::query()->find($userB->id));
        $this->assertSame(1, User::query()->count());

        $this->context->set($this->tenantB);

        $this->assertSame([$userB->id], User::query()->pluck('id')->all());
    }

    // TEN-04
    public function test_tenant_id_is_filled_automatically_on_create(): void
    {
        $this->context->set($this->tenantA);

        $user = User::factory()->create();

        $this->assertSame($this->tenantA->id, $user->tenant_id);
        $this->assertTrue($user->tenant->is($this->tenantA));
    }

    public function test_creating_a_row_for_another_tenant_is_rejected(): void
    {
        $this->context->set($this->tenantA);

        $this->expectException(LogicException::class);

        User::factory()->forTenant($this->tenantB)->create();
    }

    public function test_query_without_active_tenant_fails_instead_of_returning_everything(): void
    {
        User::factory()->forTenant($this->tenantA)->create();

        $this->expectException(TenantNotSetException::class);

        User::query()->count();
    }

    public function test_create_without_active_tenant_and_without_tenant_id_fails(): void
    {
        $this->expectException(TenantNotSetException::class);

        User::factory()->create();
    }

    public function test_scope_can_be_removed_explicitly(): void
    {
        User::factory()->forTenant($this->tenantA)->create();
        User::factory()->forTenant($this->tenantB)->create();

        $this->assertSame(2, User::query()->withoutGlobalScope(TenantScope::class)->count());
    }

    public function test_phone_is_unique_per_tenant(): void
    {
        User::factory()->forTenant($this->tenantA)->create(['phone' => '081234567890']);
        User::factory()->forTenant($this->tenantB)->create(['phone' => '081234567890']);

        $this->expectException(QueryException::class);

        User::factory()->forTenant($this->tenantA)->create(['phone' => '081234567890']);
    }
}
