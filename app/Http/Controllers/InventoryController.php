<?php

namespace App\Http\Controllers;

use App\Models\StockMovement;
use App\Services\StockService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class InventoryController extends Controller
{
    public function __construct(private StockService $stock) {}

    public function movements(Request $request)
    {
        $request->validate(['product_id' => ['nullable', 'integer']]);

        return StockMovement::with('product:id,name', 'user:id,name')
            ->when($request->query('product_id'), fn ($q, $id) => $q->where('product_id', $id))
            ->latest('id')->paginate(50);
    }

    /** mode in/out: qty = selisih. mode opname: qty = hasil hitung fisik. */
    public function adjust(Request $request)
    {
        $data = $request->validate([
            'mode' => ['required', Rule::in(['in', 'out', 'opname'])],
            'note' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1', 'max:500'],
            'items.*.product_id' => ['required', 'distinct', Rule::exists('products', 'id')->where('tenant_id', $request->user()->tenant_id)->whereNull('deleted_at')],
            'items.*.qty' => ['required', 'integer', 'min:0', 'max:1000000'],
        ]);

        DB::transaction(function () use ($data) {
            $products = $this->stock->lock(array_column($data['items'], 'product_id'));
            foreach ($data['items'] as $item) {
                $p = $products[$item['product_id']];
                $delta = match ($data['mode']) {
                    'in' => $item['qty'],
                    'out' => -$item['qty'],
                    'opname' => $item['qty'] - $p->stock,
                };
                if ($delta !== 0) {
                    $this->stock->move($p, $delta, $data['mode'], $data['note'] ?? null);
                }
            }
        }, 3);

        return response()->noContent();
    }
}
