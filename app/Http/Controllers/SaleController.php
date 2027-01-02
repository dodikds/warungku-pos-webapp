<?php

namespace App\Http\Controllers;

use App\Models\HeldSale;
use App\Models\Sale;
use App\Services\SaleService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SaleController extends Controller
{
    public function __construct(private SaleService $sales) {}

    public function index(Request $request)
    {
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        $q = Sale::with('items', 'payments', 'customer', 'user:id,name')->latest('sold_at')->latest('id');
        if ($request->user()->role === 'cashier') {
            $q->where('user_id', $request->user()->id);
        }
        if ($request->filled('from')) {
            $q->where('sold_at', '>=', Carbon::parse($request->query('from'))->startOfDay());
        }
        if ($request->filled('to')) {
            $q->where('sold_at', '<=', Carbon::parse($request->query('to'))->endOfDay());
        }

        return $q->paginate(30);
    }

    public function store(Request $request)
    {
        // Hanya di sini: sync() menerima semua metode, sebab transaksinya sudah terjadi dan tidak boleh hilang.
        $rules = SaleService::rules($request->user()->tenant_id);
        $rules['payments.*.method'] = ['required', Rule::in(config('pos.payment_methods'))];
        $data = $request->validate($rules, ['payments.*.method.in' => 'Metode pembayaran ini sedang dinonaktifkan.']);

        return response()->json($this->sales->create($data), 201);
    }

    public function void(Sale $sale)
    {
        return $this->sales->void($sale);
    }

    /**
     * Sinkronisasi transaksi offline. Tiap transaksi diproses sendiri-sendiri supaya
     * satu data rusak tidak menahan antrean. Tidak memakai middleware langganan:
     * transaksi yang dibuat saat masih aktif tetap diterima setelah masa aktif habis.
     */
    public function sync(Request $request)
    {
        $request->validate(['sales' => ['required', 'array', 'max:50']]);
        $tenant = $request->user()->tenant;
        $results = [];

        foreach ($request->input('sales') as $row) {
            $uuid = is_array($row) ? ($row['client_uuid'] ?? null) : null;
            try {
                $data = Validator::make((array) $row, SaleService::rules($tenant->id) + ['sold_at' => ['required', 'date']])->validate();
                $exists = Sale::where('client_uuid', $data['client_uuid'])->exists();
                if (! $exists && ! $tenant->is_active) {
                    $soldAt = Carbon::parse($data['sold_at']);
                    if ($soldAt->gt($tenant->active_until) || $soldAt->lt(now()->subDays(30))) {
                        throw ValidationException::withMessages(['subscription' => 'Masa aktif habis. Perpanjang lalu sinkronkan lagi.']);
                    }
                }
                $sale = $this->sales->create($data, offline: true);
                $results[] = ['client_uuid' => $uuid, 'ok' => true, 'code' => $sale->code];
            } catch (ValidationException $e) {
                $results[] = ['client_uuid' => $uuid, 'ok' => false, 'error' => collect($e->errors())->flatten()->first()];
            }
        }

        return ['results' => $results];
    }

    public function held(Request $request)
    {
        return HeldSale::latest()->limit(100)->get();
    }

    public function hold(Request $request)
    {
        $data = $request->validate(['label' => ['required', 'string', 'max:100'], 'payload' => ['required', 'array']]);

        return response()->json(HeldSale::create($data + ['user_id' => $request->user()->id]), 201);
    }

    public function release(HeldSale $held)
    {
        $held->delete();

        return response()->noContent();
    }
}
