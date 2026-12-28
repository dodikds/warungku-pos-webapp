<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\User;
use App\Services\BillingService;
use Illuminate\Http\Request;

class BillingController extends Controller
{
    public function __construct(private BillingService $billing) {}

    public function index(Request $request)
    {
        $tenant = $request->user()->tenant;
        $invoices = Invoice::where('status', '!=', 'cancelled')->latest()->latest('id')->limit(50)->get();
        // Periode tagihan yang belum dibayar baru pasti saat lunas; ini perkiraan bila dibayar sekarang.
        $invoices->where('status', 'pending')->each(fn (Invoice $i) => $i->forceFill($tenant->nextPeriod($i->months)));

        return [
            'tenant' => $tenant,
            'active_users' => User::where('tenant_id', $tenant->id)->where('is_active', true)->count(),
            'price_monthly' => config('pos.price_monthly'),
            'bank_info' => config('pos.bank_info'),
            'invoices' => $invoices,
        ];
    }

    public function store(Request $request)
    {
        $data = $request->validate(['months' => ['required', 'integer', 'in:1,3,6,12']]);

        return response()->json($this->billing->createInvoice((int) $data['months']), 201);
    }

    /** Notifikasi Midtrans. Publik, jadi wajib verifikasi signature & nominal. */
    public function midtrans(Request $request)
    {
        $key = config('pos.midtrans.server_key');
        $data = $request->validate([
            'order_id' => ['required', 'string'], 'status_code' => ['required', 'string'],
            'gross_amount' => ['required', 'string'], 'signature_key' => ['required', 'string'],
            'transaction_status' => ['required', 'string'], 'fraud_status' => ['nullable', 'string'],
        ]);
        $expected = hash('sha512', $data['order_id'].$data['status_code'].$data['gross_amount'].$key);
        abort_unless($key && hash_equals($expected, $data['signature_key']), 403);

        $invoice = Invoice::where('code', $data['order_id'])->firstOrFail();
        abort_unless((int) round((float) $data['gross_amount']) === $invoice->amount, 422);

        $status = $data['transaction_status'];
        if ($status === 'settlement' || ($status === 'capture' && ($data['fraud_status'] ?? '') === 'accept')) {
            $this->billing->markPaid($invoice->id);
        } elseif (in_array($status, ['cancel', 'deny', 'expire'], true) && $invoice->status === 'pending') {
            $invoice->update(['status' => 'cancelled']);
        }

        return ['ok' => true];
    }

    // ---- Admin platform (pemilik SaaS) ----

    public function adminInvoices(Request $request)
    {
        abort_unless($request->user()->is_platform_admin, 403);

        return Invoice::withoutGlobalScope('tenant')->with('tenant:id,name')->latest('id')->paginate(50);
    }

    public function adminConfirm(Request $request, int $id)
    {
        abort_unless($request->user()->is_platform_admin, 403);
        $this->billing->markPaid($id);

        return response()->noContent();
    }
}
