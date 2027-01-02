<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Services\BillingService;
use App\Services\Midtrans;
use App\Services\UserQuota;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BillingController extends Controller
{
    public function __construct(private BillingService $billing) {}

    public function index(Request $request)
    {
        // Tagihan yang diganti pun ikut ditanyakan, sebab halaman bayarnya masih bisa terbayar.
        Invoice::whereIn('status', ['pending', 'cancelled'])->whereNotNull('payment_order')->where('payment_expires_at', '>', now()->subDay())
            ->latest('id')->limit(3)->get()->each(fn (Invoice $i) => rescue(fn () => $this->billing->sync($i)));

        $tenant = $request->user()->tenant()->first();
        $invoices = Invoice::where('status', '!=', 'cancelled')->latest()->latest('id')->limit(50)->get();
        // Periode tagihan yang belum dibayar baru pasti saat lunas; ini perkiraan bila dibayar sekarang.
        $invoices->where('status', 'pending')->each(fn (Invoice $i) => $i->forceFill(($i->type === 'plan' ? $tenant->nextPeriod($i->months) : []) + ['confirm_url' => $this->billing->confirmUrl($i)]));

        return [
            'tenant' => $tenant,
            'active_users' => UserQuota::used($tenant),
            'quota' => UserQuota::summary($tenant),
            'price_monthly' => config('pos.price_monthly'),
            'plans' => BillingService::plans($tenant->renew_users),
            'online_payment' => Midtrans::enabled(),
            'bank_info' => config('pos.bank_info'),
            'invoices' => $invoices,
        ];
    }

    public function store(Request $request)
    {
        $data = $request->validate(['months' => ['required', 'integer', Rule::in(array_keys(config('pos.plans')))]]);

        return response()->json($this->billing->pay($this->billing->createInvoice((int) $data['months']), $this->finishUrl($request)), 201);
    }

    public function quota(Request $request)
    {
        return UserQuota::summary($request->user()->tenant()->first());
    }

    /** Beli tambahan kuota untuk sisa masa aktif. */
    public function buyQuota(Request $request)
    {
        $data = $request->validate(['users' => ['required', 'integer', 'min:1', 'max:50']]);

        return response()->json($this->billing->pay($this->billing->createQuotaInvoice((int) $data['users']), $this->finishUrl($request)), 201);
    }

    /** Atur kuota tambahan untuk perpanjangan berikutnya. Yang sudah dibayar tetap berlaku sampai periodenya habis. */
    public function updateQuota(Request $request)
    {
        $tenant = $request->user()->tenant()->first();
        // Saat masih aktif, menambah harus lewat pembelian supaya sisa periodenya ikut dibayar.
        $limit = $tenant->is_active ? max(UserQuota::extra($tenant), $tenant->renew_users) : 50;
        $data = $request->validate(['renew_users' => ['required', 'integer', 'min:0', "max:$limit"]]);

        return $this->billing->setRenewUsers($tenant, (int) $data['renew_users']);
    }

    /** Alamat halaman bayar untuk tagihan; `payment_url` kosong berarti transfer manual. */
    public function pay(Request $request, Invoice $invoice)
    {
        return $this->billing->pay($invoice, $this->finishUrl($request));
    }

    private function finishUrl(Request $request): string
    {
        return $request->getSchemeAndHttpHost().'/bayar-selesai';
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

        // Akhiran ~2, ~3 menandai percobaan bayar ulang untuk tagihan yang sama.
        $invoice = Invoice::where('code', explode('~', $data['order_id'])[0])->firstOrFail();
        $this->billing->apply($invoice, $data);

        return ['ok' => true];
    }

    // ---- Admin platform (pemilik SaaS) ----

    public function adminInvoices(Request $request)
    {
        abort_unless($request->user()->is_platform_admin, 403);

        return Invoice::withoutGlobalScope('tenant')->with('tenant:id,name,active_until')->where('method', '!=', 'trial')
            ->when($request->string('q')->trim()->value(), fn ($query, $q) => $query->where(fn ($w) => $w->where('code', 'like', "%$q%")->orWhereHas('tenant', fn ($t) => $t->where('name', 'like', "%$q%"))),
                // Tagihan yang sudah diganti hanya muncul bila dicari, agar tidak ikut terkonfirmasi.
                fn ($query) => $query->where('status', '!=', 'cancelled'))
            ->latest('id')->paginate(50);
    }

    public function adminConfirm(Request $request, int $id)
    {
        abort_unless($request->user()->is_platform_admin, 403);
        $replaced = Invoice::withoutGlobalScope('tenant')->findOrFail($id)->status === 'cancelled';
        abort_if($replaced && ! $request->boolean('replaced'), 409, 'Tagihan ini sudah diganti dengan tagihan lain. Muat ulang halaman, lalu periksa nomor invoice-nya.');
        $this->billing->markPaid($id);

        return response()->noContent();
    }
}
