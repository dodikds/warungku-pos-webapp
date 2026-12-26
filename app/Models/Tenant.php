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

    public function getIsActiveAttribute(): bool
    {
        return $this->active_until !== null && $this->active_until->isFuture();
    }
}
