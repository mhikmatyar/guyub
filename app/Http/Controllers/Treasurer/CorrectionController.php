<?php

namespace App\Http\Controllers\Treasurer;

use App\Http\Controllers\Controller;
use App\Models\CashTransaction;
use App\Models\Contribution;
use App\Models\PatrolSession;
use App\Services\CorrectionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Koreksi nominal yang sudah terkunci (F-10): alasan wajib, tercatat di jejak audit.
 */
class CorrectionController extends Controller
{
    public const MAX_AMOUNT = 1000000000;

    public function __construct(private readonly CorrectionService $corrections) {}

    public function contribution(Request $request, Contribution $contribution): RedirectResponse
    {
        $data = $this->validated($request);
        $this->corrections->correctContribution($contribution, (int) $data['amount'], $data['reason'], $request->user());

        return back()->with('status', 'Koreksi tersimpan dan tercatat di riwayat.');
    }

    public function expense(Request $request, CashTransaction $transaction): RedirectResponse
    {
        $data = $this->validated($request);
        $this->corrections->correctExpense($transaction, (int) $data['amount'], $data['reason'], $request->user());

        return back()->with('status', 'Koreksi pengeluaran tersimpan dan tercatat di riwayat.');
    }

    public function received(Request $request, PatrolSession $session): RedirectResponse
    {
        $data = $this->validated($request);
        $this->corrections->correctReceived($session, (int) $data['amount'], $data['reason'], $request->user());

        return back()->with('status', 'Koreksi uang diterima tersimpan dan tercatat di riwayat.');
    }

    /**
     * @return array{amount: mixed, reason: string}
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'amount' => ['required', 'integer', 'min:0', 'max:'.self::MAX_AMOUNT],
            'reason' => ['required', 'string', 'max:'.CorrectionService::MAX_REASON],
        ], [
            'amount.required' => 'Isi nominal yang benar.',
            'amount.integer' => 'Nominal harus bilangan bulat rupiah, tanpa koma atau titik.',
            'amount.min' => 'Nominal tidak boleh kurang dari Rp 0.',
            'amount.max' => 'Nominal paling besar Rp 1.000.000.000.',
            'reason.required' => 'Isi alasan koreksinya.',
            'reason.max' => 'Alasan paling panjang '.CorrectionService::MAX_REASON.' huruf.',
        ]);
    }
}
