<?php

namespace App\Http\Controllers;

use App\Services\Regions;
use Illuminate\Http\Request;
use Throwable;

class RegionController extends Controller
{
    /** Pilihan wilayah untuk halaman pendaftaran, satu tingkat di bawah `parent`. */
    public function index(Request $request)
    {
        $data = $request->validate(['parent' => ['nullable', 'string', 'regex:/^\d{2}(\.\d{2}){0,2}$/D']]);
        try {
            return ['data' => Regions::children($data['parent'] ?? '')];
        } catch (Throwable $e) {
            report($e);
            abort(503, 'Data wilayah belum bisa diambil. Coba lagi sebentar.');
        }
    }
}
