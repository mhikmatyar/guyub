<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Contribution;
use App\Models\PatrolGroup;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class AuditLoggerTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private TenantContext $context;

    private AuditLogger $logger;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create();
        $this->context = $this->app->make(TenantContext::class);
        $this->context->set($this->tenant);
        $this->logger = $this->app->make(AuditLogger::class);
    }

    // DB-11
    public function test_it_records_actor_action_subject_values_reason_and_time(): void
    {
        $this->travelTo('2026-11-05 21:15:00');

        $treasurer = User::factory()->treasurer()->create();
        $contribution = Contribution::factory()->create(['amount' => 500]);

        $this->logger->record(
            action: 'contribution.corrected',
            subject: $contribution,
            oldValues: ['amount' => 500],
            newValues: ['amount' => 1000],
            reason: 'Salah ketik nominal',
            actor: $treasurer,
        );

        $log = AuditLog::query()->sole();

        $this->assertSame($this->tenant->id, $log->tenant_id);
        $this->assertTrue($log->actor->is($treasurer));
        $this->assertSame('contribution.corrected', $log->action);
        $this->assertTrue($log->subject->is($contribution));
        $this->assertSame(['amount' => 500], $log->old_values);
        $this->assertSame(['amount' => 1000], $log->new_values);
        $this->assertSame('Salah ketik nominal', $log->reason);
        $this->assertSame('2026-11-05 21:15:00', $log->created_at->format('Y-m-d H:i:s'));
    }

    // DB-11
    public function test_actor_defaults_to_the_authenticated_user(): void
    {
        $treasurer = User::factory()->treasurer()->create();
        $contribution = Contribution::factory()->create();

        $this->actingAs($treasurer);
        $this->logger->record('contribution.corrected', $contribution, ['amount' => 500], ['amount' => 0], 'Wadah ternyata kosong');

        $this->assertTrue(AuditLog::query()->sole()->actor->is($treasurer));
    }

    public function test_actor_can_be_a_patrol_group_or_the_system(): void
    {
        $group = PatrolGroup::factory()->create();
        $contribution = Contribution::factory()->create();

        $byGroup = $this->logger->record('contribution.changed', $contribution, actor: $group);
        $bySystem = $this->logger->record('contribution.imported', $contribution);

        $this->assertTrue($byGroup->fresh()->actor->is($group));
        $this->assertNull($bySystem->fresh()->actor);
        $this->assertNull($bySystem->fresh()->old_values);
    }

    public function test_audit_logs_cannot_be_updated(): void
    {
        $log = $this->logger->record('contribution.corrected', Contribution::factory()->create(), reason: 'Alasan asli');

        $this->expectException(LogicException::class);

        $log->update(['reason' => 'Alasan diubah']);
    }

    public function test_audit_logs_cannot_be_deleted(): void
    {
        $log = $this->logger->record('contribution.corrected', Contribution::factory()->create());

        $this->expectException(LogicException::class);

        $log->delete();
    }

    public function test_audit_logs_are_scoped_to_the_tenant(): void
    {
        $this->logger->record('contribution.corrected', Contribution::factory()->create());

        $this->context->run(Tenant::factory()->create(), function (): void {
            $this->assertSame(0, AuditLog::query()->count());
        });

        $this->assertSame(1, AuditLog::query()->count());
    }
}
