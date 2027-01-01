<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Langganan habis: data tetap bisa dibaca, perubahan ditolak (402). */
class EnsureSubscribed
{
    public function handle(Request $request, Closure $next)
    {
        if (! $request->isMethodSafe() && ! $request->user()->tenant->is_active) {
            return response()->json(['message' => 'Masa aktif habis. Perpanjang langganan untuk melanjutkan.'], 402);
        }

        return $next($request);
    }
}
