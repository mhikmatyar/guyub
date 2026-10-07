<?php

namespace App\Http\Controllers\Treasurer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Treasurer\StoreDirectDepositRequest;
use App\Models\House;
use App\Models\Occupancy;
use App\Services\BalanceService;
use App\Services\DirectDepositService;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantUrl;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Setor langsung (F-06; mockup v2 B3): pilih rumah, nominal, tanggal, keterangan.
 */
class DirectDepositController extends Controller
{
    /** Tombol nominal cepat di form (mockup B3). */
    private const QUICK_AMOUNTS = [5000, 10000, 15000, 30000];

    public function __construct(
        private readonly DirectDepositService $deposits,
        private readonly BalanceService $balances,
    ) {}

    public function create(TenantContext $context): Response
    {
        $today = $this->deposits->today();
        $occupancies = Occupancy::query()->activeOn($today)->get()->keyBy('house_id');
        $balances = $this->balances->balances($occupancies->values(), $today);

        $houses = House::query()->get()->sortBy('code', SORT_NATURAL)->values()->map(function (House $house) use ($occupancies, $balances): array {
            $occupancy = $occupancies->get($house->id);
            $balance = $occupancy === null ? null : $balances->get($occupancy->id);

            return [
                'id' => $house->id,
                'code' => $house->code,
                'block' => $house->block,
                // Penghuni dan saldo per hari ini; rumah tak dihuni tidak bisa dipilih.
                'resident' => $occupancy?->resident_name,
                'balance' => $balance?->balance,
                'status' => $balance?->status->value,
            ];
        });

        return Inertia::render('Treasurer/Deposits/Direct', [
            'houses' => $houses->all(),
            'today' => $today->toDateString(),
            'minDate' => $context->require()->go_live_date?->toDateString(),
            'dailyRate' => $this->balances->rateOn($today),
            'quickAmounts' => self::QUICK_AMOUNTS,
            'maxAmount' => StoreDirectDepositRequest::MAX_AMOUNT,
            'maxNote' => StoreDirectDepositRequest::MAX_NOTE,
        ]);
    }

    public function store(StoreDirectDepositRequest $request): RedirectResponse
    {
        $data = $request->validated();
        // Rumah perumahan lain tidak terlihat oleh query ber-scope tenant, jadi dijawab 404.
        $house = House::query()->findOrFail($data['house_id']);

        $contribution = $this->deposits->record($house, (int) $data['amount'], $data['date'], $data['note'] ?? null, $request->user(), $data['client_uuid']);

        return redirect(TenantUrl::route('treasurer.deposits.index'))->with('status', sprintf(
            'Setoran Rp %s untuk %s (%s) tersimpan.',
            number_format($contribution->amount, 0, ',', '.'),
            $house->code,
            $contribution->occupancy->resident_name,
        ));
    }
}
