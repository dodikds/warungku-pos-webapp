<?php

namespace App\Http\Controllers;

use App\Models\LoginHistory;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $data = $request->validate([
            'business_name' => ['required', 'string', 'max:150'],
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:190', 'unique:users'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        $user = DB::transaction(function () use ($data) {
            $tenant = Tenant::create([
                'name' => $data['business_name'],
                'active_until' => now()->addDays(config('pos.trial_days')),
            ]);
            $user = new User(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password'], 'role' => 'owner']);
            $user->tenant_id = $tenant->id;
            $user->save();

            return $user->refresh();
        });

        return response()->json($this->session($user, $request), 201);
    }

    public function login(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $user = User::where('email', $data['email'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password) || ! $user->is_active) {
            throw ValidationException::withMessages(['email' => 'Email atau kata sandi salah.']);
        }

        return $this->session($user, $request);
    }

    public function me(Request $request)
    {
        return $request->user()->profile();
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    private function session(User $user, Request $request): array
    {
        LoginHistory::record($user, $request);
        $device = mb_substr((string) $request->input('device_name', 'web'), 0, 100);

        return ['token' => $user->createToken($device, ['*'], now()->addDays(60))->plainTextToken] + $user->profile();
    }
}
