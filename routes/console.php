<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;

Artisan::command('pos:make-admin {email}', function (string $email) {
    $user = User::where('email', $email)->firstOrFail();
    $user->is_platform_admin = true;
    $user->save();
    $this->info("$email sekarang admin platform (bisa konfirmasi pembayaran).");
})->purpose('Jadikan pengguna sebagai admin platform');

Artisan::command('pos:reset-password {email}', function (string $email) {
    $user = User::where('email', $email)->firstOrFail();
    $password = $this->secret('Kata sandi baru (min. 8 karakter)');
    if (strlen((string) $password) < 8) {
        return $this->error('Terlalu pendek.');
    }
    $user->update(['password' => $password]);
    $user->tokens()->delete();
    $this->info('Kata sandi diganti.');
})->purpose('Atur ulang kata sandi pengguna');

Artisan::command('pos:verify-email {email}', function (string $email) {
    User::where('email', $email)->firstOrFail()->markEmailAsVerified();
    $this->info("$email ditandai terverifikasi.");
})->purpose('Verifikasi email pengguna secara manual');
