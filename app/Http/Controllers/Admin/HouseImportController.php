<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\HouseImportService;
use App\Services\Import\SpreadsheetReader;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantUrl;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Import awal rumah & penghuni dari Excel/CSV (F-02): unggah → pratinjau → impor.
 *
 * File unggahan disimpan sementara di disk privat dengan nama acak (tidak bisa
 * diakses lewat URL, tidak dieksekusi), lalu dihapus setelah diimpor.
 */
class HouseImportController extends Controller
{
    /** Ukuran file paling besar, dalam KB. */
    public const MAX_FILE_KB = 2048;

    private const PREVIEW_ROWS = 20;

    private const DISK = 'local';

    public function __construct(private readonly HouseImportService $imports) {}

    public function create(Request $request): Response
    {
        return Inertia::render('Admin/Houses/Import', [
            'maxFileKb' => self::MAX_FILE_KB,
            'maxRows' => HouseImportService::MAX_ROWS,
            'columns' => HouseImportService::TEMPLATE_HEADER,
            'preview' => $request->session()->get('import_preview'),
            'result' => $request->session()->get('import_result'),
        ]);
    }

    /**
     * File contoh .xlsx dengan judul kolom yang benar.
     */
    public function template(SpreadsheetReader $spreadsheet): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'guyub-contoh-');
        $spreadsheet->writeXlsx($path, $this->imports->templateRows());

        return response()
            ->download($path, 'contoh-import-rumah.xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])
            ->deleteFileAfterSend();
    }

    /**
     * Langkah 1: unggah dan periksa. Belum ada yang disimpan ke data rumah.
     */
    public function preview(Request $request, TenantContext $context): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'extensions:xlsx,csv', 'mimes:xlsx,csv,txt,zip', 'max:'.self::MAX_FILE_KB],
        ], [
            'file.required' => 'Pilih file Excel atau CSV dulu.',
            'file.extensions' => 'File harus berformat Excel (.xlsx) atau CSV (.csv).',
            'file.mimes' => 'File harus berformat Excel (.xlsx) atau CSV (.csv).',
            'file.max' => 'Ukuran file paling besar 2 MB.',
            'file.uploaded' => 'File gagal diunggah. Ukuran paling besar 2 MB.',
        ]);

        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension());
        $directory = $this->directory($context);

        $this->deleteStaleUploads($directory);

        $token = (string) Str::uuid();
        $path = $file->storeAs($directory, "{$token}.{$extension}", self::DISK);

        try {
            $analysis = $this->imports->analyze($this->disk()->path($path), $extension);
        } catch (ValidationException $exception) {
            $this->disk()->delete($path);

            throw $exception;
        }

        return redirect(TenantUrl::route('admin.houses.import'))->with('import_preview', [
            'token' => $token,
            'extension' => $extension,
            'file_name' => Str::limit($file->getClientOriginalName(), 80),
            'summary' => $analysis['summary'],
            'sample' => array_slice(
                array_values(array_filter($analysis['rows'], fn (array $row) => $row['status'] === HouseImportService::STATUS_NEW)),
                0,
                self::PREVIEW_ROWS,
            ),
            'problems' => array_values(array_filter(
                $analysis['rows'],
                fn (array $row) => $row['status'] === HouseImportService::STATUS_ERROR,
            )),
        ]);
    }

    /**
     * Langkah 2: impor file yang sudah diperiksa.
     */
    public function store(Request $request, TenantContext $context): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'uuid'],
            'extension' => ['required', 'in:xlsx,csv'],
        ]);

        $path = $this->directory($context)."/{$data['token']}.{$data['extension']}";

        if (! $this->disk()->exists($path)) {
            throw ValidationException::withMessages(['file' => 'File sudah tidak tersedia. Unggah dan periksa lagi.']);
        }

        try {
            $result = $this->imports->import($this->disk()->path($path), $data['extension']);
        } finally {
            $this->disk()->delete($path);
        }

        return redirect(TenantUrl::route('admin.houses.import'))->with('import_result', $result);
    }

    /**
     * Selalu disk lokal privat: file hanya sementara dan harus bisa dibaca sebagai path biasa,
     * apa pun disk bawaan aplikasinya.
     */
    private function disk(): Filesystem
    {
        return Storage::disk(self::DISK);
    }

    private function directory(TenantContext $context): string
    {
        return 'tenants/'.$context->require()->getKey().'/imports';
    }

    /**
     * Buang unggahan yang tidak pernah diimpor (lebih dari sehari).
     */
    private function deleteStaleUploads(string $directory): void
    {
        $limit = now()->subDay()->getTimestamp();

        foreach ($this->disk()->files($directory) as $file) {
            if ($this->disk()->lastModified($file) < $limit) {
                $this->disk()->delete($file);
            }
        }
    }
}
