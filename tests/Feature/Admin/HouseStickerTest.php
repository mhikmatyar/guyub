<?php

namespace Tests\Feature\Admin;

use App\Enums\Role;
use App\Models\House;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ReportPdfService;
use App\Support\HouseQr;
use App\Support\Tenancy\TenantContext;
use chillerlan\QRCode\QRCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * T-69: stiker QR rumah untuk ditempel di tabung jimpitan.
 */
class HouseStickerTest extends TestCase
{
    use RefreshDatabase;

    private const STICKERS = '/griya-demo/admin/rumah/stiker-qr';

    private Tenant $tenant;

    private TenantContext $context;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->tenant = Tenant::factory()->create(['name' => 'Griya Demo', 'slug' => 'griya-demo']);
        $this->context = $this->app->make(TenantContext::class);
    }

    private function inTenant(callable $callback): mixed
    {
        return $this->context->run($this->tenant, $callback);
    }

    private function admin(): User
    {
        return User::factory()->forTenant($this->tenant)->create(['roles' => [Role::Admin->value]]);
    }

    public function test_sticker_content_is_a_link_with_the_house_code_and_estate_id(): void
    {
        $house = $this->inTenant(fn () => House::factory()->create(['block' => 'A', 'number' => '07']));

        $url = $this->inTenant(fn () => HouseQr::url($this->tenant, $house));

        $this->assertStringEndsWith('/griya-demo/ronda/input?rumah=A-07&p='.$this->tenant->id, $url);
        $this->assertStringNotContainsString('Pak', $url);

        // Gambar QR benar-benar terbaca kembali menjadi tautan yang sama.
        $png = HouseQr::png($url);
        $this->assertStringStartsWith('data:image/png;base64,', $png);
        $decoded = (new QRCode)->readFromBlob(base64_decode(substr($png, strlen('data:image/png;base64,'))));
        $this->assertSame($url, (string) $decoded);
    }

    public function test_admin_downloads_a_pdf_of_all_houses_or_one_block(): void
    {
        $this->inTenant(function (): void {
            House::factory()->create(['block' => 'A', 'number' => '01']);
            House::factory()->create(['block' => 'B', 'number' => '01']);
        });
        $this->actingAs($this->admin());

        $this->get(self::STICKERS)
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertDownload('stiker-qr-griya-demo.pdf');

        $this->get(self::STICKERS.'?blok=b')->assertOk()->assertDownload('stiker-qr-blok-b-griya-demo.pdf');

        // Blok yang tidak ada: kembali ke semua rumah.
        $this->get(self::STICKERS.'?blok=Z')->assertOk()->assertDownload('stiker-qr-griya-demo.pdf');
    }

    public function test_sticker_sheet_shows_the_code_and_estate_but_no_resident_data(): void
    {
        $html = $this->inTenant(fn () => view('reports.pdf.house-stickers', $this->app->make(ReportPdfService::class)->viewData([
            'block' => null,
            'stickers' => [
                ['code' => '165', 'block' => '1', 'qr' => 'data:image/png;base64,AAAA'],
                ['code' => '166', 'block' => '1', 'qr' => 'data:image/png;base64,BBBB'],
            ],
        ]))->render());

        $this->assertStringContainsString('>165<', $html);
        $this->assertStringContainsString('>166<', $html);
        $this->assertStringContainsString('Griya Demo', $html);
        $this->assertSame(2, substr_count($html, 'class="qr"'));

        $empty = $this->inTenant(fn () => view('reports.pdf.house-stickers', $this->app->make(ReportPdfService::class)->viewData([
            'block' => '3',
            'stickers' => [],
        ]))->render());
        $this->assertStringContainsString('Belum ada data rumah di blok 3.', $empty);
    }

    public function test_only_admins_can_print_stickers(): void
    {
        $this->get(self::STICKERS)->assertRedirect('/griya-demo/login');

        $treasurer = User::factory()->forTenant($this->tenant)->create(['roles' => [Role::Treasurer->value]]);
        $this->actingAs($treasurer)->get(self::STICKERS)->assertForbidden();
    }
}
