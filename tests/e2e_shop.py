#!/usr/bin/env python3
"""Uji Ubah Toko terhadap server yang sedang jalan (database uji, bukan produksi). Butuh internet untuk data wilayah.
Server dijalankan dengan POS_BASE_USERS=5 supaya bisa menambah kasir tanpa membeli kuota.
Pakai: DB_DATABASE=<database uji> python3 tests/e2e_shop.py http://127.0.0.1:8000"""
import base64, json, subprocess, sys, uuid, urllib.request, urllib.error

BASE = sys.argv[1].rstrip('/') + '/api/'
run = uuid.uuid4().hex[:8]
PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='


def call(method, path, body=None, token=None):
    head = {'Accept': 'application/json', 'Content-Type': 'application/json'} | ({'Authorization': 'Bearer ' + token} if token else {})
    req = urllib.request.Request(BASE + path, method=method, data=json.dumps(body).encode() if body is not None else None, headers=head)
    try:
        with urllib.request.urlopen(req) as r:
            raw = r.read()
            return r.status, json.loads(raw) if 'json' in r.headers.get('Content-Type', '') else raw
    except urllib.error.HTTPError as e:
        return e.code, json.loads(e.read())


def check(label, cond, extra=''):
    if not cond:
        sys.exit(f'GAGAL: {label} {extra}')
    print('ok  ', label)


def owner(n):
    d = call('POST', 'register', {'business_name': 'Toko ' + n, 'name': n, 'email': f'{n}-{run}@x.test', 'password': 'rahasia123', 'promo_code': 'GRATIS3HARI'})[1]
    subprocess.run(['php', 'artisan', 'pos:verify-email', d['user']['email']], check=True, stdout=subprocess.DEVNULL)
    return d


a, b = owner('a'), owner('b')
A, B = a['token'], b['token']
form = {'name': 'Dee Stone', 'business_type': 'restaurant', 'phone': '081233457482', 'email': 'toko@x.test', 'address': 'Dusun Centong',
        'village_code': '35.04.16.2001', 'tax_percent': 11, 'receipt_footer': 'Terima kasih', 'receipt_width': 80, 'allow_negative_stock': True}
s, d = call('PUT', 'settings', {**form, 'logo_image': PNG}, A)
check('simpan semua', s == 200 and all(d[k] == v for k, v in form.items() if k != 'village_code'), d)
check('wilayah tersimpan', d['region_code'] == '35.04.16.2001' and d['region'].startswith('Kel ') and d['region'].endswith('Prov Jawa Timur'), d)
check('profil memuat perubahan', call('GET', 'me', token=A)[1]['tenant']['logo'] == d['logo'])
check('logo bisa diunduh', call('GET', 'settings/logo', token=A) == (200, base64.b64decode(PNG)))
check('toko lain tak melihat logo', call('GET', 'settings/logo', token=B)[0] == 404)
check('logo tanpa masuk ditolak', call('GET', 'settings/logo')[0] == 401)
for bad in ('bukan base64!', base64.b64encode(b'<svg onload=alert(1)>').decode()):
    check('logo bukan gambar ditolak', call('PUT', 'settings', {**form, 'logo_image': bad}, A)[0] == 422)
for k, v in (('business_type', 'x'), ('email', 'salah'), ('name', ''), ('village_code', '99.99.99.9999')):
    s, e = call('PUT', 'settings', {**form, k: v}, A)
    check(f'{k} salah ditolak', s == 422 and list(e['errors']) == [k], e)
# Formulir web mengirim balik seluruh data toko, termasuk nama berkas logo.
s, w = call('PUT', 'settings', {**d, 'name': 'Dari web', 'logo': 'palsu.png'}, A)
check('simpan dari web menjaga logo & wilayah', s == 200 and w['name'] == 'Dari web' and w['logo'] == d['logo'] and w['region_code'] == d['region_code'], w)
call('POST', 'users', {'name': 'k', 'email': f'k-{run}@x.test', 'password': 'rahasia123', 'role': 'cashier'}, A)
K = call('POST', 'login', {'email': f'k-{run}@x.test', 'password': 'rahasia123'})[1]['token']
check('kasir tak bisa ubah toko', call('PUT', 'settings', form, K)[0] == 403)
check('kasir bisa mengambil logo', call('GET', 'settings/logo', token=K)[0] == 200)
s, d = call('PUT', 'settings', {**form, 'logo_image': None}, A)
check('hapus logo', s == 200 and d['logo'] is None and call('GET', 'settings/logo', token=A)[0] == 404)
print('\nSEMUA LULUS')
