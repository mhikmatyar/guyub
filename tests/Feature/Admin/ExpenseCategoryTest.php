<?php

namespace Tests\Feature\Admin;

use App\Enums\Role;
use App\Models\CashTransaction;
use App\Models\ExpenseCategory;
use App\Models\PolicyNote;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ExpenseCategoryTest extends TestCase
{
    use RefreshDatabase;

    private const CATEGORIES = '/griya-demo/admin/kategori';

    private const NOTES = '/griya-demo/admin/catatan-kebijakan';

    private Tenant $tenant;

    private TenantContext $context;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo('2026-10-06 10:00:00');

        $this->tenant = Tenant::factory()->create(['slug' => 'griya-demo']);
        $this->context = $this->app->make(TenantContext::class);

        $this->actingAs(User::factory()->forTenant($this->tenant)->create(['roles' => [Role::Admin->value]]));
    }

    private function inTenant(callable $callback): mixed
    {
        return $this->context->run($this->tenant, $callback);
    }

    private function category(string $name, int $sort = 1, bool $active = true): ExpenseCategory
    {
        return $this->inTenant(fn () => ExpenseCategory::factory()->create(['name' => $name, 'sort' => $sort, 'is_active' => $active]));
    }

    private function add(mixed $name)
    {
        return $this->from(self::CATEGORIES)->post(self::CATEGORIES, ['name' => $name]);
    }

    private function edit(ExpenseCategory $category, array $data)
    {
        return $this->from(self::CATEGORIES)->put(self::CATEGORIES."/{$category->id}", ['name' => $category->name, ...$data]);
    }

    private function addNote(mixed $body, mixed $effectiveFrom)
    {
        return $this->from(self::CATEGORIES)->post(self::NOTES, ['body' => $body, 'effective_from' => $effectiveFrom]);
    }

    /**
     * @return list<string>
     */
    private function names(): array
    {
        return $this->inTenant(fn () => ExpenseCategory::query()->orderBy('sort')->orderBy('id')->pluck('name')->all());
    }

    // F17-01
    public function test_admin_adds_renames_and_deactivates_a_category_and_old_transactions_keep_it(): void
    {
        $this->category('Pembangunan fasum', 1);

        $this->add('  Kebersihan  ')
            ->assertRedirect(self::CATEGORIES)
            ->assertSessionHas('status', 'Kategori Kebersihan ditambahkan.');

        $category = $this->inTenant(fn () => ExpenseCategory::query()->where('name', 'Kebersihan')->sole());

        $this->assertTrue($category->is_active);
        $this->assertSame(2, $category->sort);
        $this->assertSame($this->tenant->id, $category->tenant_id);

        $expense = $this->inTenant(fn () => CashTransaction::factory()->expense($category)->create(['amount' => 75000]));

        $this->edit($category, ['name' => 'Kebersihan lingkungan'])
            ->assertRedirect(self::CATEGORIES)
            ->assertSessionHas('status', 'Kategori Kebersihan lingkungan diperbarui.');
        $this->edit($category->refresh(), ['is_active' => false])
            ->assertSessionHas('status', 'Kategori Kebersihan lingkungan dinonaktifkan. Transaksi lama tetap memakai kategori ini.');

        $category->refresh();

        $this->assertSame('Kebersihan lingkungan', $category->name);
        $this->assertFalse($category->is_active);

        // Transaksi lama tetap berkategori, dengan nama terbaru.
        $expense = $this->inTenant(fn () => $expense->fresh()->load('expenseCategory'));
        $this->assertSame($category->id, $expense->expense_category_id);
        $this->assertSame('Kebersihan lingkungan', $expense->expenseCategory->name);

        $this->get(self::CATEGORIES)->assertInertia(fn (Assert $page) => $page
            ->component('Admin/ExpenseCategories')
            ->has('categories', 2)
            ->where('categories.1.name', 'Kebersihan lingkungan')
            ->where('categories.1.is_active', false)
            ->where('categories.1.is_system', false)
            ->where('categories.1.transactions_count', 1));

        $this->edit($category, ['is_active' => true])->assertSessionHas('status', 'Kategori Kebersihan lingkungan diaktifkan lagi.');
        $this->assertTrue($category->fresh()->is_active);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidNames(): array
    {
        return ['kosong' => [''], 'hanya spasi' => ['   '], 'terlalu panjang' => [str_repeat('a', 61)], 'bukan teks' => [['a']]];
    }

    // F17-02
    #[DataProvider('invalidNames')]
    public function test_invalid_category_name_is_rejected(mixed $name): void
    {
        $category = $this->category('Lainnya');

        $this->add($name)->assertRedirect(self::CATEGORIES)->assertSessionHasErrors('name');
        $this->edit($category, ['name' => $name])->assertSessionHasErrors('name');

        $this->assertSame(['Lainnya'], $this->names());
    }

    // F17-02
    public function test_duplicate_category_name_is_rejected(): void
    {
        $first = $this->category('Konsumsi ronda', 1);
        $second = $this->category('Lainnya', 2);

        $this->add('Konsumsi ronda')->assertSessionHasErrors(['name' => 'Sudah ada kategori dengan nama itu.']);
        $this->add('konsumsi RONDA')->assertSessionHasErrors('name');
        $this->add(' Konsumsi ronda ')->assertSessionHasErrors('name');
        $this->edit($second, ['name' => 'Konsumsi ronda'])->assertSessionHasErrors('name');

        // Menyimpan ulang namanya sendiri bukan duplikat.
        $this->edit($first, ['name' => 'Konsumsi ronda'])->assertSessionHasNoErrors();

        $this->assertSame(['Konsumsi ronda', 'Lainnya'], $this->names());
    }

    // F17-02
    public function test_empty_name_message_is_in_indonesian_and_same_name_is_allowed_elsewhere(): void
    {
        $this->context->run(Tenant::factory()->create(['slug' => 'lain']), fn () => ExpenseCategory::factory()->create(['name' => 'Kebersihan']));

        $this->add('')->assertSessionHasErrors(['name' => 'Nama kategori wajib diisi.']);
        $this->add('Kebersihan')->assertSessionHasNoErrors();
    }

    public function test_loan_repayment_category_cannot_be_renamed_or_deactivated(): void
    {
        $category = $this->category(ExpenseCategory::LOAN_REPAYMENT);

        $this->edit($category, ['name' => 'Bayar utang'])->assertSessionHasErrors('name');
        $this->edit($category, ['is_active' => false])->assertSessionHasErrors('name');

        $category->refresh();

        $this->assertSame('Pengembalian pinjaman', $category->name);
        $this->assertTrue($category->is_active);
        $this->get(self::CATEGORIES)->assertInertia(fn (Assert $page) => $page->where('categories.0.is_system', true));
    }

    public function test_admin_reorders_categories(): void
    {
        $a = $this->category('Fasum', 1);
        $b = $this->category('Konsumsi', 2);
        $c = $this->category('Lainnya', 3);

        $reorder = fn (array $ids) => $this->from(self::CATEGORIES)->put(self::CATEGORIES.'/urutan', ['ids' => $ids]);

        $reorder([$c->id, $a->id, $b->id])
            ->assertRedirect(self::CATEGORIES)
            ->assertSessionHas('status', 'Urutan kategori tersimpan.');
        $this->assertSame(['Lainnya', 'Fasum', 'Konsumsi'], $this->names());

        $this->get(self::CATEGORIES)->assertInertia(fn (Assert $page) => $page
            ->where('categories.0.name', 'Lainnya')
            ->where('categories.2.name', 'Konsumsi'));

        // Daftar tidak lengkap, berisi id asing, atau dobel ditolak.
        $other = $this->context->run(Tenant::factory()->create(['slug' => 'lain']), fn () => ExpenseCategory::factory()->create());

        $reorder([$a->id, $b->id])->assertSessionHasErrors('ids');
        $reorder([$a->id, $b->id, $c->id, $other->id])->assertSessionHasErrors('ids');
        $reorder([$a->id, $a->id, $b->id, $c->id])->assertSessionHasErrors();
        $reorder([])->assertSessionHasErrors('ids');

        $this->assertSame(['Lainnya', 'Fasum', 'Konsumsi'], $this->names());
    }

    // F17-03
    public function test_admin_adds_a_policy_note_that_becomes_the_current_one(): void
    {
        $this->addNote('  Mulai Okt 2026, ±80% jimpitan untuk pembangunan fasum sesuai rapat warga.  ', '2026-10-01')
            ->assertRedirect(self::CATEGORIES)
            ->assertSessionHas('status');

        $note = $this->inTenant(fn () => PolicyNote::query()->sole());

        $this->assertSame('Mulai Okt 2026, ±80% jimpitan untuk pembangunan fasum sesuai rapat warga.', $note->body);
        $this->assertSame('2026-10-01', $note->effective_from->toDateString());
        $this->assertSame($this->tenant->id, $note->tenant_id);

        $this->get(self::CATEGORIES)->assertInertia(fn (Assert $page) => $page
            ->has('policyNotes', 1)
            ->where('policyNotes.0.status', 'current')
            ->where('policyNotes.0.effective_from', '2026-10-01'));
    }

    // F17-04
    public function test_new_policy_note_keeps_the_old_ones_in_the_history(): void
    {
        $this->addNote('Semua dana untuk konsumsi ronda.', '2026-07-01');
        $this->addNote('Mulai Okt 2026, ±80% untuk fasum.', '2026-10-01');
        $this->addNote('Mulai Jan 2027, ±50% untuk fasum.', '2027-01-01');

        $this->assertSame(3, $this->inTenant(fn () => PolicyNote::query()->count()));
        $this->assertSame('Semua dana untuk konsumsi ronda.', $this->inTenant(fn () => PolicyNote::query()->orderBy('id')->first()->body));

        $this->get(self::CATEGORIES)->assertInertia(fn (Assert $page) => $page
            ->has('policyNotes', 3)
            ->where('policyNotes.0.status', 'upcoming')
            ->where('policyNotes.0.body', 'Mulai Jan 2027, ±50% untuk fasum.')
            ->where('policyNotes.1.status', 'current')
            ->where('policyNotes.1.body', 'Mulai Okt 2026, ±80% untuk fasum.')
            ->where('policyNotes.2.status', 'past')
            ->where('policyNotes.2.body', 'Semua dana untuk konsumsi ronda.'));

        // Koreksi di tanggal yang sama: catatan terbaru yang berlaku, yang lama tetap tersimpan.
        $this->addNote('Mulai Okt 2026, ±75% untuk fasum.', '2026-10-01');

        $this->get(self::CATEGORIES)->assertInertia(fn (Assert $page) => $page
            ->has('policyNotes', 4)
            ->where('policyNotes.1.status', 'current')
            ->where('policyNotes.1.body', 'Mulai Okt 2026, ±75% untuk fasum.')
            ->where('policyNotes.2.status', 'past'));
    }

    /**
     * @return array<string, array{mixed, mixed, string}>
     */
    public static function invalidNotes(): array
    {
        return [
            'isi kosong' => ['', '2026-10-01', 'body'],
            'isi terlalu panjang' => [str_repeat('a', 1001), '2026-10-01', 'body'],
            'tanpa tanggal' => ['Catatan', '', 'effective_from'],
            'tanggal salah' => ['Catatan', '01/10/2026', 'effective_from'],
        ];
    }

    #[DataProvider('invalidNotes')]
    public function test_invalid_policy_note_is_rejected(mixed $body, mixed $effectiveFrom, string $field): void
    {
        $this->addNote($body, $effectiveFrom)->assertRedirect(self::CATEGORIES)->assertSessionHasErrors($field);

        $this->assertSame(0, $this->inTenant(fn () => PolicyNote::query()->count()));
    }

    public function test_data_of_another_housing_estate_is_neither_shown_nor_changed(): void
    {
        $other = Tenant::factory()->create(['slug' => 'lain']);
        $foreign = $this->context->run($other, function (): ExpenseCategory {
            PolicyNote::factory()->create();

            return ExpenseCategory::factory()->create(['name' => 'Punya tetangga']);
        });

        $this->get(self::CATEGORIES)->assertInertia(fn (Assert $page) => $page
            ->where('categories', [])
            ->where('policyNotes', []));

        $this->put(self::CATEGORIES."/{$foreign->id}", ['name' => 'Diubah', 'is_active' => false])->assertNotFound();

        $foreign = $this->context->run($other, fn () => $foreign->fresh());
        $this->assertSame('Punya tetangga', $foreign->name);
        $this->assertTrue($foreign->is_active);
    }

    public function test_only_admins_can_manage_categories_and_policy_notes(): void
    {
        $category = $this->category('Lainnya');

        $attempts = fn () => [
            $this->get(self::CATEGORIES),
            $this->add('Baru'),
            $this->edit($category, ['name' => 'Diubah']),
            $this->put(self::CATEGORIES.'/urutan', ['ids' => [$category->id]]),
            $this->addNote('Catatan', '2026-10-01'),
        ];

        auth('web')->logout();
        $this->flushSession();
        $this->actingAs(User::factory()->forTenant($this->tenant)->treasurer()->create());

        foreach ($attempts() as $response) {
            $response->assertForbidden();
        }

        auth('web')->logout();
        $this->flushSession();

        foreach ($attempts() as $response) {
            $response->assertRedirect('/griya-demo/login');
        }

        $this->assertSame(['Lainnya'], $this->names());
        $this->assertSame(0, $this->inTenant(fn () => PolicyNote::query()->count()));
    }
}
