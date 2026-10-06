<?php

namespace Tests\Feature\Admin;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\BookClosing;
use App\Models\DuesRate;
use App\Models\DuesType;
use App\Models\Occupancy;
use App\Models\Tenant;
use App\Models\User;
use App\Services\BalanceService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DuesRateTest extends TestCase
{
    use RefreshDatabase;

    private const SETTINGS = '/griya-demo/admin/pengaturan';

    private Tenant $tenant;

    private TenantContext $context;

    private User $admin;

    private DuesType $jimpitan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo('2026-11-20 10:00:00');

        $this->tenant = Tenant::factory()->create(['slug' => 'griya-demo', 'go_live_date' => '2026-11-01']);
        $this->context = $this->app->make(TenantContext::class);
        $this->admin = User::factory()->forTenant($this->tenant)->create(['roles' => [Role::Admin->value]]);

        $this->jimpitan = $this->inTenant(function (): DuesType {
            $type = DuesType::factory()->create();
            DuesRate::factory()->for($type, 'duesType')->create(['amount' => 500, 'effective_from' => '2026-11-01']);

            return $type;
        });

        $this->actingAs($this->admin);
    }

    private function inTenant(callable $callback): mixed
    {
        return $this->context->run($this->tenant, $callback);
    }

    private function addRate(mixed $amount, mixed $effectiveFrom)
    {
        return $this->from(self::SETTINGS)->post(self::SETTINGS.'/tarif', [
            'amount' => $amount,
            'effective_from' => $effectiveFrom,
        ]);
    }

    private function rateCount(): int
    {
        return $this->inTenant(fn () => DuesRate::query()->count());
    }

    // F11-01
    public function test_admin_adds_a_future_rate_and_sees_the_history(): void
    {
        $this->addRate(1000, '2027-01-01')
            ->assertRedirect(self::SETTINGS)
            ->assertSessionHas('status', 'Tarif baru tersimpan.');

        $this->get(self::SETTINGS)->assertInertia(fn (Assert $page) => $page
            ->where('rates.today', '2026-11-20')
            ->where('rates.go_live_date', '2026-11-01')
            ->where('rates.last_closed_month', null)
            ->where('rates.current', ['amount' => 500, 'effective_from' => '2026-11-01'])
            ->has('rates.history', 2)
            ->where('rates.history.0.amount', 1000)
            ->where('rates.history.0.effective_from', '2027-01-01')
            ->where('rates.history.0.status', 'upcoming')
            ->where('rates.history.1.amount', 500)
            ->where('rates.history.1.status', 'current')
        );
    }

    // F11-01
    public function test_new_rate_changes_the_obligation_only_from_its_effective_date(): void
    {
        $this->addRate(1000, '2026-11-16')->assertRedirect(self::SETTINGS);

        $this->inTenant(function (): void {
            $service = $this->app->make(BalanceService::class);
            $occupancy = Occupancy::factory()->between('2026-11-01')->create();

            $this->assertSame(500, $service->rateOn('2026-11-15'));
            $this->assertSame(1000, $service->rateOn('2026-11-16'));
            $this->assertSame(7500, $service->balance($occupancy, '2026-11-15')->obligation);
            $this->assertSame(22500, $service->balance($occupancy, '2026-11-30')->obligation);
        });

        $this->get(self::SETTINGS)->assertInertia(fn (Assert $page) => $page
            ->where('rates.current', ['amount' => 1000, 'effective_from' => '2026-11-16'])
            ->where('rates.history.0.status', 'current')
            ->where('rates.history.1.status', 'past')
        );
    }

    public function test_adding_a_rate_is_recorded_in_the_audit_log(): void
    {
        $this->addRate(1000, '2027-01-01');

        $this->inTenant(function (): void {
            $log = AuditLog::query()->sole();

            $this->assertSame('dues_rate.created', $log->action);
            $this->assertTrue($log->actor->is($this->admin));
            $this->assertSame(['amount' => 1000, 'effective_from' => '2027-01-01'], $log->new_values);
        });
    }

    /**
     * @return array<string, array{mixed, mixed, string}>
     */
    public static function invalidRates(): array
    {
        return [
            'nominal nol' => [0, '2027-01-01', 'amount'],
            'nominal negatif' => [-500, '2027-01-01', 'amount'],
            'nominal desimal' => ['500.5', '2027-01-01', 'amount'],
            'nominal berpemisah ribuan' => ['1.000', '2027-01-01', 'amount'],
            'nominal teks' => ['seribu', '2027-01-01', 'amount'],
            'nominal kosong' => ['', '2027-01-01', 'amount'],
            'nominal terlalu besar' => [1000001, '2027-01-01', 'amount'],
            'tanggal kosong' => [1000, '', 'effective_from'],
            'tanggal format lain' => [1000, '01/01/2027', 'effective_from'],
            'tanggal mustahil' => [1000, '2027-02-30', 'effective_from'],
        ];
    }

    // F11-02
    #[DataProvider('invalidRates')]
    public function test_invalid_rate_is_rejected(mixed $amount, mixed $effectiveFrom, string $field): void
    {
        $this->addRate($amount, $effectiveFrom)
            ->assertRedirect(self::SETTINGS)
            ->assertSessionHasErrors($field);

        $this->assertSame(1, $this->rateCount());
    }

    // F11-02
    public function test_validation_messages_are_in_plain_indonesian(): void
    {
        $this->addRate('', '')->assertSessionHasErrors([
            'amount' => 'Tarif wajib diisi.',
            'effective_from' => 'Tanggal berlaku wajib diisi.',
        ]);
        $this->addRate(50, '2027-01-01')->assertSessionHasErrors(['amount' => 'Tarif paling kecil Rp 100.']);
        $this->addRate('1.000', '2027-01-01')->assertSessionHasErrors([
            'amount' => 'Tarif harus bilangan bulat rupiah, tanpa koma atau titik.',
        ]);
    }

    // F11-03
    public function test_two_rates_cannot_share_an_effective_date(): void
    {
        $this->addRate(1000, '2026-11-01')
            ->assertSessionHasErrors(['effective_from' => 'Sudah ada tarif dengan tanggal berlaku itu.']);

        $this->addRate(1000, '2027-01-01')->assertSessionHasNoErrors();
        $this->addRate(2000, '2027-01-01')->assertSessionHasErrors('effective_from');

        $this->assertSame(2, $this->rateCount());
    }

    // F11-03
    public function test_another_housing_estate_can_use_the_same_effective_date(): void
    {
        $this->context->run(Tenant::factory()->create(), function (): void {
            $type = DuesType::factory()->create();
            DuesRate::factory()->for($type, 'duesType')->create(['amount' => 700, 'effective_from' => '2027-01-01']);
        });

        $this->addRate(1000, '2027-01-01')->assertSessionHasNoErrors();

        $this->assertSame(2, $this->rateCount());
    }

    // F11-04
    public function test_rate_cannot_take_effect_in_or_before_a_closed_month(): void
    {
        $this->inTenant(fn () => BookClosing::factory()->create(['month' => '2026-11']));

        $message = 'Tanggal berlaku jatuh di bulan yang sudah tutup buku.';

        $this->addRate(1000, '2026-11-16')->assertSessionHasErrors(['effective_from' => $message]);
        $this->addRate(1000, '2026-11-30')->assertSessionHasErrors(['effective_from' => $message]);
        $this->addRate(1000, '2026-10-15')->assertSessionHasErrors(['effective_from' => $message]);
        $this->assertSame(1, $this->rateCount());

        // Bulan pertama yang masih terbuka boleh.
        $this->addRate(1000, '2026-12-01')->assertSessionHasNoErrors();
        $this->assertSame(2, $this->rateCount());

        $this->get(self::SETTINGS)->assertInertia(fn (Assert $page) => $page->where('rates.last_closed_month', '2026-11'));
    }

    // F11-04
    public function test_closed_months_of_another_housing_estate_do_not_block(): void
    {
        $this->context->run(Tenant::factory()->create(), fn () => BookClosing::factory()->create(['month' => '2026-12']));

        $this->addRate(1000, '2026-11-25')->assertSessionHasNoErrors();
    }

    public function test_backdated_rate_in_an_open_month_is_allowed(): void
    {
        $this->addRate(750, '2026-11-10')->assertSessionHasNoErrors();

        $this->inTenant(fn () => $this->assertSame(750, $this->app->make(BalanceService::class)->rateOn('2026-11-12')));
    }

    public function test_first_rate_creates_the_jimpitan_dues_type_when_missing(): void
    {
        Tenant::factory()->create(['slug' => 'perumahan-baru']);
        $newTenant = Tenant::query()->where('slug', 'perumahan-baru')->sole();
        $admin = User::factory()->forTenant($newTenant)->create(['roles' => [Role::Admin->value]]);

        $this->actingAs($admin);

        $this->get('/perumahan-baru/admin/pengaturan')->assertInertia(fn (Assert $page) => $page
            ->where('rates.current', null)
            ->where('rates.history', [])
        );

        $this->post('/perumahan-baru/admin/pengaturan/tarif', ['amount' => 500, 'effective_from' => '2026-12-01'])
            ->assertSessionHasNoErrors();

        $this->context->run($newTenant, function (): void {
            $this->assertSame('jimpitan', DuesType::query()->sole()->code);
            $this->assertSame(500, DuesRate::query()->sole()->amount);
        });

        // Perumahan lain tidak berubah.
        $this->assertSame(1, $this->rateCount());
    }

    public function test_only_admins_can_add_rates(): void
    {
        $this->actingAs(User::factory()->forTenant($this->tenant)->treasurer()->create());
        $this->addRate(1000, '2027-01-01')->assertForbidden();

        auth()->logout();
        $this->addRate(1000, '2027-01-01')->assertRedirect('/griya-demo/login');

        $this->assertSame(1, $this->rateCount());
    }
}
