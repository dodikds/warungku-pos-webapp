<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\HeldSale;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    public function dashboard(Request $request)
    {
        $today = Sale::where('status', 'completed')->where('sold_at', '>=', today());
        if ($request->user()->role === 'cashier') {
            $today->where('user_id', $request->user()->id);

            return ['today_total' => (int) (clone $today)->sum('total'), 'today_count' => $today->count()];
        }

        $range = [today()->subDays(6), now()];
        $daily = $this->daily(...$range);

        return [
            'today_total' => (int) (clone $today)->sum('total'),
            'today_count' => $today->count(),
            'customers' => Customer::count(),
            'products' => Product::count(),
            'chart' => collect(range(6, 0))->map(function ($i) use ($daily) {
                $d = today()->subDays($i)->toDateString();

                return ['date' => $d, 'total' => (int) ($daily[$d]->total ?? 0)];
            }),
            'best' => $this->best(today()->subDays(29), now(), 5),
            'low_stock' => Product::whereColumn('stock', '<=', 'min_stock')->orderBy('stock')->limit(10)->get(['id', 'name', 'stock', 'min_stock']),
        ];
    }

    /**
     * Beranda aplikasi ponsel. Periode berjalan dibandingkan dengan periode sebelumnya
     * yang sama panjang dan dipotong di jam yang sama, supaya perbandingannya adil.
     * Kasir hanya melihat penjualannya sendiri, tanpa pembelian dan laba.
     */
    public function overview(Request $request)
    {
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $from = Carbon::parse($data['from'])->startOfDay();
        $lastDay = Carbon::parse($data['to'])->startOfDay();
        $days = (int) round($from->diffInDays($lastDay)) + 1;
        abort_if($days > 366, 422, 'Rentang tanggal maksimal 366 hari.');
        $to = $lastDay->copy()->endOfDay()->min(now())->max($from);

        $user = $request->user();
        $cashier = $user->role === 'cashier' ? $user->id : null;
        $shift = fn (int $n) => [$from->copy()->subDays($n), $to->copy()->subDays($n)];
        $prev = $shift($days);
        $weekFrom = $lastDay->copy()->subDays(6);
        $week = $this->daily($weekFrom, $lastDay->copy()->endOfDay(), $cashier);
        $daily = $days > 1 ? $this->daily($from, $to, $cashier) : collect();
        $fill = fn (Carbon $start, int $n, $rows) => collect(range(0, $n - 1))->map(function ($i) use ($start, $rows) {
            $d = $start->copy()->addDays($i)->toDateString();

            return ['date' => $d, 'total' => (int) ($rows[$d]->total ?? 0)];
        });

        $held = HeldSale::get(['id', 'payload']);

        return [
            'current' => $this->stats($from, $to, $cashier),
            'previous' => $this->stats($prev[0], $prev[1], $cashier),
            'last_week' => $days === 1 ? $this->stats(...[...$shift(7), $cashier]) : null,
            'hourly' => $this->hourly($from, $to, $cashier),
            'previous_hourly' => $days === 1 ? $this->hourly($prev[0], $prev[1], $cashier) : null,
            'daily' => $days > 1 ? $fill($from, $days, $daily) : [],
            'week' => $fill($weekFrom, 7, $week),
            'best' => $this->best($from, $to, 5, $cashier),
            'unpaid' => ['count' => $held->count(), 'total' => $held->sum(fn ($h) => $this->heldTotal($h->payload, $user->tenant->tax_percent))],
            'low_stock' => Product::whereColumn('stock', '<=', 'min_stock')->count(),
            'expenses' => $cashier ? null : Purchase::with('supplier')->whereBetween('created_at', [$from, $to])->latest('id')->limit(50)->get()
                ->map(fn ($p) => ['code' => $p->code, 'supplier' => $p->supplier?->name, 'note' => $p->note, 'total' => (int) $p->total - (int) $p->returned_total]),
        ];
    }

    private function stats($from, $to, ?int $cashier): array
    {
        $sales = Sale::where('status', 'completed')->whereBetween('sold_at', [$from, $to])
            ->when($cashier, fn ($q) => $q->where('user_id', $cashier))
            ->selectRaw('COUNT(*) c, COALESCE(SUM(total),0) total, COALESCE(SUM(subtotal),0) subtotal, COALESCE(SUM(discount),0) discount')->first();
        $items = $this->items($from, $to, $cashier)
            ->selectRaw('COALESCE(SUM(sale_items.qty),0) qty, COUNT(DISTINCT sale_items.product_id) products, COALESCE(SUM(sale_items.cost * sale_items.qty),0) cogs')->first();

        return [
            'total' => (int) $sales->total,
            'count' => (int) $sales->c,
            'qty' => (int) $items->qty,
            'products' => (int) $items->products,
            // Semua transaksi dibayar lunas, jadi uang masuk = total penjualan.
            'cash_in' => (int) $sales->total,
            'expenses' => $cashier ? null : (int) Purchase::whereBetween('created_at', [$from, $to])->sum(DB::raw('total - returned_total')),
            'profit' => $cashier ? null : (int) $sales->subtotal - (int) $sales->discount - (int) $items->cogs,
        ];
    }

    /** Total per jam, 24 angka (indeks = jam). */
    private function hourly($from, $to, ?int $cashier): array
    {
        $rows = Sale::where('status', 'completed')->whereBetween('sold_at', [$from, $to])
            ->when($cashier, fn ($q) => $q->where('user_id', $cashier))
            ->selectRaw('SUBSTR(sold_at, 12, 2) h, SUM(total) total')->groupBy('h')->pluck('total', 'h');

        return array_map(fn ($h) => (int) ($rows[sprintf('%02d', $h)] ?? 0), range(0, 23));
    }

    /** Payload nota ditahan berasal dari web dan tidak divalidasi isinya. */
    private function heldTotal($payload, $taxPercent): int
    {
        $num = fn ($v) => is_numeric($v) ? max(0, (int) $v) : 0;
        $items = is_array($payload['items'] ?? null) ? $payload['items'] : [];
        $subtotal = 0;
        foreach ($items as $i) {
            if (is_array($i)) {
                $subtotal += max(0, $num($i['price'] ?? 0) * $num($i['qty'] ?? 0) - $num($i['discount'] ?? 0));
            }
        }
        $base = max(0, $subtotal - $num($payload['discount'] ?? 0));

        return $base + intdiv($base * (int) round($taxPercent * 100) + 5000, 10000);
    }

    public function summary(Request $request)
    {
        $data = $request->validate(['from' => ['required', 'date'], 'to' => ['required', 'date', 'after_or_equal:from']]);
        $from = Carbon::parse($data['from'])->startOfDay();
        $to = Carbon::parse($data['to'])->endOfDay();

        $sales = Sale::where('status', 'completed')->whereBetween('sold_at', [$from, $to]);
        $totals = (clone $sales)->selectRaw('COUNT(*) c, COALESCE(SUM(total),0) total, COALESCE(SUM(subtotal),0) subtotal, COALESCE(SUM(discount),0) discount, COALESCE(SUM(tax),0) tax')->first();
        $cogs = (int) $this->items($from, $to)->sum(DB::raw('sale_items.cost * sale_items.qty'));
        $daily = $this->daily($from, $to)->values();

        return [
            'count' => (int) $totals->c,
            'revenue' => (int) $totals->total,
            'tax' => (int) $totals->tax,
            'cogs' => $cogs,
            // Laba kotor: penjualan bersih (tanpa pajak) dikurangi modal.
            'gross_profit' => (int) $totals->subtotal - (int) $totals->discount - $cogs,
            'purchases' => (int) Purchase::whereBetween('created_at', [$from, $to])->sum(DB::raw('total - returned_total')),
            'daily' => $daily,
            'monthly' => $daily->groupBy(fn ($r) => substr($r->date, 0, 7))
                ->map(fn ($rows, $m) => ['month' => $m, 'total' => $rows->sum(fn ($r) => (int) $r->total), 'count' => $rows->sum('count')])->values(),
            'cashiers' => (clone $sales)->join('users', 'users.id', '=', 'sales.user_id')
                ->groupBy('users.id', 'users.name')->selectRaw('users.name, COUNT(*) count, SUM(sales.total) total')->orderByDesc('total')->get(),
            'best' => $this->best($from, $to, 20),
            'stock' => Product::orderBy('stock')->limit(500)->get(['id', 'name', 'stock', 'min_stock', 'buy_price']),
        ];
    }

    private function daily($from, $to, ?int $cashier = null)
    {
        return Sale::where('status', 'completed')->whereBetween('sold_at', [$from, $to])
            ->when($cashier, fn ($q) => $q->where('user_id', $cashier))
            ->selectRaw('DATE(sold_at) date, COUNT(*) count, SUM(total) total')
            ->groupBy('date')->orderBy('date')->get()->keyBy('date');
    }

    /** sale_items tidak punya tenant_id, jadi selalu join lewat Sale (ter-scope). */
    private function items($from, $to, ?int $cashier = null)
    {
        return Sale::join('sale_items', 'sale_items.sale_id', '=', 'sales.id')
            ->where('sales.status', 'completed')->whereBetween('sales.sold_at', [$from, $to])
            ->when($cashier, fn ($q) => $q->where('sales.user_id', $cashier));
    }

    private function best($from, $to, int $limit, ?int $cashier = null)
    {
        return $this->items($from, $to, $cashier)
            ->groupBy('sale_items.product_id', 'sale_items.name')
            ->selectRaw('sale_items.name, SUM(sale_items.qty) qty, SUM(sale_items.total) total')
            ->orderByDesc('qty')->limit($limit)->get();
    }
}
