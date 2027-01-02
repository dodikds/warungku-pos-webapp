<?php

namespace App\Http\Middleware;

use App\Services\UserQuota;
use Closure;
use Illuminate\Http\Request;

class EnsureTenantUser
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        abort_unless($user->is_active && $user->tenant_id, 403, 'Akun tidak aktif.');
        // Sinkron tetap diterima: transaksinya sudah terjadi dan tidak boleh hilang.
        if ($user->tenant->is_active && ! $request->is('api/sync/*')) {
            abort_unless(UserQuota::allows($user), 403, 'Kuota pengguna toko sudah habis. Hubungi pemilik toko untuk menambah kuota.');
        }

        return $next($request);
    }
}
