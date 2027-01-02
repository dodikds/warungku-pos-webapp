<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Tenant;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class BillingService
{
    /** Pilihan paket beserta harganya setelah diskon, termasuk kuota tambahan; `normal` adalah harga tanpa diskon. */
    public static function plans(int $extraUsers = 0): array
    {
        return collect(config('pos.plans'))->map(function (int $discount, int $months) use ($extraUsers) {
            $normal = (config('pos.price_monthly') + $extraUsers * config('pos.price_user')) * $months;

            return ['months' => $months, 'discount' => $discount, 'normal' => $normal, 'price' => (int) round($normal * (100 - $discount) / 100)];
        })->values()->all();
    }

    /** Satu toko paling banyak punya satu tagihan langganan yang belum dibayar. */
    public function createInvoice(int $months): Invoice
    {
        return $this->lockInvoices(function (Tenant $tenant) use ($months) {
            return $this->replacePending([
                'type' => 'plan', 'months' => $months, 'extra_users' => $tenant->renew_users,
                'amount' => collect(static::plans($tenant->renew_users))->firstWhere('months', $months)['price'],
            ], [
                // Dibayar sebelum masa aktif habis supaya layanan tidak terputus.
                'due_at' => now()->max($tenant->active_until),
            ]);
        });
    }

    /** Begitu juga tagihan kuota: paling banyak satu. Periodenya sampai masa aktif toko saat tagihan dibuat. */
    public function createQuotaInvoice(int $users): Invoice
    {
        return $this->lockInvoices(function (Tenant $tenant) use ($users) {
            if (! $tenant->is_active) {
                throw ValidationException::withMessages(['users' => 'Langganan tidak aktif. Pilih paket langganan dulu.']);
            }

            return $this->replacePending([
                'type' => 'quota', 'months' => 0, 'extra_users' => $users, 'amount' => $users * UserQuota::price($tenant),
                'period_end' => $tenant->active_until,
            ], ['due_at' => $tenant->active_until]);
        });
    }

    /** Ubah kuota untuk perpanjangan berikutnya; tagihan langganan yang belum dibayar ikut disesuaikan. */
    public function setRenewUsers(Tenant $tenant, int $users): array
    {
        $tenant->update(['renew_users' => $users]);
        $pending = Invoice::where(['status' => 'pending', 'type' => 'plan'])->latest('id')->first();
        $changed = $pending && $pending->extra_users !== $users;
        if ($changed) {
            $this->createInvoice($pending->months);
        }

        return UserQuota::summary($tenant) + ['invoice_updated' => $changed];
    }

    private function lockInvoices(callable $callback): Invoice
    {
        $id = auth()->user()->tenant_id;

        return Cache::lock("invoice-$id", 30)->block(20, fn () => $callback(Tenant::findOrFail($id)));
    }

    private function replacePending(array $same, array $extra): Invoice
    {
        $invoice = Invoice::where(['status' => 'pending'] + $same)->latest('id')->first()
            ?? Invoice::create($same + $extra + [
                'code' => Invoice::newCode(),
                'method' => 'manual', // menjadi midtrans saat halaman bayarnya dibuat
                'users' => Invoice::activeUsers(auth()->user()->tenant_id),
            ]);
        // Pilihan terakhir menggantikan yang lama. Bila yang lama terlanjur dibayar, markPaid tetap menerimanya.
        $this->cancel(Invoice::where(['status' => 'pending', 'type' => $same['type']])->whereKeyNot($invoice->id)->get());

        return $invoice->refresh();
    }

    /** @param  iterable<Invoice>  $invoices */
    private function cancel(iterable $invoices): void
    {
        foreach ($invoices as $old) {
            $old->update(['status' => 'cancelled']);
            if ($old->payment_order && Midtrans::enabled()) {
                Midtrans::cancel($old->payment_order);
            }
        }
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
            'Paket: '.Str::after($invoice->label(), 'Langganan '),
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
        $paid = DB::transaction(function () use ($invoiceId) {
            $invoice = Invoice::withoutGlobalScope('tenant')->lockForUpdate()->findOrFail($invoiceId);
            if ($invoice->status === 'paid') {
                return null;
            }
            $tenant = Tenant::lockForUpdate()->findOrFail($invoice->tenant_id);
            if ($invoice->type === 'quota') {
                // Dibayar setelah periodenya lewat: lamanya tetap diberikan, dihitung dari sekarang.
                $end = $invoice->period_end->isFuture() ? $invoice->period_end : now()->addSeconds((int) $invoice->created_at->diffInSeconds($invoice->period_end));
                $period = ['period_start' => now(), 'period_end' => $end];
                $tenant->increment('renew_users', $invoice->extra_users);
            } else {
                $period = $tenant->nextPeriod($invoice->months);
                $tenant->update(['active_until' => $period['period_end'], 'is_trial' => false]);
            }
            $invoice->update(['status' => 'paid', 'paid_at' => now()] + $period);

            return $invoice;
        });
        if (! $paid) {
            return;
        }
        // Tagihan lain yang hitungannya jadi usang: kuota setelah diperpanjang, langganan setelah kuotanya berubah.
        $stale = Invoice::withoutGlobalScope('tenant')->where('tenant_id', $paid->tenant_id)->where('status', 'pending');
        $this->cancel($paid->type === 'quota'
            ? $stale->where('type', 'plan')->where('extra_users', '!=', Tenant::findOrFail($paid->tenant_id)->renew_users)->get()
            : $stale->where('type', 'quota')->get());
    }
}
