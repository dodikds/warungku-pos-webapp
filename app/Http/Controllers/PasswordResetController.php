<?php

namespace App\Http\Controllers;

use App\Mail\ResetPassword;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

/** Lupa kata sandi: kirim tautan ke email terdaftar, lalu simpan kata sandi baru. */
class PasswordResetController extends Controller
{
    public function send(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:190']]);

        try {
            Password::sendResetLink($data + ['is_active' => true], function (User $user, string $token) {
                try {
                    Mail::to($user->email)->send(new ResetPassword($user->email, $token));
                } catch (\Throwable $e) {
                    // Tokennya dihapus supaya jeda antarpermintaan tidak menahan percobaan berikutnya.
                    Password::deleteToken($user);
                    throw $e;
                }
            });
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'Email gagal dikirim. Coba lagi nanti.'], 503);
        }

        // Jawabannya sama untuk email yang tidak terdaftar, supaya daftar akun tidak bisa ditebak dari sini.
        return response()->json(['message' => 'Jika email ini terdaftar, tautan untuk membuat kata sandi baru sudah dikirim.']);
    }

    public function reset(Request $request)
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:190'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], ['password.confirmed' => 'Ulangi kata sandi baru dengan isi yang sama.']);

        $status = Password::reset($data + ['is_active' => true], function (User $user, string $password) {
            DB::transaction(function () use ($user, $password) {
                $user->update(['password' => $password]);
                // Semua perangkat harus masuk ulang dengan kata sandi baru.
                $user->tokens()->delete();
            });
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['token' => 'Tautan tidak berlaku atau sudah kedaluwarsa. Minta tautan baru.']);
        }

        return response()->json(['message' => 'Kata sandi berhasil diganti. Silakan masuk.']);
    }
}
