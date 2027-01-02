#!/usr/bin/env python3
"""Uji rincian produk terhadap server yang sedang jalan (database uji, bukan produksi).
Server dijalankan dengan POS_BASE_USERS=5 supaya bisa menambah kasir tanpa membeli kuota.
Pakai: DB_DATABASE=<database uji> python3 tests/e2e_product.py http://127.0.0.1:8000"""
import json, subprocess, sys, uuid, urllib.request, urllib.error

BASE = sys.argv[1].rstrip('/') + '/api/'
run = uuid.uuid4().hex[:8]


def call(method, path, body=None, token=None):
    head = {'Accept': 'application/json', 'Content-Type': 'application/json'} | ({'Authorization': 'Bearer ' + token} if token else {})
    req = urllib.request.Request(BASE + path, method=method, data=json.dumps(body).encode() if body is not None else None, headers=head)
    try:
        with urllib.request.urlopen(req) as r:
            raw = r.read()
            return r.status, json.loads(raw) if raw else None
    except urllib.error.HTTPError as e:
        return e.code, json.loads(e.read())


def check(label, cond, extra=''):
    if not cond:
        sys.exit(f'GAGAL: {label} {extra}')
    print('ok  ', label)


def owner(n):
    d = call('POST', 'register', {'business_name': n, 'name': n, 'email': f'{n}-{run}@x.test', 'password': 'rahasia123', 'promo_code': 'GRATIS3HARI'})[1]
    subprocess.run(['php', 'artisan', 'pos:verify-email', d['user']['email']], check=True, stdout=subprocess.DEVNULL)
    return d['token']


A, B = owner('a'), owner('b')
cat = call('POST', 'categories', {'name': 'Kertas'}, A)[1]
p = call('POST', 'products', {'name': 'Kertas origami', 'category_id': cat['id'], 'barcode': '8991216072245', 'buy_price': 2000, 'sell_price': 3000, 'stock': 20}, A)[1]
other = call('POST', 'products', {'name': 'Lain', 'sell_price': 1, 'stock': 5}, A)[1]


def sell(qty):
    return call('POST', 'sales', {'client_uuid': str(uuid.uuid4()), 'items': [{'product_id': p['id'], 'qty': qty, 'price': 3000}], 'payments': [{'method': 'cash', 'amount': qty * 3000}]}, A)[1]


sell(2)
batal = sell(1)
check('batal jual', call('POST', f"sales/{batal['id']}/void", {}, A)[0] == 200)
url = f"products/{p['id']}"
s, d = call('GET', url, token=A)
check('rincian', s == 200 and d['category'] == 'Kertas' and d['buy_price'] == 2000 and d['stock'] == 18, d)
check('terjual 30 hari tanpa yang dibatalkan', d['sold_30_days'] == {'qty': 2, 'total': 6000}, d)
check('tiga perubahan stok terakhir', [(m['type'], m['qty']) for m in d['movements']] == [('void', 1), ('sale', -1), ('sale', -2)], d)
check('tambah stok', call('POST', 'stock-adjustments', {'mode': 'in', 'note': 'kulakan', 'items': [{'product_id': p['id'], 'qty': 10}]}, A)[0] == 204)
s, m = call('GET', f"stock-movements?product_id={p['id']}", token=A)
check('riwayat hanya produk ini', s == 200 and m['total'] == 5 and {x['product_id'] for x in m['data']} == {p['id']}, m)
check('riwayat memuat pencatat, sisa, catatan', (m['data'][0]['user']['name'], m['data'][0]['balance'], m['data'][0]['note']) == ('a', 28, 'kulakan'), m['data'][0])
check('riwayat semua produk tetap ada', call('GET', 'stock-movements', token=A)[1]['total'] == 6)
s, d = call('PUT', url, {'name': 'Origami', 'sell_price': 3500, 'buy_price': 2000}, A)
check('ubah produk tidak mengubah stok', s == 200 and d['name'] == 'Origami' and d['stock'] == 28, d)
check('toko lain ditolak', call('GET', url, token=B)[0] == 404 and call('GET', f"stock-movements?product_id={p['id']}", token=B)[1]['total'] == 0)
call('POST', 'users', {'name': 'k', 'email': f'k-{run}@x.test', 'password': 'rahasia123', 'role': 'cashier'}, A)
K = call('POST', 'login', {'email': f'k-{run}@x.test', 'password': 'rahasia123'})[1]['token']
s, d = call('GET', url, token=K)
check('kasir tidak melihat modal dan mutasi', s == 200 and 'buy_price' not in d and 'movements' not in d, d)
check('kasir tidak bisa menambah stok', call('POST', 'stock-adjustments', {'mode': 'in', 'items': [{'product_id': p['id'], 'qty': 1}]}, K)[0] == 403)
print('\nSEMUA LULUS')
