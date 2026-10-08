<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Simpan pilihan tema pengurus di akunnya (PRD F-21), supaya ikut ke HP lain setelah login.
 * Akun kelompok ronda tidak lewat sini: pilihannya disimpan per HP di localStorage.
 */
class ThemeController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $data = $request->validate(['theme' => ['required', Rule::in(['light', 'dark'])]]);

        $request->user()->update(['preferred_theme' => $data['theme']]);

        return response()->noContent();
    }
}
