<?php

namespace App\Services;

use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Validation\ValidationException;

class StockService
{
    /** Panggil di dalam DB::transaction. Produk dikunci agar stok tidak balapan. */
    public function lock(array $productIds)
    {
        // Urut by id supaya dua transaksi tidak saling deadlock.
        $ids = collect($productIds)->unique()->sort()->values();

        return Product::withTrashed()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }

    public function move(Product $product, int $qty, string $type, ?string $note = null, bool $allowNegative = false): void
    {
        $balance = $product->stock + $qty;
        if ($balance < 0 && $qty < 0 && ! $allowNegative) {
            throw ValidationException::withMessages(['stock' => "Stok {$product->name} tidak cukup (tersisa {$product->stock})."]);
        }
        $product->stock = $balance;
        $product->save();
        StockMovement::create([
            'product_id' => $product->id, 'user_id' => auth()->id(),
            'type' => $type, 'qty' => $qty, 'balance' => $balance, 'note' => $note,
        ]);
    }
}
