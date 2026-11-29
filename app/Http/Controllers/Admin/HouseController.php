<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveHouseRequest;
use App\Models\House;
use App\Models\Occupancy;
use App\Services\BalanceService;
use App\Services\HousePinService;
use App\Services\OccupancyService;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantUrl;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Master data rumah (F-02). Penghuni dikelola di halaman yang sama mulai T-18.
 */
class HouseController extends Controller
{
    private const PER_PAGE = 50;

    public function index(
        Request $request,
        TenantContext $context,
        BalanceService $balanceService,
        OccupancyService $occupancyService,
    ): Response {
        $today = CarbonImmutable::now($context->require()->timezone)->toDateString();
        $block = mb_strtoupper(trim((string) $request->query('blok', '')));
        $search = trim((string) $request->query('cari', ''));

        $houses = House::query()
            ->with(['occupancies' => fn ($query) => $query->activeOn($today)])
            ->when($block !== '', fn (Builder $query) => $query->where('block', $block))
            ->when($search !== '', fn (Builder $query) => $this->applySearch($query, $search))
            ->orderBy('block')
            // Nomor diurutkan seperti angka: 2 sebelum 10.
            ->orderByRaw('LENGTH(number), number')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // Saldo penghuni aktif di halaman ini, dihitung sekaligus (jumlah query tetap).
        $balances = $balanceService->balances($houses->getCollection()->flatMap->occupancies, $today);

        $houses->through(function (House $house) use ($balances): array {
            $occupancy = $house->occupancies->first();
            $balance = $occupancy === null ? null : $balances[$occupancy->id];

            return [
                'id' => $house->id,
                'block' => $house->block,
                'number' => $house->number,
                'code' => $house->code,
                'notes' => $house->notes,
                'occupant' => $occupancy === null ? null : [
                    'id' => $occupancy->id,
                    'name' => $occupancy->resident_name,
                    'phone' => $occupancy->phone,
                    'since' => $occupancy->starts_on->toDateString(),
                    'ends_on' => $occupancy->ends_on?->toDateString(),
                    'balance' => $balance->balance,
                    'status' => $balance->status->value,
                ],
            ];
        });

        return Inertia::render('Admin/Houses/Index', [
            'houses' => $houses,
            'filters' => ['blok' => $block, 'cari' => $search],
            'blocks' => House::query()->distinct()->orderBy('block')->pluck('block'),
            'totalHouses' => House::query()->count(),
            'today' => $today,
            'earliestDate' => $occupancyService->lastClosedDay()?->addDay()->toDateString(),
        ]);
    }

    /**
     * Rincian satu rumah: penghuni sekarang dan riwayat semua periode beserta saldo akhirnya.
     */
    public function show(House $house, TenantContext $context, BalanceService $balanceService): Response
    {
        $today = CarbonImmutable::now($context->require()->timezone)->toDateString();
        $occupancies = $house->occupancies()->orderByDesc('starts_on')->get();
        $balances = $balanceService->balances($occupancies, $today);

        return Inertia::render('Admin/Houses/Show', [
            'house' => [
                'id' => $house->id,
                'code' => $house->code,
                'notes' => $house->notes,
                'hasPin' => $house->info_pin_hash !== null,
                'pinSetAt' => $house->info_pin_set_at?->format('d/m/Y H:i'),
            ],
            // PIN baru hanya muncul sekali, tepat setelah dibuat.
            'newPin' => session('house_pin'),
            'today' => $today,
            // Terbaru di atas. Saldo penghuni yang sudah keluar membeku sejak tanggal keluarnya.
            'occupancies' => $occupancies->map(fn (Occupancy $occupancy) => [
                'id' => $occupancy->id,
                'name' => $occupancy->resident_name,
                'phone' => $occupancy->phone,
                'starts_on' => $occupancy->starts_on->toDateString(),
                'ends_on' => $occupancy->ends_on?->toDateString(),
                'is_current' => $occupancy->isActiveOn($today),
                'is_upcoming' => $occupancy->starts_on->toDateString() > $today,
                'opening_balance' => $occupancy->opening_balance,
                'contributed' => $balances[$occupancy->id]->contributed,
                'obligation' => $balances[$occupancy->id]->obligation,
                'balance' => $balances[$occupancy->id]->balance,
                'status' => $balances[$occupancy->id]->status->value,
            ])->all(),
        ]);
    }

    /**
     * Buat PIN cek rumah baru (PRD F-12). PIN asli hanya dikirim sekali lewat flash ke halaman rumah.
     */
    public function issuePin(House $house, HousePinService $pins): RedirectResponse
    {
        $pin = $pins->issue($house);

        return back()
            ->with('house_pin', ['code' => $house->code, 'pin' => $pin])
            ->with('status', "PIN cek rumah {$house->code} dibuat. Catat sekarang, PIN hanya ditampilkan sekali.");
    }

    public function store(SaveHouseRequest $request): RedirectResponse
    {
        $house = House::query()->create($request->safe()->only(['block', 'number', 'notes']));

        return back()->with('status', "Rumah {$house->code} ditambahkan.");
    }

    public function update(SaveHouseRequest $request, House $house): RedirectResponse
    {
        $house->update($request->safe()->only(['block', 'number', 'notes']));

        return back()->with('status', "Rumah {$house->code} diperbarui.");
    }

    public function destroy(House $house): RedirectResponse
    {
        // Riwayat penghunian (dan saldonya) tidak boleh ikut terhapus.
        if ($house->occupancies()->exists()) {
            return back()->withErrors(['house' => "Rumah {$house->code} sudah punya riwayat penghuni, jadi tidak bisa dihapus."]);
        }

        $code = $house->code;
        $house->delete();

        return redirect(TenantUrl::route('admin.houses.index'))->with('status', "Rumah {$code} dihapus.");
    }

    /**
     * Cari berdasarkan kode ("A-07", "A07", "A7"), nomor ("7"), atau nama penghuni.
     *
     * @param  Builder<House>  $query
     */
    private function applySearch(Builder $query, string $search): void
    {
        $compact = mb_strtoupper(str_replace([' ', '-'], '', $search));
        $like = '%'.addcslashes($search, '%_\\').'%';
        $compactLike = addcslashes($compact, '%_\\').'%';

        $query->where(function (Builder $inner) use ($like, $compactLike): void {
            $inner
                ->whereRaw("REPLACE(code, '-', '') LIKE ?", [$compactLike])
                ->orWhereRaw("CONCAT(block, TRIM(LEADING '0' FROM number)) LIKE ?", [$compactLike])
                ->orWhereRaw("TRIM(LEADING '0' FROM number) LIKE ?", [$compactLike])
                ->orWhere('number', 'like', $compactLike)
                ->orWhereHas('occupancies', fn (Builder $occupancy) => $occupancy->where('resident_name', 'like', $like));
        });
    }
}
