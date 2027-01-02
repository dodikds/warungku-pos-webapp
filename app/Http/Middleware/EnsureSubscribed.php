<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Langganan habis atau belum dimulai: data tetap bisa dibaca, perubahan ditolak (402). */
class EnsureSubscribed
{
    public function handle(Request $request, Closure $next)
    {
        if (! $request->isMethodSafe() && ! $request->user()->tenant->is_active) {
            return response()->json(['message' => 'Langganan tidak aktif. Pilih paket langganan untuk melanjutkan.'], 402);
        }

        return $next($request);
    }
}
