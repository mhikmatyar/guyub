<?php

namespace Tests\Feature\Admin;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\House;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Import\SpreadsheetReader;
use App\Support\HouseCode;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * T-68: format kode rumah per perumahan — blok-nomor ("A-07", bawaan) atau nomor saja ("165").
 */
class HouseCodeFormatTest extends TestCase
{
    use RefreshDatabase;

    private const SETTINGS = '/griya-demo/admin/pengaturan';

    private const FORMAT = '/griya-demo/admin/pengaturan/kode-rumah';

    private const HOUSES = '/griya-demo/admin/rumah';

    private Tenant $tenant;

    private TenantContext $context;

    private User $admin;

    /** @var list<string> */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('local');
        $this->travelTo('2026-11-20 10:00:00');

        $this->tenant = Tenant::factory()->create(['slug' => 'griya-demo', 'go_live_date' => '2026-11-01']);
        $this->context = $this->app->make(TenantContext::class);
        $this->admin = User::factory()->forTenant($this->tenant)->create(['roles' => [Role::Admin->value]]);

        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    private function inTenant(callable $callback): mixed
    {
        return $this->context->run($this->tenant, $callback);
    }

    private function house(string $block, string $number): House
    {
        return $this->inTenant(fn () => House::factory()->create(['block' => $block, 'number' => $number]));
    }

    /**
     * @return array<string, string> kode → blok
     */
    private function codes(): array
    {
        return $this->inTenant(fn () => House::query()->orderBy('id')->pluck('block', 'code')->all());
    }

    private function useNumbers(): void
    {
        $this->from(self::SETTINGS)->post(self::FORMAT, ['format' => HouseCode::FORMAT_NUMBER])->assertSessionHasNoErrors();
        $this->tenant->refresh();
    }

    public function test_block_number_is_the_default_format(): void
    {
        $this->get(self::SETTINGS)->assertInertia(fn (Assert $page) => $page->where('houseCode.format', 'block_number'));

        $this->house('A', '07');
        $this->assertSame(['A-07' => 'A'], $this->codes());
    }

    public function test_admin_switches_to_numbers_only_and_all_codes_are_recalculated(): void
    {
        $this->house('1', '07');
        $this->house('1', '165');
        $this->house('2', '12A');

        $this->from(self::SETTINGS)->post(self::FORMAT, ['format' => 'number'])
            ->assertRedirect(self::SETTINGS)
            ->assertSessionHas('status', 'Kode rumah sekarang memakai nomor saja. Blok bisa diganti tanpa mengubah kode rumah.');

        // "07" kehilangan nol di depannya; blok tetap tersimpan untuk pengelompokan.
        $this->assertSame(['7' => '1', '165' => '1', '12A' => '2'], $this->codes());
        $this->assertSame('7', $this->inTenant(fn () => House::query()->where('code', '7')->sole()->number));

        $this->tenant->refresh();
        $this->assertSame('number', HouseCode::formatOf($this->tenant));
        $this->get(self::SETTINGS)->assertInertia(fn (Assert $page) => $page->where('houseCode.format', 'number'));

        $log = $this->inTenant(fn () => AuditLog::query()->where('action', 'tenant.house_code_format_changed')->sole());
        $this->assertSame(['house_code_format' => 'block_number'], $log->old_values);
        $this->assertSame(['house_code_format' => 'number'], $log->new_values);
        $this->assertSame($this->admin->id, $log->actor_id);

        // Kembali ke blok-nomor: nomor angka kembali dua digit.
        $this->from(self::SETTINGS)->post(self::FORMAT, ['format' => 'block_number'])->assertSessionHasNoErrors();
        $this->assertSame(['1-07' => '1', '1-165' => '1', '2-12A' => '2'], $this->codes());
    }

    public function test_switching_is_refused_while_numbers_repeat_across_blocks(): void
    {
        $this->house('1', '12');
        $this->house('2', '012');
        $this->house('3', '20');

        $this->from(self::SETTINGS)->post(self::FORMAT, ['format' => 'number'])
            ->assertRedirect(self::SETTINGS)
            ->assertSessionHasErrors(['format' => 'Belum bisa memakai nomor saja: ada nomor rumah yang kembar, yaitu 12 (Blok 1, Blok 2). Ubah dulu nomornya supaya tidak ada yang sama.']);

        // Tidak ada yang berubah (rumah uji dibuat langsung, jadi "012" tersimpan apa adanya).
        $this->assertSame(['1-12' => '1', '2-012' => '2', '3-20' => '3'], $this->codes());
        $this->assertSame('block_number', HouseCode::formatOf($this->tenant->refresh()));
        $this->assertSame(0, $this->inTenant(fn () => AuditLog::query()->count()));
    }

    public function test_choosing_the_current_format_changes_nothing(): void
    {
        $this->from(self::SETTINGS)->post(self::FORMAT, ['format' => 'block_number'])
            ->assertSessionHas('status', 'Format kode rumah tidak berubah.');

        $this->from(self::SETTINGS)->post(self::FORMAT, ['format' => 'nomor'])->assertSessionHasErrors('format');
        $this->assertSame(0, $this->inTenant(fn () => AuditLog::query()->count()));
    }

    public function test_with_numbers_only_the_number_must_be_unique_and_the_block_can_change(): void
    {
        $this->useNumbers();

        $this->from(self::HOUSES)->post(self::HOUSES, ['block' => '1', 'number' => '0165'])->assertSessionHasNoErrors();
        $this->assertSame(['165' => '1'], $this->codes());

        // Nomor yang sama di blok lain ditolak.
        $this->from(self::HOUSES)->post(self::HOUSES, ['block' => '2', 'number' => '165'])
            ->assertSessionHasErrors(['number' => 'Nomor rumah 165 sudah dipakai. Di perumahan ini nomor rumah tidak boleh kembar, walau bloknya beda.']);

        // Pindah blok: kode (dan stiker QR) tetap.
        $house = $this->inTenant(fn () => House::query()->sole());
        $this->from(self::HOUSES)->put(self::HOUSES.'/'.$house->id, ['block' => '3', 'number' => '165'])->assertSessionHasNoErrors();

        $this->assertSame(['165' => '3'], $this->codes());
    }

    public function test_import_uses_the_numbers_only_format(): void
    {
        $this->useNumbers();
        $this->house('1', '7');

        $path = tempnam(sys_get_temp_dir(), 'guyub-test-').'.xlsx';
        $this->tempFiles[] = $path;
        (new SpreadsheetReader)->writeXlsx($path, [
            ['Blok', 'Nomor', 'Nama Penghuni', 'No HP', 'Mulai Menghuni', 'Catatan'],
            ['1', '165', 'Bp Mirza', '', '', ''],
            ['2', '0166', 'Bu Sari', '', '', ''],
            ['3', '165', 'Pak Kembar', '', '', ''],
            ['2', '007', 'Pak Tujuh', '', '', ''],
        ]);
        $file = new UploadedFile($path, 'rumah.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $preview = $this->from(self::HOUSES.'/import')->post(self::HOUSES.'/import/periksa', ['file' => $file])->getSession()->get('import_preview');
        $result = $this->post(self::HOUSES.'/import', ['token' => $preview['token'], 'extension' => $preview['extension']])->getSession()->get('import_result');

        // 0166 → 166; 165 kembar di blok lain → gagal; 007 = rumah 7 yang sudah ada → dilewati.
        $this->assertSame(['7' => '1', '165' => '1', '166' => '2'], $this->codes());
        $this->assertSame(['total' => 4, 'new' => 2, 'residents' => 2, 'skipped' => 1, 'errors' => 1], $result['summary']);
        $this->assertSame(['165'], array_column($result['failed'], 'code'));
    }

    public function test_only_admins_can_change_the_format(): void
    {
        $treasurer = User::factory()->forTenant($this->tenant)->create(['roles' => [Role::Treasurer->value]]);

        $this->actingAs($treasurer)->post(self::FORMAT, ['format' => 'number'])->assertForbidden();
        $this->assertSame('block_number', HouseCode::formatOf($this->tenant->refresh()));
    }
}
