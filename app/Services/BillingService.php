<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class BillingService
{
    public function createInvoice(int $months): Invoice
    {
        $key = config('pos.midtrans.server_key');
        $invoice = Invoice::create([
            'code' => 'INV-'.now()->format('ymd').'-'.Str::upper(Str::random(10)),
            'months' => $months,
            'amount' => config('pos.price_monthly') * $months,
            'method' => $key ? 'midtrans' : 'manual',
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
            $from = $tenant->active_until->isFuture() ? $tenant->active_until : now();
            $tenant->update(['active_until' => $from->copy()->addMonthsNoOverflow($invoice->months), 'is_trial' => false]);
            $invoice->update(['status' => 'paid', 'paid_at' => now()]);
        });
    }
}
