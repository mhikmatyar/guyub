<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Pencatat jejak audit. Setiap perubahan data terkunci (sesi dikonfirmasi,
 * bulan ditutup, saldo awal) wajib dicatat lewat kelas ini.
 */
class AuditLogger
{
    /**
     * @param  string  $action  mis. "contribution.corrected", "expense.corrected", "opening_balance.changed"
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     * @param  Model|null  $actor  bawaan: pengguna yang sedang login
     */
    public function record(
        string $action,
        Model $subject,
        array $oldValues = [],
        array $newValues = [],
        ?string $reason = null,
        ?Model $actor = null,
    ): AuditLog {
        $actor ??= Auth::user();

        $log = new AuditLog([
            'action' => $action,
            'old_values' => $oldValues === [] ? null : $oldValues,
            'new_values' => $newValues === [] ? null : $newValues,
            'reason' => $reason,
        ]);

        $log->subject()->associate($subject);

        if ($actor instanceof Model) {
            $log->actor()->associate($actor);
        }

        $log->save();

        return $log;
    }
}
