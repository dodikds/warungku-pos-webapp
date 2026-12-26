<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureTenantUser
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        abort_unless($user->is_active && $user->tenant_id, 403, 'Akun tidak aktif.');

        return $next($request);
    }
}
