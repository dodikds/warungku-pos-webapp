<?php

/** Uji pembayaran Midtrans dengan jawaban Midtrans tiruan. Pakai: DB_DATABASE=<database uji> php tests/midtrans.php */

use App\Models\Invoice;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! preg_match('/tmp|test/', DB::getDatabaseName())) {
    exit("Tolak: pakai database uji, bukan yang utama.\n");
}
config(['pos.midtrans.enabled' => true, 'pos.midtrans.server_key' => 'kunci-uji', 'pos.midtrans.production' => false]);

function check(string $label, bool $ok, mixed $extra = ''): void
{
    echo $ok ? 'ok   ' : 'GAGAL: ', $label, $ok ? '' : ' '.json_encode($extra), "\n";
    $ok || exit(1);
}

$gateway = ['status' => [], 'down' => false, 'pages' => [], 'cancelled' => []];
Http::preventStrayRequests();
Http::fake(function ($request) use (&$gateway) {
    if ($gateway['down']) {
        return Http::response('mati', 503);
    }
    if (str_ends_with($request->url(), '/snap/v1/transactions')) {
        $order = $request['transaction_details']['order_id'];
        $gateway['pages'][$order] = $request->data();

        return Http::response(['redirect_url' => "https://bayar.test/$order"], 201);
    }
    preg_match('~/v2/([^/]+)/(\w+)$~', $request->url(), $m);
    if ($m[2] === 'cancel') {
        $gateway['cancelled'][] = $m[1];
    }

    return Http::response($gateway['status'][$m[1]] ?? ['status_code' => '404']);
});

$tenant = Tenant::create(['name' => 'uji', 'active_until' => now()->addDays(3)]);
$user = new User(['name' => 'uji', 'email' => uniqid().'@x.test', 'password' => 'rahasia123', 'role' => 'owner']);
$user->tenant_id = $tenant->id;
$user->email_verified_at = now();
$user->save();
$token = $user->createToken('web')->plainTextToken;

$call = function (string $method, string $path, array $body = []) use ($app, $token) {
    $app['auth']->forgetGuards();
    $request = Request::create("http://toko.test/api/$path", $method, $body, server: ['HTTP_AUTHORIZATION' => "Bearer $token", 'HTTP_ACCEPT' => 'application/json']);
    $response = $app->handle($request);

    return [$response->getStatusCode(), json_decode($response->getContent(), true)];
};
$state = fn (string $order, string $status, $amount = '20000.00') => ['order_id' => $order, 'transaction_status' => $status, 'gross_amount' => $amount, 'status_code' => '200'];
$hook = fn (array $d) => $call('POST', 'webhooks/midtrans', $d + ['signature_key' => hash('sha512', $d['order_id'].$d['status_code'].$d['gross_amount'].'kunci-uji')]);

// Tagihan lama yang dibuat untuk transfer manual.
$app['auth']->guard()->setUser($user);
$old = Invoice::create(['code' => 'INV-'.uniqid(), 'months' => 1, 'amount' => 20000, 'method' => 'manual'])->refresh();
[$s, $r] = $call('POST', "billing/{$old->id}/pay");
check('tagihan lama mendapat halaman bayar', $s === 200 && $r['payment_url'] === "https://bayar.test/{$old->code}" && $r['method'] === 'midtrans', $r);
$page = $gateway['pages'][$old->code];
check('nominal dan alamat kembali benar', $page['transaction_details']['gross_amount'] === 20000 && $page['callbacks']['finish'] === 'http://toko.test/bayar-selesai', $page);
[, $r] = $call('POST', "billing/{$old->id}/pay");
check('halaman yang masih berlaku dipakai lagi', count($gateway['pages']) === 1 && $r['payment_url'] !== null);
[$s, $r] = $call('POST', 'billing', ['months' => 1]);
check('tagihan yang sama tidak ditumpuk', $s === 201 && $r['id'] === $old->id && count($gateway['pages']) === 1, $r);

$gateway['status'][$old->code] = $state($old->code, 'expire');
[, $r] = $call('GET', 'billing');
check('halaman kedaluwarsa: tagihan tetap ada', $r['online_payment'] && $r['invoices'][0]['status'] === 'pending' && $r['invoices'][0]['payment_url'] === null, $r);
[, $r] = $call('POST', "billing/{$old->id}/pay");
check('dibuatkan halaman baru dengan nomor baru', $r['payment_url'] === "https://bayar.test/{$old->code}~2", $r);
$old->refresh()->update(['payment_expires_at' => now()->subMinute()]);
[, $r] = $call('POST', "billing/{$old->id}/pay");
check('lewat waktu: yang lama dimatikan, dibuat ~3', str_ends_with($r['payment_url'], '~3') && $gateway['cancelled'] === [$old->code, $old->code.'~2'], [$r, $gateway['cancelled']]);
check('kabar batal dari percobaan lama diabaikan', $hook($state($old->code.'~2', 'cancel'))[0] === 200 && $old->refresh()->payment_url !== null);

$gateway['down'] = true;
check('Midtrans mati: daftar tagihan tetap terbuka', $call('GET', 'billing')[0] === 200);
$old->update(['payment_url' => null]);
[$s, $r] = $call('POST', "billing/{$old->id}/pay");
check('Midtrans mati: pesan jelas', $s === 502 && str_contains($r['message'], 'Midtrans'), $r);
$gateway['down'] = false;

$until = $tenant->refresh()->active_until;
$gateway['status'][$old->code.'~3'] = $state($old->code.'~3', 'settlement', '1.00');
$call('GET', 'billing');
check('nominal beda tidak melunasi', $old->refresh()->status === 'pending');
$gateway['status'][$old->code.'~3'] = $state($old->code.'~3', 'settlement');
[, $r] = $call('GET', 'billing');
check('lunas terdeteksi saat halaman tagihan dibuka', $r['invoices'][0]['status'] === 'paid' && $tenant->refresh()->active_until->eq($until->copy()->addMonthNoOverflow()), $r);
check('kabar otomatis menyusul tidak memperpanjang lagi', $hook($state($old->code.'~3', 'settlement'))[0] === 200 && $tenant->refresh()->active_until->eq($until->copy()->addMonthNoOverflow()));

[, $a] = $call('POST', 'billing', ['months' => 1]);
[, $b] = $call('POST', 'billing', ['months' => 3]);
check('ganti pilihan mematikan cara bayar yang lama', in_array($a['code'], $gateway['cancelled'], true) && $b['payment_url'] && $b['amount'] === 57000 && end($gateway['pages'])['transaction_details']['gross_amount'] === 57000, $b);
check('tagihan yang diganti ditolak', $call('POST', "billing/{$a['id']}/pay")[0] === 409);
$gateway['status'][$a['code']] = $state($a['code'], 'settlement');
[, $r] = $call('GET', 'billing');
check('tagihan yang diganti tetapi terbayar tetap diterima', Invoice::withoutGlobalScopes()->find($a['id'])->status === 'paid', $r);
// Midtrans dimatikan: tagihan yang sama kembali ke transfer manual dengan konfirmasi WhatsApp.
config(['pos.midtrans.enabled' => false, 'pos.whatsapp' => '62800', 'pos.brand' => 'Kasir & Co']);
$pages = count($gateway['pages']);
[$s, $r] = $call('POST', "billing/{$b['id']}/pay");
parse_str(parse_url($r['confirm_url'], PHP_URL_QUERY), $query);
check('mode manual: tanpa halaman Midtrans', $s === 200 && $r['payment_url'] === null && $r['method'] === 'manual' && count($gateway['pages']) === $pages, $r);
check('format WhatsApp terisi', str_starts_with($r['confirm_url'], 'https://wa.me/62800?') && str_starts_with($query['text'], 'KONFIRMASI PEMBAYARAN KASIR & CO') && str_contains($query['text'], $b['code']) && str_contains($query['text'], "Nama Toko: uji\nEmail: {$user->email}\nPaket: 3 bulan\nJumlah: Rp57.000\n"), $query);
[, $r] = $call('GET', 'billing');
check('daftar tagihan memuat tautan konfirmasi', ! $r['online_payment'] && collect($r['invoices'])->firstWhere('status', 'pending')['confirm_url'] !== null, $r);
$user->is_platform_admin = true;
$user->save();
[, $r] = $call('GET', 'admin/invoices?q='.$b['code']);
check('admin mencari nomor invoice', count($r['data']) === 1 && $r['data'][0]['tenant']['name'] === 'uji', $r);
$before = $tenant->refresh()->active_until;
check('konfirmasi admin mengaktifkan', $call('POST', "admin/invoices/{$b['id']}/confirm")[0] === 204 && $tenant->refresh()->active_until->eq($before->copy()->addMonthsNoOverflow(3)));
$old = Invoice::withoutGlobalScopes()->create(['tenant_id' => $tenant->id, 'code' => 'INV-DIGANTI', 'months' => 1, 'amount' => 20000, 'status' => 'cancelled', 'method' => 'manual']);
$codes = fn (string $q) => array_column($call('GET', "admin/invoices$q")[1]['data'], 'code');
check('tagihan diganti tersembunyi kecuali dicari', ! in_array('INV-DIGANTI', $codes('')) && in_array('INV-DIGANTI', $codes('?q=INV-DIGANTI')));
$before = $tenant->refresh()->active_until;
check('tagihan diganti tidak terkonfirmasi tanpa sengaja', $call('POST', "admin/invoices/{$old->id}/confirm")[0] === 409 && $tenant->refresh()->active_until->eq($before));
check('tagihan diganti bisa dikonfirmasi dengan sengaja', $call('POST', "admin/invoices/{$old->id}/confirm", ['replaced' => true])[0] === 204 && $tenant->refresh()->active_until->eq($before->copy()->addMonthsNoOverflow(1)));
$user->is_platform_admin = false;
$user->save();
$user->update(['role' => 'cashier']);
check('kasir ditolak', $call('POST', "billing/{$b['id']}/pay")[0] === 403);
$user->update(['role' => 'owner']);
$user->tenant_id = Tenant::create(['name' => 'lain', 'active_until' => now()])->id;
$user->save();
check('toko lain ditolak', $call('POST', "billing/{$b['id']}/pay")[0] === 404);
echo "\nSEMUA LULUS\n";
