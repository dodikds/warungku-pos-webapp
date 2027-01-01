<?php

namespace App\Services;

use App\Models\Sale;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SaleService
{
    public const METHODS = ['cash', 'qris', 'transfer', 'debit', 'ewallet'];

    public function __construct(private StockService $stock) {}

    public static function rules(int $tenantId): array
    {
        return [
            'client_uuid' => ['required', 'uuid'],
            'customer_id' => ['nullable', Rule::exists('customers', 'id')->where('tenant_id', $tenantId)],
            'discount' => ['integer', 'min:0'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_id' => ['required', 'integer', Rule::exists('products', 'id')->where('tenant_id', $tenantId)],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:100000'],
            'items.*.discount' => ['integer', 'min:0'],
            'items.*.price' => ['integer', 'min:0'],
            'payments' => ['required', 'array', 'min:1', 'max:5'],
            'payments.*.method' => ['required', Rule::in(self::METHODS)],
            'payments.*.amount' => ['required', 'integer', 'min:0'],
            'sold_at' => ['nullable', 'date'],
            'tax_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ];
    }

    /**
     * $offline = transaksi sudah terjadi di aplikasi kasir: harga & pajak di struk
     * dipakai apa adanya dan stok boleh minus. Online: harga selalu dari server.
     * Idempoten berdasarkan client_uuid.
     */
    public function create(array $data, bool $offline = false): Sale
    {
        $user = auth()->user();
        if ($existing = $this->find($data['client_uuid'])) {
            return $existing;
        }

        try {
            return DB::transaction(function () use ($data, $offline, $user) {
                $tenant = $user->tenant;
                $products = $this->stock->lock(array_column($data['items'], 'product_id'));
                $lines = [];
                $subtotal = 0;

                foreach ($data['items'] as $item) {
                    $p = $products[$item['product_id']];
                    if (! $offline && $p->trashed()) {
                        throw ValidationException::withMessages(['items' => "Produk {$p->name} sudah dihapus."]);
                    }
                    $price = $offline ? (int) ($item['price'] ?? $p->sell_price) : $p->sell_price;
                    $gross = $price * $item['qty'];
                    $discount = min((int) ($item['discount'] ?? 0), $gross);
                    $lines[] = [
                        'product_id' => $p->id, 'name' => $p->name, 'qty' => $item['qty'],
                        'price' => $price, 'cost' => $p->buy_price, 'discount' => $discount, 'total' => $gross - $discount,
                    ];
                    $subtotal += $gross - $discount;
                }

                $discount = min((int) ($data['discount'] ?? 0), $subtotal);
                $rate = $offline ? (float) ($data['tax_percent'] ?? $tenant->tax_percent) : $tenant->tax_percent;
                // Bilangan bulat murni, sama persis dengan hitungan web & aplikasi.
                $tax = intdiv(($subtotal - $discount) * (int) round($rate * 100) + 5000, 10000);
                $total = $subtotal - $discount + $tax;
                $paid = array_sum(array_column($data['payments'], 'amount'));
                $cash = collect($data['payments'])->where('method', 'cash')->sum('amount');

                if ($paid < $total) {
                    throw ValidationException::withMessages(['payments' => 'Pembayaran kurang dari total.']);
                }
                if ($paid - $total > $cash) {
                    throw ValidationException::withMessages(['payments' => 'Kembalian hanya bisa dari uang tunai.']);
                }

                $soldAt = $offline && ! empty($data['sold_at'])
                    ? Carbon::parse($data['sold_at'])->setTimezone(config('app.timezone'))->min(now())
                    : now();

                $sale = Sale::create([
                    'user_id' => $user->id, 'customer_id' => $data['customer_id'] ?? null,
                    'client_uuid' => $data['client_uuid'],
                    'code' => 'TRX-'.$soldAt->format('ymd').'-'.Str::upper(Str::random(8)),
                    'subtotal' => $subtotal, 'discount' => $discount, 'tax' => $tax, 'total' => $total,
                    'paid' => $paid, 'change' => $paid - $total, 'sold_at' => $soldAt,
                ]);
                $sale->items()->createMany($lines);
                $sale->payments()->createMany($data['payments']);

                foreach ($lines as $line) {
                    $this->stock->move($products[$line['product_id']], -$line['qty'], 'sale', $sale->code,
                        $offline || $tenant->allow_negative_stock);
                }

                return $sale->load('items', 'payments', 'customer');
            }, 3);
        } catch (UniqueConstraintViolationException $e) {
            // Dua pengiriman bersamaan: kembalikan yang sudah tersimpan.
            return $this->find($data['client_uuid']) ?? throw $e;
        }
    }

    public function void(Sale $sale): Sale
    {
        return DB::transaction(function () use ($sale) {
            $sale = Sale::whereKey($sale->id)->lockForUpdate()->firstOrFail();
            if ($sale->status === 'void') {
                throw ValidationException::withMessages(['sale' => 'Transaksi sudah dibatalkan.']);
            }
            $products = $this->stock->lock($sale->items->pluck('product_id')->all());
            foreach ($sale->items as $item) {
                $this->stock->move($products[$item->product_id], $item->qty, 'void', $sale->code);
            }
            $sale->update(['status' => 'void']);

            return $sale->load('items', 'payments', 'customer');
        }, 3);
    }

    private function find(string $uuid): ?Sale
    {
        return Sale::with('items', 'payments', 'customer')->where('client_uuid', $uuid)->first();
    }
}
