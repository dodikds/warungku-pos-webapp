<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HeldSale extends Model
{
    use BelongsToTenant;

    protected $fillable = ['user_id', 'label', 'payload'];

    protected $casts = ['payload' => 'array'];
}
