<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens;

    // is_platform_admin & tenant_id sengaja tidak fillable.
    protected $fillable = ['name', 'email', 'phone', 'username', 'password', 'role', 'is_active'];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = ['password' => 'hashed', 'password_changed_at' => 'datetime', 'is_active' => 'boolean', 'is_platform_admin' => 'boolean'];

    protected static function booted(): void
    {
        // Berlaku untuk semua jalur: daftar, ganti sendiri, diatur ulang pemilik, dan perintah artisan.
        static::saving(function (User $user) {
            if ($user->isDirty('password')) {
                $user->password_changed_at = now();
            }
        });
    }

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }

    public function logins()
    {
        return $this->hasMany(LoginHistory::class);
    }

    /** Data akun yang dikirim ke klien setelah masuk. */
    public function profile(): array
    {
        return [
            'user' => $this->only('id', 'name', 'email', 'phone', 'username', 'role', 'is_platform_admin', 'password_changed_at'),
            'tenant' => $this->tenant,
            'price_monthly' => config('pos.price_monthly'),
        ];
    }
}
