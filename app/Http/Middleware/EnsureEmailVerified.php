<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureEmailVerified
{
    public function handle(Request $request, Closure $next)
    {
        if (! $request->user()->hasVerifiedEmail()) {
            return response()->json(['message' => 'Verifikasi email Anda terlebih dahulu.', 'code' => 'email_unverified'], 403);
        }

        return $next($request);
    }
}
