<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Data diri, kata sandi, dan riwayat masuk milik akun yang sedang masuk. */
class ProfileController extends Controller
{
    public function update(Request $request)
    {
        $user = $request->user();
        $user->update($request->validate([
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9][0-9 ()-]{5,}$/'],
            // Email tidak bisa diganti. Aplikasi ponsel masih mengirimnya, jadi nilai yang sama tetap diterima.
            'email' => ['sometimes', Rule::in([$user->email])],
            'username' => ['nullable', 'string', 'min:3', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/', Rule::unique('users')->ignore($user->id)],
        ], [
            'email.in' => 'Email tidak bisa diubah.',
            'phone.regex' => 'Nomor telepon tidak valid.',
            'username.regex' => 'Username hanya boleh berisi huruf, angka, titik, garis bawah, dan tanda hubung.',
        ]));

        return $user->profile();
    }

    public function password(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'different:current_password'],
        ], [
            'password.confirmed' => 'Ulangi kata sandi baru dengan isi yang sama.',
            'password.different' => 'Kata sandi baru harus berbeda dari yang sekarang.',
        ]);
        $user = $request->user();
        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'Kata sandi sekarang salah.']);
        }

        DB::transaction(function () use ($user, $data) {
            $user->update(['password' => $data['password']]);
            // Perangkat lain harus masuk ulang; sesi yang sedang dipakai tetap jalan.
            $user->tokens()->whereKeyNot($user->currentAccessToken()->getKey())->delete();
        });

        return $user->profile();
    }

    /** Menonaktifkan akun sendiri. Riwayat penjualan tetap utuh, tetapi data diri dihapus. */
    public function destroy(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
        ]);
        $user = $request->user();
        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'Kata sandi sekarang salah.']);
        }

        DB::transaction(function () use ($user) {
            $user->tokens()->delete();
            $user->logins()->delete();
            $user->forceFill([
                'name' => 'Akun dihapus',
                'email' => 'deleted-'.$user->id.'-'.Str::lower(Str::random(10)).'@deleted.invalid',
                'phone' => null,
                'username' => null,
                'password' => Str::random(40),
                'is_active' => false,
            ])->save();
        });

        return response()->noContent();
    }

    public function logins(Request $request)
    {
        return $request->user()->logins()->latest()->latest('id')->limit(50)->get();
    }
}
