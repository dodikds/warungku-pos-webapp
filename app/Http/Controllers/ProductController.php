<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\StockService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        $q = Product::query()->orderBy('name');
        if ($s = $request->query('q')) {
            $like = '%'.addcslashes($s, '%_\\').'%';
            $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('sku', $s)->orWhere('barcode', $s));
        }
        $page = $q->paginate(min(max($request->integer('per_page', 50), 1), 500));

        // Kasir tidak boleh melihat harga modal.
        if ($request->user()->role === 'cashier') {
            $page->getCollection()->each->makeHidden('buy_price');
        }

        return $page;
    }

    /** Rincian satu produk: kategori, penjualan 30 hari, dan perubahan stok terakhir. */
    public function show(Request $request, Product $product)
    {
        $sold = DB::table('sale_items')->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.tenant_id', $product->tenant_id)->where('sale_items.product_id', $product->id)
            ->where('sales.status', '!=', 'void')->where('sales.sold_at', '>=', now()->subDays(30))
            ->selectRaw('COALESCE(SUM(sale_items.qty), 0) as qty, COALESCE(SUM(sale_items.total), 0) as total')->first();
        $data = [
            'category' => Category::find($product->category_id)?->name,
            'sold_30_days' => ['qty' => (int) $sold->qty, 'total' => (int) $sold->total],
        ];

        // Kasir tidak boleh melihat harga modal dan mutasi stok.
        if ($request->user()->role === 'cashier') {
            return $product->makeHidden('buy_price')->toArray() + $data;
        }

        return $product->toArray() + $data + [
            'movements' => StockMovement::where('product_id', $product->id)->latest('id')->limit(3)->get(['id', 'type', 'qty', 'balance', 'created_at']),
        ];
    }

    public function store(Request $request, StockService $stock)
    {
        $data = $this->data($request);
        $initial = $request->validate(['stock' => ['nullable', 'integer', 'min:0']])['stock'] ?? 0;

        $product = DB::transaction(function () use ($data, $initial, $stock) {
            $product = Product::create($data)->refresh();
            if ($initial) {
                $stock->move($product, (int) $initial, 'initial');
            }

            return $product;
        });

        return response()->json($product, 201);
    }

    public function update(Request $request, Product $product)
    {
        $product->update($this->data($request, $product->id));

        return $product;
    }

    public function destroy(Product $product)
    {
        // SKU dilepas supaya bisa dipakai produk baru.
        $product->sku = null;
        $product->save();
        $product->delete();

        return response()->noContent();
    }

    private function data(Request $request, ?int $id = null): array
    {
        $tenant = $request->user()->tenant_id;

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'category_id' => ['nullable', Rule::exists('categories', 'id')->where('tenant_id', $tenant)],
            'sku' => ['nullable', 'string', 'max:64', Rule::unique('products')->where('tenant_id', $tenant)->ignore($id)],
            'barcode' => ['nullable', 'string', 'max:64'],
            'buy_price' => ['nullable', 'integer', 'min:0'],
            'sell_price' => ['required', 'integer', 'min:0'],
            'min_stock' => ['nullable', 'integer', 'min:0'],
        ]);
        $data['buy_price'] ??= 0;
        $data['min_stock'] ??= 0;

        return $data;
    }
}
