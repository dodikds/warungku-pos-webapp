<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Tenant extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'active_until' => 'datetime',
        'is_trial' => 'boolean',
        'allow_negative_stock' => 'boolean',
        'tax_percent' => 'float',
    ];

    protected $appends = ['is_active'];

    /** Awal dan akhir layanan bila diperpanjang sekarang. */
    public function nextPeriod(int $months): array
    {
        $from = $this->active_until->isFuture() ? $this->active_until : now();

        return ['period_start' => $from, 'period_end' => $from->copy()->addMonthsNoOverflow($months)];
    }

    public function getIsActiveAttribute(): bool
    {
        return $this->active_until !== null && $this->active_until->isFuture();
    }
}
