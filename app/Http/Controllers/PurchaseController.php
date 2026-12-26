<?php

namespace App\Http\Controllers;

use App\Models\Purchase;
use App\Services\StockService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PurchaseController extends Controller
{
    public function __construct(private StockService $stock) {}

    public function index()
    {
        return Purchase::with('supplier', 'items.product:id,name')->latest('id')->paginate(30);
    }

    public function store(Request $request)
    {
        $tenant = $request->user()->tenant_id;
        $data = $request->validate([
            'supplier_id' => ['nullable', Rule::exists('suppliers', 'id')->where('tenant_id', $tenant)],
            'note' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_id' => ['required', Rule::exists('products', 'id')->where('tenant_id', $tenant)->whereNull('deleted_at')],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.cost' => ['required', 'integer', 'min:0'],
        ]);

        $purchase = DB::transaction(function () use ($data, $request) {
            $products = $this->stock->lock(array_column($data['items'], 'product_id'));
            $purchase = Purchase::create([
                'user_id' => $request->user()->id,
                'supplier_id' => $data['supplier_id'] ?? null,
                'note' => $data['note'] ?? null,
                'code' => 'PB-'.now()->format('ymd').'-'.Str::upper(Str::random(8)),
                'total' => collect($data['items'])->sum(fn ($i) => $i['qty'] * $i['cost']),
            ]);
            foreach ($data['items'] as $item) {
                $product = $products[$item['product_id']];
                $purchase->items()->create($item);
                $product->buy_price = $item['cost'];
                $this->stock->move($product, $item['qty'], 'purchase', $purchase->code);
            }

            return $purchase;
        }, 3);

        return response()->json($purchase->load('items.product:id,name', 'supplier'), 201);
    }

    /** Retur pembelian: tidak boleh melebihi jumlah yang dibeli maupun stok. */
    public function return(Request $request, Purchase $purchase)
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'integer', 'distinct'],
            'items.*.qty' => ['required', 'integer', 'min:1'],
        ]);

        DB::transaction(function () use ($data, $purchase) {
            $purchase = Purchase::whereKey($purchase->id)->lockForUpdate()->firstOrFail();
            $lines = $purchase->items()->lockForUpdate()->get()->keyBy('id');
            $products = $this->stock->lock($lines->pluck('product_id')->all());

            foreach ($data['items'] as $row) {
                $line = $lines->get($row['item_id']);
                if (! $line || $row['qty'] > $line->qty - $line->returned_qty) {
                    throw ValidationException::withMessages(['items' => 'Jumlah retur melebihi pembelian.']);
                }
                $line->increment('returned_qty', $row['qty']);
                $purchase->returned_total += $row['qty'] * $line->cost;
                $this->stock->move($products[$line->product_id], -$row['qty'], 'return', $purchase->code);
            }
            $purchase->save();
        }, 3);

        return $purchase->fresh()->load('items.product:id,name', 'supplier');
    }
}
