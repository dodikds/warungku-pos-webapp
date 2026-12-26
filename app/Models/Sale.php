<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Sale extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id'];

    protected $casts = [
        'sold_at' => 'datetime',
        'subtotal' => 'integer', 'discount' => 'integer', 'tax' => 'integer',
        'total' => 'integer', 'paid' => 'integer', 'change' => 'integer',
    ];

    public function items()
    {
        return $this->hasMany(SaleItem::class);
    }

    public function payments()
    {
        return $this->hasMany(SalePayment::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
