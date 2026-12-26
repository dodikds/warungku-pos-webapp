<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Invoice extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id'];

    protected $casts = ['paid_at' => 'datetime', 'amount' => 'integer', 'months' => 'integer'];

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }
}
