<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Invoice extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id'];

    protected $casts = ['paid_at' => 'datetime', 'amount' => 'integer', 'months' => 'integer',
        'period_start' => 'datetime', 'period_end' => 'datetime', 'due_at' => 'datetime', 'payment_expires_at' => 'datetime', 'users' => 'array'];

    /** Masa coba dicatat sebagai tagihan Rp0 yang sudah lunas, supaya tampil di riwayat langganan. */
    public static function recordTrial(Tenant $tenant): void
    {
        static::forceCreate([
            'tenant_id' => $tenant->id, 'code' => static::newCode(), 'months' => 0, 'amount' => 0, 'status' => 'paid', 'method' => 'trial',
            'paid_at' => $tenant->created_at, 'due_at' => $tenant->created_at, 'created_at' => $tenant->created_at,
            'period_start' => $tenant->created_at, 'period_end' => $tenant->active_until,
            'users' => static::activeUsers($tenant->id),
        ]);
    }

    /** "Langganan 3 bulan + 2 pengguna" atau "Tambahan kuota 2 pengguna". */
    public function label(): string
    {
        return $this->type === 'quota'
            ? "Tambahan kuota {$this->extra_users} pengguna"
            : "Langganan {$this->months} bulan".($this->extra_users ? " + {$this->extra_users} pengguna" : '');
    }

    public static function newCode(): string
    {
        return 'INV-'.now()->format('ymd').'-'.Str::upper(Str::random(10));
    }

    public static function activeUsers(int $tenantId): array
    {
        return User::where('tenant_id', $tenantId)->where('is_active', true)->orderBy('id')->get(['name', 'role'])->toArray();
    }

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }
}
