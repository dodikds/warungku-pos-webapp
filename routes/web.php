<?php

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Tujuan Midtrans setelah pembeli selesai di halaman bayar.
Route::view('/bayar-selesai', 'bayar-selesai');

// Dibuka dari email, bisa di perangkat lain, jadi tanpa login. Dilindungi tanda tangan URL.
Route::get('email/verify/{id}/{hash}', function (Request $request, int $id, string $hash) {
    if (! $request->hasValidRelativeSignature()) {
        return response()->view('verifikasi-email', ['verified' => false], 403);
    }
    $user = User::findOrFail($id);
    abort_unless(hash_equals(sha1($user->getEmailForVerification()), $hash), 403);
    if (! $user->hasVerifiedEmail()) {
        $user->markEmailAsVerified();
    }

    return redirect('/masuk?terverifikasi=1');
})->middleware('throttle:20,1')->name('verification.verify');

// Semua halaman lain ditangani Vue Router.
Route::view('/{any?}', 'spa')->where('any', '^(?!api/|up$).*');
