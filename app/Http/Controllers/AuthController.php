<?php

namespace App\Http\Controllers;

use App\Mail\AccountRegistered;
use App\Models\Invoice;
use App\Models\LoginHistory;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Regions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        // Formulir web mengirim nama usaha & nama; aplikasi mengirim username, telepon, dan wilayah.
        $data = $request->validate([
            'business_name' => ['required_without:username', 'nullable', 'string', 'max:150'],
            'name' => ['required_without:username', 'nullable', 'string', 'max:150'],
            'village_code' => ['nullable', 'string', 'regex:/^\d{2}\.\d{2}\.\d{2}\.\d{4}$/D'],
            'referral_code' => ['nullable', 'string', 'max:50'],
            'plan_months' => ['nullable', 'integer', Rule::in(array_keys(config('pos.plans')))],
        ] + $this->deviceRules() + $this->accountRules(), $this->accountMessages());
        $region = isset($data['village_code']) ? Regions::resolve($data['village_code']) : null;

        // Aplikasi ponsel belum punya kolom promo_code, jadi kodenya juga diterima lewat referral_code.
        $trial = $this->isTrialCode($data['promo_code'] ?? null) || $this->isTrialCode($data['referral_code'] ?? null);

        $user = DB::transaction(function () use ($data, $region, $trial) {
            $tenant = Tenant::create([
                'name' => $data['business_name'] ?? 'Toko '.$data['username'],
                'phone' => $data['phone'] ?? null,
                'region_code' => $data['village_code'] ?? null,
                'region' => $region,
                'referral_code' => $data['referral_code'] ?? null,
                'plan_months' => $data['plan_months'] ?? null,
                'is_trial' => $trial,
                'active_until' => $trial ? now()->addDays(config('pos.trial_days')) : now(),
            ]);
            $user = new User([
                'name' => $data['name'] ?? $data['username'],
                'email' => $data['email'],
                'username' => $data['username'] ?? null,
                'phone' => $data['phone'] ?? null,
                'password' => $data['password'],
                'role' => 'owner',
            ]);
            $user->tenant_id = $tenant->id;
            $user->save();
            if ($trial) {
                Invoice::recordTrial($tenant);
            }

            return $user->refresh();
        });

        if (config('pos.verify_email')) {
            $sent = $this->sendVerification($user);
        } else {
            $this->sendRegistered($user);
            $sent = true; // Tidak ada verifikasi yang perlu dikirim ulang oleh klien.
        }

        return response()->json($this->session($user, $request) + ['verification_sent' => $sent], 201);
    }

    /** Periksa data akun sebelum lanjut ke langkah berikutnya, tanpa membuat akun. */
    public function check(Request $request)
    {
        $request->validate($this->accountRules(), $this->accountMessages());

        return response()->noContent();
    }

    /** Kolom `email` juga menerima username. */
    public function login(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'string', 'max:190'], 'password' => ['required', 'string']] + $this->deviceRules(), $this->accountMessages());
        $user = User::where(str_contains($data['email'], '@') ? 'email' : 'username', $data['email'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password) || ! $user->is_active) {
            throw ValidationException::withMessages(['email' => 'Email, username, atau kata sandi salah.']);
        }

        return $this->session($user, $request);
    }

    public function resend(Request $request)
    {
        $user = $request->user();
        if (! $user->hasVerifiedEmail() && ! $this->sendVerification($user)) {
            return response()->json(['message' => 'Email gagal dikirim. Coba lagi nanti.'], 503);
        }

        return response()->noContent();
    }

    public function me(Request $request)
    {
        // Sesi ponsel dari versi aplikasi sebelum device_id ada: catat perangkatnya sekarang.
        $token = $request->user()->currentAccessToken();
        $device = $request->header('X-Device-Id');
        if ($device && $token->name === 'mobile' && ! $token->device_id) {
            $token->forceFill(['device_id' => hash('sha256', $device)])->save();
        }

        return $request->user()->profile();
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    /** Pemberitahuan saja; akun sudah bisa dipakai walau email ini gagal terkirim. */
    private function sendRegistered(User $user): void
    {
        try {
            Mail::to($user->email)->send(new AccountRegistered);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Gangguan server email tidak boleh menggagalkan pendaftaran. */
    private function sendVerification(User $user): bool
    {
        try {
            $user->sendEmailVerificationNotification();

            return true;
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    /** Aplikasi ponsel wajib menyebut perangkatnya; website tidak. */
    private function deviceRules(): array
    {
        return ['device_name' => ['nullable', 'string'], 'device_id' => ['required_if:device_name,mobile', 'nullable', 'string', 'max:100']];
    }

    private function accountRules(): array
    {
        return [
            'email' => ['required', 'email', 'max:190', 'unique:users'],
            'username' => ['nullable', 'string', 'min:3', 'max:50', 'regex:/^[A-Za-z0-9_-]+$/D', 'unique:users'],
            'phone' => ['nullable', 'string', 'regex:/^08[0-9]{8,11}$/D'],
            'password' => ['required', 'string', 'min:8'],
            'promo_code' => ['nullable', 'string', 'max:50', function ($attribute, $value, $fail) {
                if (! $this->isTrialCode($value)) {
                    $fail('Kode promo tidak berlaku.');
                }
            }],
        ];
    }

    private function isTrialCode(?string $code): bool
    {
        $valid = (string) config('pos.trial_code');

        return $valid !== '' && mb_strtoupper(trim((string) $code)) === mb_strtoupper($valid);
    }

    private function accountMessages(): array
    {
        return [
            'username.regex' => 'Username hanya boleh berisi huruf, angka, garis bawah, dan garis pisah.',
            'phone.regex' => 'Nomor telepon harus diawali 08 dan terdiri dari 10 sampai 13 angka, contoh 081234567890.',
            'device_id.required_if' => 'Perbarui aplikasi WarungKu Kasir dulu untuk masuk.',
            'village_code.regex' => 'Wilayah tidak valid.',
        ];
    }

    private function session(User $user, Request $request): array
    {
        $name = mb_substr((string) $request->input('device_name', 'web'), 0, 100);

        $token = DB::transaction(function () use ($user, $request, $name) {
            $device = $name === 'mobile' ? hash('sha256', $request->input('device_id')) : null;
            if ($device) {
                // Dikunci supaya dua ponsel yang masuk bersamaan tidak sama-sama lolos.
                User::whereKey($user->id)->lockForUpdate()->first();
                $busy = $user->tokens()->where('name', 'mobile')->where('expires_at', '>', now())
                    ->where('device_id', '!=', $device)->exists();
                abort_if($busy, 409, 'Akun dengan Email ini sudah dipakai di HP lain saat ini, Anda tidak bisa masuk sistem saat ini');
                // Satu ponsel hanya memegang satu sesi; sisa sesi lama (akun mana pun) di ponsel ini berakhir.
                PersonalAccessToken::where('device_id', $device)->delete();
                // Sesi dari aplikasi versi lama tidak diketahui ponselnya; jangan sampai mengunci akun.
                $user->tokens()->where('name', 'mobile')->whereNull('device_id')->delete();
            }
            LoginHistory::record($user, $request);
            $new = $user->createToken($name, ['*'], now()->addDays(60));
            $new->accessToken->forceFill(['device_id' => $device])->save();

            return $new->plainTextToken;
        }, 3);

        return ['token' => $token] + $user->profile();
    }
}
