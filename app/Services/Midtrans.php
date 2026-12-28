<?php

namespace App\Services;

use App\Models\Invoice;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/** Percakapan dengan Midtrans: halaman bayar (Snap), status, dan pembatalan. */
class Midtrans
{
    public const HOURS = 24;

    public static function enabled(): bool
    {
        return config('pos.midtrans.enabled') && config('pos.midtrans.server_key');
    }

    /** Buat halaman bayar baru dan kembalikan alamatnya. */
    public static function page(string $order, Invoice $invoice, string $finishUrl): string
    {
        $expiry = ['unit' => 'hours', 'duration' => self::HOURS];

        return self::http(15)->post(self::host('app').'/snap/v1/transactions', [
            'transaction_details' => ['order_id' => $order, 'gross_amount' => $invoice->amount],
            'item_details' => [['id' => 'langganan', 'price' => $invoice->amount, 'quantity' => 1, 'name' => "Langganan {$invoice->months} bulan"]],
            'customer_details' => ['first_name' => auth()->user()->name, 'email' => auth()->user()->email],
            'callbacks' => ['finish' => $finishUrl],
            'expiry' => $expiry,
            'page_expiry' => $expiry,
        ])->throw()->json('redirect_url') ?? throw new \RuntimeException('Midtrans tidak mengirim alamat halaman bayar.');
    }

    /** Isi status transaksi, atau null bila pembeli belum memilih cara bayar. */
    public static function status(string $order): ?array
    {
        $data = self::http(6)->get(self::host('api')."/v2/{$order}/status")->json();

        return isset($data['transaction_status']) ? $data : null;
    }

    /** Matikan cara bayar yang sudah dipilih (misalnya nomor VA) supaya tidak terbayar dua kali. */
    public static function cancel(string $order): void
    {
        rescue(fn () => self::http(6)->post(self::host('api')."/v2/{$order}/cancel"), report: false);
    }

    public static function isPaid(array $data): bool
    {
        return $data['transaction_status'] === 'settlement' || ($data['transaction_status'] === 'capture' && ($data['fraud_status'] ?? '') === 'accept');
    }

    private static function host(string $name): string
    {
        return "https://{$name}.".(config('pos.midtrans.production') ? '' : 'sandbox.').'midtrans.com';
    }

    private static function http(int $timeout): PendingRequest
    {
        return Http::withBasicAuth(config('pos.midtrans.server_key'), '')->acceptJson()->timeout($timeout)->connectTimeout(5)
            // PHP di Windows sering tidak punya daftar CA; pakai milik sistem operasi.
            ->withOptions(['curl' => [CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA]]);
    }
}
