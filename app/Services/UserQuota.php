<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/** Batas pengguna aktif per toko: kuota dasar ditambah kuota yang dibayar untuk periode berjalan. */
class UserQuota
{
    /** Kuota tambahan dihitung dari tagihan lunas yang periodenya sedang berjalan, jadi habis sendiri tepat waktu. */
    public static function extra(Tenant $tenant): int
    {
        return (int) Invoice::withoutGlobalScope('tenant')->where('tenant_id', $tenant->id)->where('status', 'paid')
            ->where('period_start', '<=', now())->where('period_end', '>', now())->sum('extra_users');
    }

    public static function max(Tenant $tenant): int
    {
        return config('pos.base_users') + static::extra($tenant);
    }

    public static function used(Tenant $tenant): int
    {
        return User::where('tenant_id', $tenant->id)->where('is_active', true)->count();
    }

    /** Harga satu kuota dari sekarang sampai masa aktif toko habis: bulan penuh, sisanya per hari dari 30 hari. */
    public static function price(Tenant $tenant): int
    {
        $end = $tenant->active_until;
        $months = (int) now()->diffInMonths($end);
        $days = (int) ceil(now()->addMonthsNoOverflow($months)->diffInDays($end));

        return (int) ceil(config('pos.price_user') * ($months * 30 + min(30, max(0, $days))) / 30);
    }

    /** Panggil di dalam transaksi; toko dikunci supaya dua penambahan bersamaan tidak sama-sama lolos. */
    public static function ensureRoom(int $tenantId): void
    {
        $tenant = Tenant::lockForUpdate()->findOrFail($tenantId);
        if (static::used($tenant) >= static::max($tenant)) {
            throw ValidationException::withMessages(['quota' => 'Pengguna mencapai batas maksimum. Beli tambahan kuota pengguna dulu.']);
        }
    }

    /** Bila kuota berkurang, yang lebih dulu ditambahkan tetap dapat tempat. Pemilik selalu bisa masuk. */
    public static function allows(User $user): bool
    {
        if ($user->role === 'owner') {
            return true;
        }
        $earlier = User::where('tenant_id', $user->tenant_id)->where('is_active', true)
            ->where(fn ($q) => $q->where('role', 'owner')->orWhere('id', '<', $user->id))->count();

        return $earlier < static::max($user->tenant);
    }

    public static function summary(Tenant $tenant): array
    {
        $max = static::max($tenant);
        $used = static::used($tenant);

        return [
            'max' => $max, 'used' => $used, 'left' => max(0, $max - $used),
            'extra' => $max - config('pos.base_users'), 'renew' => $tenant->renew_users,
            'price_user' => config('pos.price_user'), 'price_now' => $tenant->is_active ? static::price($tenant) : null,
            'is_active' => $tenant->is_active, 'active_until' => $tenant->active_until,
        ];
    }
}
