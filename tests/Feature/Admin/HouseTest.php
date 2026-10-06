<?php

namespace Tests\Feature\Admin;

use App\Enums\Role;
use App\Models\House;
use App\Models\Occupancy;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HouseTest extends TestCase
{
    use RefreshDatabase;

    private const HOUSES = '/griya-demo/admin/rumah';

    private Tenant $tenant;

    private TenantContext $context;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo('2026-11-20 10:00:00');

        $this->tenant = Tenant::factory()->create(['slug' => 'griya-demo', 'go_live_date' => '2026-11-01']);
        $this->context = $this->app->make(TenantContext::class);

        $this->actingAs(User::factory()->forTenant($this->tenant)->create(['roles' => [Role::Admin->value]]));
    }

    private function inTenant(callable $callback): mixed
    {
        return $this->context->run($this->tenant, $callback);
    }

    private function house(string $block, string $number, array $attributes = []): House
    {
        return $this->inTenant(fn () => House::factory()->create(['block' => $block, 'number' => $number, ...$attributes]));
    }

    private function add(array $data)
    {
        return $this->from(self::HOUSES)->post(self::HOUSES, $data);
    }

    /**
     * @return list<string>
     */
    private function codes(): array
    {
        return $this->inTenant(fn () => House::query()->orderBy('code')->pluck('code')->all());
    }

    // F02-01
    public function test_admin_adds_a_house_and_the_code_is_derived(): void
    {
        $this->add(['block' => 'a', 'number' => '07', 'notes' => 'Rumah pojok'])
            ->assertRedirect(self::HOUSES)
            ->assertSessionHas('status', 'Rumah A-07 ditambahkan.');

        $house = $this->inTenant(fn () => House::query()->sole());

        $this->assertSame('A', $house->block);
        $this->assertSame('07', $house->number);
        $this->assertSame('A-07', $house->code);
        $this->assertSame('Rumah pojok', $house->notes);
        $this->assertSame($this->tenant->id, $house->tenant_id);
    }

    // F02-01
    public function test_numeric_house_numbers_are_padded_to_two_digits(): void
    {
        $this->add(['block' => 'A', 'number' => '7'])->assertSessionHasNoErrors();
        $this->add(['block' => 'A', 'number' => '007'])->assertSessionHasErrors(['number' => 'Rumah A-07 sudah ada.']);
        $this->add(['block' => 'A', 'number' => '112'])->assertSessionHasNoErrors();
        $this->add(['block' => 'A', 'number' => '12a'])->assertSessionHasNoErrors();

        $this->assertSame(['A-07', 'A-112', 'A-12A'], $this->codes());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidHouses(): array
    {
        return [
            'blok kosong' => [['block' => '', 'number' => '07'], 'block'],
            'nomor kosong' => [['block' => 'A', 'number' => ''], 'number'],
            'hanya spasi' => [['block' => '   ', 'number' => '  '], 'block'],
            'blok berspasi' => [['block' => 'A B', 'number' => '07'], 'block'],
            'nomor bersimbol' => [['block' => 'A', 'number' => '7/8'], 'number'],
            'tag html' => [['block' => '<b>', 'number' => '07'], 'block'],
            'blok terlalu panjang' => [['block' => 'ABCDEFGHIJK', 'number' => '07'], 'block'],
            'catatan terlalu panjang' => [['block' => 'A', 'number' => '07', 'notes' => 'x'], 'notes'],
        ];
    }

    // F02-02
    #[DataProvider('invalidHouses')]
    public function test_invalid_house_is_rejected(array $data, string $field): void
    {
        if ($field === 'notes') {
            $data['notes'] = str_repeat('x', 501);
        }

        $this->add($data)->assertRedirect(self::HOUSES)->assertSessionHasErrors($field);

        $this->assertSame([], $this->codes());
    }

    // F02-02
    public function test_required_messages_are_in_indonesian(): void
    {
        $this->add(['block' => '', 'number' => ''])->assertSessionHasErrors([
            'block' => 'Blok wajib diisi.',
            'number' => 'Nomor rumah wajib diisi.',
        ]);
    }

    // F02-03
    public function test_duplicate_house_is_rejected(): void
    {
        $this->house('A', '07');

        $this->add(['block' => 'A', 'number' => '07'])->assertSessionHasErrors(['number' => 'Rumah A-07 sudah ada.']);
        $this->add(['block' => 'a', 'number' => ' 7 '])->assertSessionHasErrors(['number' => 'Rumah A-07 sudah ada.']);

        $this->assertSame(['A-07'], $this->codes());
    }

    // F02-03
    public function test_same_code_is_allowed_in_another_housing_estate(): void
    {
        $this->context->run(Tenant::factory()->create(), fn () => House::factory()->create(['block' => 'A', 'number' => '07']));

        $this->add(['block' => 'A', 'number' => '07'])->assertSessionHasNoErrors();

        $this->assertSame(['A-07'], $this->codes());
    }

    // F02-04
    public function test_admin_edits_a_house(): void
    {
        $house = $this->house('A', '07');
        $this->house('A', '08');

        $this->from(self::HOUSES)->put(self::HOUSES.'/'.$house->id, ['block' => 'A', 'number' => '07', 'notes' => 'Dekat pos ronda'])
            ->assertRedirect(self::HOUSES)
            ->assertSessionHas('status', 'Rumah A-07 diperbarui.');

        $this->assertSame('Dekat pos ronda', $this->inTenant(fn () => $house->fresh()->notes));

        // Pindah blok/nomor ikut mengubah kode; bentrok dengan rumah lain ditolak.
        $this->from(self::HOUSES)->put(self::HOUSES.'/'.$house->id, ['block' => 'B', 'number' => '1', 'notes' => ''])->assertSessionHasNoErrors();
        $this->assertSame('B-01', $this->inTenant(fn () => $house->fresh()->code));
        $this->assertNull($this->inTenant(fn () => $house->fresh()->notes));

        $this->from(self::HOUSES)->put(self::HOUSES.'/'.$house->id, ['block' => 'A', 'number' => '08'])
            ->assertSessionHasErrors(['number' => 'Rumah A-08 sudah ada.']);
        $this->assertSame(['A-08', 'B-01'], $this->codes());
    }

    // F02-04
    public function test_list_can_be_filtered_by_block(): void
    {
        $this->house('A', '10');
        $this->house('A', '02');
        $this->house('B', '01');
        $this->house('C', '01');

        $this->get(self::HOUSES)->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Houses/Index')
            ->where('houses.data', fn ($houses) => collect($houses)->pluck('code')->all() === ['A-02', 'A-10', 'B-01', 'C-01'])
            ->where('blocks', ['A', 'B', 'C'])
            ->where('totalHouses', 4)
            ->where('filters', ['blok' => '', 'cari' => ''])
        );

        $this->get(self::HOUSES.'?blok=b')->assertInertia(fn (Assert $page) => $page
            ->where('houses.data', fn ($houses) => collect($houses)->pluck('code')->all() === ['B-01'])
            ->where('houses.total', 1)
            ->where('filters.blok', 'B')
            ->where('totalHouses', 4)
        );

        $this->get(self::HOUSES.'?blok=Z')->assertInertia(fn (Assert $page) => $page->where('houses.data', []));
    }

    public function test_list_shows_the_current_occupant_only(): void
    {
        $occupied = $this->house('A', '01');
        $vacated = $this->house('A', '02');
        $this->house('A', '03');

        $this->inTenant(function () use ($occupied, $vacated): void {
            Occupancy::factory()->for($occupied)->between('2026-01-01', '2026-10-31')->create(['resident_name' => 'Pak Lama']);
            Occupancy::factory()->for($occupied)->between('2026-11-05')->create(['resident_name' => 'Pak Baru']);
            Occupancy::factory()->for($vacated)->between('2026-01-01', '2026-11-19')->create(['resident_name' => 'Pak Pindah']);
        });

        $this->get(self::HOUSES)->assertInertia(fn (Assert $page) => $page
            ->where('houses.data.0.occupant.name', 'Pak Baru')
            ->where('houses.data.0.occupant.since', '2026-11-05')
            ->where('houses.data.1.occupant', null)
            ->where('houses.data.2.occupant', null)
        );
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function searches(): array
    {
        return [
            'kode lengkap' => ['A-07', ['A-07']],
            'kode tanpa strip' => ['a07', ['A-07']],
            'kode tanpa nol' => ['A7', ['A-07', 'A-70']],
            'nomor saja' => ['7', ['A-07', 'A-70', 'B-07']],
            'nama penghuni' => ['santoso', ['B-07']],
            'tidak ada' => ['zzz', []],
            'karakter wildcard' => ['%', []],
        ];
    }

    #[DataProvider('searches')]
    public function test_list_can_be_searched_by_code_number_or_resident(string $term, array $expected): void
    {
        $this->house('A', '07');
        $this->house('A', '70');
        $this->house('A', '17');
        $withResident = $this->house('B', '07');
        $this->inTenant(fn () => Occupancy::factory()->for($withResident)->between('2026-01-01')->create(['resident_name' => 'Pak Budi Santoso']));

        $this->get(self::HOUSES.'?cari='.urlencode($term))->assertInertia(fn (Assert $page) => $page
            ->where('houses.data', fn ($houses) => collect($houses)->pluck('code')->all() === $expected)
        );
    }

    public function test_list_is_paginated(): void
    {
        $this->inTenant(function (): void {
            foreach (range(1, 55) as $number) {
                House::factory()->create(['block' => 'A', 'number' => str_pad((string) $number, 2, '0', STR_PAD_LEFT)]);
            }
        });

        $this->get(self::HOUSES)->assertInertia(fn (Assert $page) => $page
            ->has('houses.data', 50)
            ->where('houses.total', 55)
            ->where('houses.data.0.code', 'A-01')
            ->where('houses.next_page_url', fn (?string $url) => $url !== null && str_contains($url, 'page=2'))
        );

        $this->get(self::HOUSES.'?blok=A&page=2')->assertInertia(fn (Assert $page) => $page
            ->has('houses.data', 5)
            ->where('houses.data.4.code', 'A-55')
            ->where('houses.prev_page_url', fn (?string $url) => $url !== null && str_contains($url, 'blok=A'))
        );
    }

    public function test_admin_deletes_an_empty_house_but_not_one_with_resident_history(): void
    {
        $empty = $this->house('A', '01');
        $withHistory = $this->house('A', '02');
        $this->inTenant(fn () => Occupancy::factory()->for($withHistory)->between('2026-01-01', '2026-06-30')->create());

        $this->from(self::HOUSES)->delete(self::HOUSES.'/'.$empty->id)
            ->assertRedirect(self::HOUSES)
            ->assertSessionHas('status', 'Rumah A-01 dihapus.');

        $this->from(self::HOUSES)->delete(self::HOUSES.'/'.$withHistory->id)
            ->assertRedirect(self::HOUSES)
            ->assertSessionHasErrors(['house' => 'Rumah A-02 sudah punya riwayat penghuni, jadi tidak bisa dihapus.']);

        $this->assertSame(['A-02'], $this->codes());
        $this->assertSame(1, $this->inTenant(fn () => Occupancy::query()->count()));
    }

    public function test_houses_of_another_housing_estate_cannot_be_seen_or_changed(): void
    {
        $foreign = $this->context->run(
            Tenant::factory()->create(['slug' => 'perumahan-lain']),
            fn () => House::factory()->create(['block' => 'Z', 'number' => '99', 'notes' => 'Milik perumahan lain']),
        );

        $this->get(self::HOUSES)->assertInertia(fn (Assert $page) => $page->where('houses.data', [])->where('blocks', []));

        $this->put(self::HOUSES.'/'.$foreign->id, ['block' => 'A', 'number' => '01'])->assertNotFound();
        $this->delete(self::HOUSES.'/'.$foreign->id)->assertNotFound();

        $this->assertSame('Z-99', House::withoutGlobalScopes()->findOrFail($foreign->id)->code);
    }

    public function test_only_admins_can_manage_houses(): void
    {
        $house = $this->house('A', '01');

        $this->actingAs(User::factory()->forTenant($this->tenant)->treasurer()->create());

        $this->get(self::HOUSES)->assertForbidden();
        $this->add(['block' => 'A', 'number' => '02'])->assertForbidden();
        $this->put(self::HOUSES.'/'.$house->id, ['block' => 'A', 'number' => '09'])->assertForbidden();
        $this->delete(self::HOUSES.'/'.$house->id)->assertForbidden();

        auth()->logout();

        $this->get(self::HOUSES)->assertRedirect('/griya-demo/login');
        $this->add(['block' => 'A', 'number' => '02'])->assertRedirect('/griya-demo/login');

        $this->assertSame(['A-01'], $this->codes());
    }
}
