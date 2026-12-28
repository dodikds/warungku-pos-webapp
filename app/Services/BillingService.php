<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Tenant;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class BillingService
{
    /** Satu toko paling banyak punya satu tagihan yang belum dibayar. */
    public function createInvoice(int $months): Invoice
    {
        $key = config('pos.midtrans.server_key');
        $amount = config('pos.price_monthly') * $months;
        $method = $key ? 'midtrans' : 'manual';

        return Cache::lock('invoice-'.auth()->user()->tenant_id, 30)->block(20, function () use ($months, $amount, $method, $key) {
            $same = Invoice::where(['status' => 'pending', 'months' => $months, 'amount' => $amount, 'method' => $method])->latest('id')->first();
            $invoice = $same ?? $this->newInvoice($months, $amount, $method, $key);
            // Pilihan terakhir menggantikan yang lama. Bila yang lama terlanjur dibayar, markPaid tetap menerimanya.
            Invoice::where('status', 'pending')->whereKeyNot($invoice->id)->update(['status' => 'cancelled']);

            return $invoice;
        });
    }

    private function newInvoice(int $months, int $amount, string $method, ?string $key): Invoice
    {
        $invoice = Invoice::create([
            'code' => Invoice::newCode(),
            'months' => $months,
            'amount' => $amount,
            'method' => $method,
            // Dibayar sebelum masa aktif habis supaya layanan tidak terputus.
            'due_at' => now()->max(auth()->user()->tenant->active_until),
            'users' => Invoice::activeUsers(auth()->user()->tenant_id),
        ]);

        if ($key) {
            $host = config('pos.midtrans.production') ? 'app.midtrans.com' : 'app.sandbox.midtrans.com';
            $res = Http::withBasicAuth($key, '')->timeout(15)->post("https://{$host}/snap/v1/transactions", [
                'transaction_details' => ['order_id' => $invoice->code, 'gross_amount' => $invoice->amount],
                'customer_details' => ['first_name' => auth()->user()->name, 'email' => auth()->user()->email],
            ]);
            if ($res->failed()) {
                $invoice->delete();
                abort(502, 'Gerbang pembayaran tidak merespons. Coba lagi.');
            }
            $invoice->update(['payment_url' => $res->json('redirect_url')]);
        }

        return $invoice->refresh();
    }

    /** Idempoten: invoice yang sama tidak memperpanjang dua kali. */
    public function markPaid(int $invoiceId): void
    {
        DB::transaction(function () use ($invoiceId) {
            $invoice = Invoice::withoutGlobalScope('tenant')->lockForUpdate()->findOrFail($invoiceId);
            if ($invoice->status === 'paid') {
                return;
            }
            $tenant = Tenant::lockForUpdate()->findOrFail($invoice->tenant_id);
            $period = $tenant->nextPeriod($invoice->months);
            $tenant->update(['active_until' => $period['period_end'], 'is_trial' => false]);
            $invoice->update(['status' => 'paid', 'paid_at' => now()] + $period);
        });
    }
}
