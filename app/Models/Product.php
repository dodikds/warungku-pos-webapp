<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use BelongsToTenant, SoftDeletes;

    // stock hanya diubah lewat StockService agar selalu tercatat.
    protected $fillable = ['category_id', 'name', 'sku', 'barcode', 'buy_price', 'sell_price', 'min_stock'];

    protected $casts = ['buy_price' => 'integer', 'sell_price' => 'integer', 'stock' => 'integer', 'min_stock' => 'integer'];
}
