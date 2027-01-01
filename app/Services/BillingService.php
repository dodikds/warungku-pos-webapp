<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Tenant;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class BillingService
{
    /** Pilihan paket beserta harganya setelah diskon; `normal` adalah harga tanpa diskon. */
    public static function plans(): array
    {
        return collect(config('pos.plans'))->map(function (int $discount, int $months) {
            $normal = config('pos.price_monthly') * $months;

            return ['months' => $months, 'discount' => $discount, 'normal' => $normal, 'price' => (int) round($normal * (100 - $discount) / 100)];
        })->values()->all();
    }

    /** Satu toko paling banyak punya satu tagihan yang belum dibayar. */
    public function createInvoice(int $months): Invoice
    {
        $amount = collect(static::plans())->firstWhere('months', $months)['price'];

        return Cache::lock('invoice-'.auth()->user()->tenant_id, 30)->block(20, function () use ($months, $amount) {
            $invoice = Invoice::where(['status' => 'pending', 'months' => $months, 'amount' => $amount])->latest('id')->first()
                ?? Invoice::create([
                    'code' => Invoice::newCode(),
                    'months' => $months,
                    'amount' => $amount,
                    'method' => 'manual', // menjadi midtrans saat halaman bayarnya dibuat
                    // Dibayar sebelum masa aktif habis supaya layanan tidak terputus.
                    'due_at' => now()->max(auth()->user()->tenant->active_until),
                    'users' => Invoice::activeUsers(auth()->user()->tenant_id),
                ]);
            // Pilihan terakhir menggantikan yang lama. Bila yang lama terlanjur dibayar, markPaid tetap menerimanya.
            foreach (Invoice::where('status', 'pending')->whereKeyNot($invoice->id)->get() as $old) {
                $old->update(['status' => 'cancelled']);
                if ($old->payment_order && Midtrans::enabled()) {
                    Midtrans::cancel($old->payment_order);
                }
            }

            return $invoice->refresh();
        });
    }

    /** Siapkan halaman bayar. Bila Midtrans dimatikan, tagihan disiapkan untuk transfer manual. */
    public function pay(Invoice $invoice, string $finishUrl): Invoice
    {
        if (! Midtrans::enabled()) {
            abort_if($invoice->status === 'cancelled', 409, 'Tagihan ini sudah diganti. Muat ulang halaman tagihan.');
            if ($invoice->status === 'pending') {
                $invoice->update(['method' => 'manual', 'payment_url' => null]);
                $invoice->confirm_url = $this->confirmUrl($invoice);
            }

            return $invoice;
        }

        return Cache::lock("pay-{$invoice->id}", 60)->block(20, function () use ($invoice, $finishUrl) {
            $invoice->refresh();
            try {
                $this->sync($invoice);
                abort_if($invoice->status === 'cancelled', 409, 'Tagihan ini sudah diganti. Muat ulang halaman tagihan.');
                if ($invoice->status === 'paid' || ($invoice->payment_url && $invoice->payment_expires_at?->isFuture())) {
                    return $invoice;
                }
                if ($invoice->payment_order) {
                    Midtrans::cancel($invoice->payment_order);
                }
                // order_id tidak boleh dipakai ulang: percobaan kedua dan seterusnya diberi akhiran ~2, ~3, ...
                $last = $invoice->payment_order ? (int) (explode('~', $invoice->payment_order)[1] ?? 1) : 0;
                $order = $invoice->code.($last ? '~'.($last + 1) : '');
                $expires = now()->addHours(Midtrans::HOURS)->subMinutes(10);
                $invoice->update(['payment_url' => Midtrans::page($order, $invoice, $finishUrl), 'payment_order' => $order, 'payment_expires_at' => $expires, 'method' => 'midtrans']);
            } catch (ConnectionException|RequestException|\RuntimeException $e) {
                throw_if($e instanceof HttpExceptionInterface, $e);
                report($e);
                abort(502, 'Midtrans tidak merespons. Coba lagi sebentar lagi.');
            }

            return $invoice;
        });
    }

    /** WhatsApp ke pengelola dengan format konfirmasi yang sudah terisi, atau null bila nomornya belum diatur. */
    public function confirmUrl(Invoice $invoice): ?string
    {
        $number = config('pos.whatsapp');
        $user = auth()->user();
        $text = implode("\n", [
            'KONFIRMASI PEMBAYARAN '.mb_strtoupper(config('pos.brand')),
            "No. Invoice: {$invoice->code}",
            "Nama Toko: {$user->tenant->name}",
            "Email: {$user->email}",
            "Paket: {$invoice->months} bulan",
            'Jumlah: Rp'.number_format($invoice->amount, 0, ',', '.'),
            'Tgl Transfer: ',
            'Nama Pengirim: ',
            '(Lampirkan foto bukti transfer)',
        ]);

        return $number ? "https://wa.me/{$number}?text=".rawurlencode($text) : null;
    }

    /** Tanyakan status ke Midtrans; berguna saat kabar otomatisnya tidak sampai ke server ini. */
    public function sync(Invoice $invoice): void
    {
        if ($invoice->status === 'paid' || ! $invoice->payment_order || ! Midtrans::enabled()) {
            return;
        }
        if ($data = Midtrans::status($invoice->payment_order)) {
            $this->apply($invoice, $data);
        }
    }

    /** Terapkan status transaksi yang sudah dipastikan berasal dari Midtrans. */
    public function apply(Invoice $invoice, array $data): void
    {
        abort_unless((int) round((float) ($data['gross_amount'] ?? 0)) === $invoice->amount, 422);
        if (Midtrans::isPaid($data)) {
            $this->markPaid($invoice->id);
        } elseif (in_array($data['transaction_status'], ['cancel', 'expire'], true) && ($data['order_id'] ?? null) === $invoice->payment_order) {
            // Yang berakhir hanya halaman bayarnya; tagihannya tetap ada dan bisa dibayar lagi.
            $invoice->update(['payment_url' => null]);
        }
        $invoice->refresh();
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
