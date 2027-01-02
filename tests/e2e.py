#!/usr/bin/env python3
"""Uji alur API terhadap server yang sedang jalan (database uji, bukan produksi).
Server dijalankan dengan POS_BASE_USERS=5 supaya bisa menambah kasir tanpa membeli kuota.
Pakai: python3 tests/e2e.py http://127.0.0.1:8000 http://127.0.0.1:8001
Server pertama: MIDTRANS_SERVER_KEY kosong. Server kedua: MIDTRANS_SERVER_KEY=test-server-key (uji webhook).
Kedua server: POS_VERIFY_EMAIL=true dan MAIL_MAILER=log.
Butuh: php artisan di folder saat ini (untuk menjadikan admin & memundurkan masa aktif)."""
import hashlib, json, re, subprocess, sys, time, uuid, urllib.request, urllib.error
from concurrent.futures import ThreadPoolExecutor

BASE = sys.argv[1].rstrip('/') + '/api/'
HOOK = sys.argv[2].rstrip('/') + '/api/'
SERVER_KEY = 'test-server-key'
passed = 0


def call(method, path, body=None, token=None):
    base = HOOK if path.startswith('webhooks/') else BASE
    req = urllib.request.Request(base + path, method=method, data=json.dumps(body).encode() if body is not None else None)
    req.add_header('Accept', 'application/json')
    req.add_header('Content-Type', 'application/json')
    if token:
        req.add_header('Authorization', 'Bearer ' + token)
    try:
        with urllib.request.urlopen(req) as r:
            raw = r.read()
            return r.status, json.loads(raw) if raw else None
    except urllib.error.HTTPError as e:
        raw = e.read()
        try:
            return e.code, json.loads(raw)
        except ValueError:
            return e.code, raw[:300]


def check(label, cond, extra=''):
    global passed
    if not cond:
        print('GAGAL:', label, extra)
        sys.exit(1)
    passed += 1
    print('ok  ', label)


def tinker(code):
    boot = 'require "vendor/autoload.php"; $a=require "bootstrap/app.php"; $a->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); '
    subprocess.run(['php', '-r', boot + code], check=True)


run = uuid.uuid4().hex[:8]


def register(n):
    s, d = call('POST', 'register', {'business_name': 'Toko ' + n, 'name': n, 'email': f'{n}-{run}@x.test', 'password': 'rahasia123', 'promo_code': 'GRATIS3HARI'})
    check(f'daftar {n}', s == 201, (s, d))
    return d


a, b = register('a'), register('b')
A, B = a['token'], b['token']


def link(email):
    log = open('storage/logs/laravel.log', encoding='utf-8', errors='ignore').read()
    part = log[log.rindex('To: ' + email):].replace('=\r\n', '').replace('=\n', '').replace('=3D', '=')
    return re.search(r'https?://[^\s"<>)\]]+/email/verify/[^\s"<>)\]]+', part).group(0).replace('&amp;', '&')


def visit(url):
    path = url[url.index('/email/verify/'):]
    try:
        with urllib.request.urlopen(BASE[:-5] + path) as r:
            return r.status
    except urllib.error.HTTPError as e:
        return e.code


check('belum verifikasi: ditolak', not a['user']['email_verified'] and call('GET', 'products', token=A)[0] == 403)
check('belum verifikasi: sinkron ditolak', call('POST', 'sync/sales', {'sales': []}, A)[0] == 403)
url_a = link(a['user']['email'])
check('tautan palsu ditolak', visit(url_a[:-4] + '0000') == 403 and call('GET', 'products', token=A)[0] == 403)
check('kirim ulang email', call('POST', 'email/resend', {}, A)[0] == 204)
check('tautan sah', visit(url_a) == 200 and visit(link(b['user']['email'])) == 200)
check('sesudah verifikasi bisa masuk', call('GET', 'me', token=A)[1]['user']['email_verified'] and call('GET', 'products', token=A)[0] == 200)
check('masa coba aktif, harga 20000', a['tenant']['is_active'] and a['price_monthly'] == 20000)

_, cat = call('POST', 'categories', {'name': 'Minum'}, A)
s, p = call('POST', 'products', {'name': 'Kopi', 'sku': 'K1', 'category_id': cat['id'], 'buy_price': 5000, 'sell_price': 10000, 'stock': 10, 'min_stock': 2}, A)
check('tambah produk + stok awal', s == 201 and p['stock'] == 10, (s, p))


def stock():
    return next(x for x in call('GET', 'products?per_page=500', token=A)[1]['data'] if x['id'] == p['id'])['stock']


# Isolasi antar toko
check('toko B tak melihat produk A', call('GET', 'products', token=B)[1]['total'] == 0)
check('toko B tak bisa ubah produk A', call('PUT', f"products/{p['id']}", {'name': 'x', 'sell_price': 1}, B)[0] == 404)
check('toko B tak bisa hapus kategori A', call('DELETE', f"categories/{cat['id']}", token=B)[0] == 404)


def sale(qty=1, paid=None, method='cash', **kw):
    return {'client_uuid': str(uuid.uuid4()), 'items': [{'product_id': p['id'], 'qty': qty, 'price': 1}],
            'payments': [{'method': method, 'amount': paid if paid is not None else qty * 10000}], **kw}


def synced(paid):
    row = {**sale(1, paid, 'qris'), 'sold_at': time.strftime('%Y-%m-%dT%H:%M:%SZ', time.gmtime())}
    row['items'][0]['price'] = 10000
    return call('POST', 'sync/sales', {'sales': [row]}, A)[1]['results'][0]


check('toko B tak bisa jual produk A', call('POST', 'sales', sale(), B)[0] == 422)
body = sale(2, 50000)
s, t = call('POST', 'sales', body, A)
check('jual: harga dari server & kembalian', s == 201 and t['total'] == 20000 and t['change'] == 30000, (s, t))
check('harga modal tidak bocor di struk', 'cost' not in t['items'][0])
call('POST', 'sales', body, A)
check('kirim ulang tidak dobel', stock() == 8)
check('bayar kurang ditolak', call('POST', 'sales', sale(1, 500), A)[0] == 422)
r = synced(50000)
check('kembalian non-tunai ditolak', not r['ok'] and 'uang tunai' in r['error'], r)
s, r = call('POST', 'sales', sale(1, method='qris'), A)
check('metode nonaktif ditolak di kasir', s == 422 and 'dinonaktifkan' in r['message'], r)
check('stok kurang ditolak', call('POST', 'sales', sale(99), A)[0] == 422 and stock() == 8)
check('batal transaksi mengembalikan stok', call('POST', f"sales/{t['id']}/void", {}, A)[0] == 200 and stock() == 10)
check('tidak bisa batal dua kali', call('POST', f"sales/{t['id']}/void", {}, A)[0] == 422 and stock() == 10)

s, t = call('POST', 'sales', {**sale(2, 100000), 'discount': 1000}, A)
check('diskon', s == 201 and t['total'] == 19000, t)

# Pembelian & retur
_, sup = call('POST', 'suppliers', {'name': 'PT Sumber'}, A)
s, pur = call('POST', 'purchases', {'supplier_id': sup['id'], 'items': [{'product_id': p['id'], 'qty': 5, 'cost': 6000}]}, A)
check('pembelian menambah stok', s == 201 and stock() == 13, pur)
ret = lambda q: call('POST', f"purchases/{pur['id']}/return", {'items': [{'item_id': pur['items'][0]['id'], 'qty': q}]}, A)[0]
check('retur sebagian', ret(2) == 200 and stock() == 11)
check('retur berlebih ditolak', ret(4) == 422 and stock() == 11)
check('opname', call('POST', 'stock-adjustments', {'mode': 'opname', 'items': [{'product_id': p['id'], 'qty': 20}]}, A)[0] == 204 and stock() == 20)

# Konkurensi: 8 kasir berebut 20 stok, masing-masing beli 3 -> maksimal 6 berhasil
with ThreadPoolExecutor(8) as ex:
    codes = list(ex.map(lambda _: call('POST', 'sales', sale(3), A)[0], range(8)))
check('tidak oversell saat bersamaan', codes.count(201) == 6 and codes.count(422) == 2 and stock() == 2, codes)

s, rep = call('GET', 'reports/summary?from=2000-01-01&to=2100-01-01', token=A)
check('laporan laba', s == 200 and rep['revenue'] == 19000 + 180000 and rep['gross_profit'] == rep['revenue'] - rep['cogs'], (s, rep))
check('dashboard', call('GET', 'dashboard', token=A)[0] == 200)
check('cadangan data', call('GET', 'backup', token=A)[0] == 200)
s, h = call('POST', 'held-sales', {'label': 'Meja 1', 'payload': {'items': []}}, A)
check('tahan transaksi', s == 201 and call('DELETE', f"held-sales/{h['id']}", token=A)[0] == 204, h)

# Peran
s, c = call('POST', 'users', {'name': 'Kasir', 'email': f'k-{run}@x.test', 'password': 'rahasia123', 'role': 'cashier'}, A)
check('buat kasir', s == 201, c)
K = call('POST', 'login', {'email': c['email'], 'password': 'rahasia123'})[1]['token']
check('kasir tak lihat harga modal', 'buy_price' not in call('GET', 'products', token=K)[1]['data'][0])
for m, path in [('GET', 'reports/summary?from=2026-01-01&to=2026-01-02'), ('GET', 'users'), ('GET', 'billing'), ('POST', 'purchases')]:
    check(f'kasir ditolak {m} {path.split("?")[0]}', call(m, path, {} if m == 'POST' else None, K)[0] == 403)
call('PUT', f"users/{c['id']}", {'is_active': False}, A)
check('kasir nonaktif kehilangan akses', call('GET', 'products', token=K)[0] == 401)

# Profil akun sendiri
mail = f'k2-{run}@x.test'
c2 = call('POST', 'users', {'name': 'Kasir2', 'email': mail, 'password': 'rahasia123', 'role': 'cashier'}, A)[1]
login = lambda pw, dev='web': call('POST', 'login', {'email': mail, 'password': pw, 'device_name': dev, 'device_id': f'{dev}-{run}'})
K1, K2 = login('rahasia123')[1]['token'], login('rahasia123', 'mobile')[1]['token']
me = {'name': 'Kasir Dua', 'phone': '0812-3456-789', 'email': mail, 'username': f'kasir.{run}'}
s, r = call('PUT', 'profile', {**me, 'role': 'owner', 'tenant_id': b['tenant']['id'], 'is_platform_admin': True}, K1)
check('profil: data diri tersimpan', s == 200 and all(r['user'][k] == v for k, v in me.items()), r)
check('profil: peran & toko tidak bisa diubah sendiri', r['user']['role'] == 'cashier' and r['tenant']['id'] == a['tenant']['id'] and not r['user']['is_platform_admin'], r)
check('profil: username ganda ditolak', call('PUT', 'profile', {'name': 'b', 'email': b['user']['email'], 'username': me['username'].upper()}, B)[0] == 422)
check('profil: email tidak bisa diubah', call('PUT', 'profile', {**me, 'email': f'baru-{run}@x.test'}, K1)[0] == 422)
check('profil: telepon & username ngawur ditolak', call('PUT', 'profile', {**me, 'phone': 'abc'}, K1)[0] == 422 and call('PUT', 'profile', {**me, 'username': 'a b'}, K1)[0] == 422)
s, r = call('GET', 'profile/logins', token=K1)
check('profil: riwayat hanya milik sendiri', s == 200 and len(r) == 2 and r[0]['device'] == 'Aplikasi ponsel' and 'user_agent' not in r[0], r)
new = lambda old, pw, again: call('PUT', 'profile/password', {'current_password': old, 'password': pw, 'password_confirmation': again}, K1)[0]
check('profil: sandi lama salah / ulangan beda ditolak', new('salahsalah', 'barubaru1', 'barubaru1') == 422 and new('rahasia123', 'barubaru1', 'beda12345') == 422)
check('profil: ganti sandi', new('rahasia123', 'barubaru1', 'barubaru1') == 200)
check('profil: sesi ini tetap, perangkat lain keluar', call('GET', 'me', token=K1)[0] == 200 and call('GET', 'me', token=K2)[0] == 401)
check('profil: sandi lama mati, sandi baru jalan', login('rahasia123')[0] == 422 and login('barubaru1')[0] == 200)
check('profil: tanpa login ditolak', call('GET', 'profile/logins')[0] == 401)

# Langganan habis
tinker(f'App\\Models\\Tenant::whereKey({a["tenant"]["id"]})->update(["active_until"=>now()->subDay()]);')
check('habis: tidak bisa jual', call('POST', 'sales', sale(), A)[0] == 402)
check('habis: masih bisa baca', call('GET', 'products', token=A)[0] == 200)
off = {**sale(1), 'sold_at': time.strftime('%Y-%m-%dT%H:%M:%SZ', time.gmtime(time.time() - 3 * 86400))}
off['items'][0]['price'] = 10000
late = {**sale(1), 'sold_at': time.strftime('%Y-%m-%dT%H:%M:%SZ', time.gmtime())}
s, r = call('POST', 'sync/sales', {'sales': [off, late]}, A)
check('sinkron: transaksi lama diterima, yang baru ditolak', s == 200 and r['results'][0]['ok'] and not r['results'][1]['ok'], r)
call('POST', 'sync/sales', {'sales': [off]}, A)
check('sinkron ulang tidak dobel', stock() == 1)

# Tagihan manual
s, inv = call('POST', 'billing', {'months': 3}, A)
check('tagihan 3 bulan = 57000 (diskon 5%)', s == 201 and inv['amount'] == 57000, inv)
check('pemilik toko tak bisa konfirmasi sendiri', call('POST', f"admin/invoices/{inv['id']}/confirm", {}, A)[0] == 403)
tinker(f'App\\Models\\User::where("email","b-{run}@x.test")->update(["is_platform_admin"=>true]);')
check('admin konfirmasi', call('POST', f"admin/invoices/{inv['id']}/confirm", {}, B)[0] == 204)
until = call('GET', 'me', token=A)[1]['tenant']['active_until']
call('POST', f"admin/invoices/{inv['id']}/confirm", {}, B)
check('konfirmasi ganda tidak memperpanjang lagi', call('GET', 'me', token=A)[1]['tenant']['active_until'] == until)
check('aktif lagi', call('POST', 'sales', sale(), A)[0] == 201)

# Webhook Midtrans (tagihan dibuat langsung, tanpa memanggil Midtrans)
tinker(f'App\\Models\\Invoice::create(["tenant_id"=>{a["tenant"]["id"]},"code"=>"INV-{run}","months"=>1,"amount"=>20000,"method"=>"midtrans"]);')


def hook(amount, key=SERVER_KEY):
    sig = hashlib.sha512(f'INV-{run}200{amount}{key}'.encode()).hexdigest()
    return call('POST', 'webhooks/midtrans', {'order_id': f'INV-{run}', 'status_code': '200', 'gross_amount': amount, 'signature_key': sig, 'transaction_status': 'settlement'})[0]


check('webhook tanda tangan palsu ditolak', hook('20000.00', 'salah') == 403)
check('webhook nominal beda ditolak', hook('1.00') == 422)
check('webhook sah', hook('20000.00') == 200 and call('GET', 'me', token=A)[1]['tenant']['active_until'] > until)

r = synced(10000)
check('metode nonaktif tetap diterima dari sinkron', r['ok'], r)

print(f'\nSEMUA LULUS ({passed} pemeriksaan)')
