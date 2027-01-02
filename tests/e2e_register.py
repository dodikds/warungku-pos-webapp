#!/usr/bin/env python3
"""Uji pendaftaran dari aplikasi terhadap server yang sedang jalan (database uji, bukan produksi). Butuh internet untuk data wilayah.
POS_VERIFY_EMAIL dibiarkan false (bawaan).
Pakai: python3 tests/e2e_register.py http://127.0.0.1:8000"""
import json, sys, uuid, urllib.request, urllib.error

BASE = sys.argv[1].rstrip('/') + '/api/'
run = uuid.uuid4().hex[:8]


def call(method, path, body=None):
    req = urllib.request.Request(BASE + path, method=method, data=json.dumps(body).encode() if body is not None else None,
                                 headers={'Accept': 'application/json', 'Content-Type': 'application/json'})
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


def pick(parent, name):
    s, d = call('GET', 'regions' + (f'?parent={parent}' if parent else ''))
    check(f'wilayah {name}', s == 200 and any(r['name'] == name for r in d['data']), (s, str(d)[:300]))
    return next(r['code'] for r in d['data'] if r['name'] == name)


code = ''
for name in ('Jawa Timur', 'Kabupaten Tulungagung', 'Campurdarat', 'Ngentrong'):
    code = pick(code, name)
check('wilayah: parent aneh ditolak', call('GET', 'regions?parent=../x')[0] == 422)
check('wilayah: parent tak ada = kosong', call('GET', 'regions?parent=99')[1] == {'data': []})

acc = {'email': f'r-{run}@x.test', 'username': f'r_{run}', 'phone': '081234567890', 'password': 'rahasia123'}
check('periksa: data baru boleh', call('POST', 'register/check', acc)[0] == 204)
for field, bad in (('email', 'salah'), ('username', 'ada spasi'), ('phone', '0812-345'), ('phone', '6281234567890'), ('password', 'pendek')):
    s, d = call('POST', 'register/check', {**acc, field: bad})
    check(f'periksa: {field} salah ditolak', s == 422 and list(d['errors']) == [field], d)
s, d = call('POST', 'register', {**acc, 'village_code': '99.99.99.9999'})
check('wilayah palsu ditolak', s == 422 and 'village_code' in d['errors'], d)
s, d = call('POST', 'register', {**acc, 'village_code': code, 'referral_code': 'GRATIS3HARI', 'device_name': 'mobile', 'device_id': f'hp-{run}'})
check('daftar dari aplikasi', s == 201 and d['token'] and d['tenant']['is_active'] and d['user']['role'] == 'owner', d)
check('data tersimpan', d['user']['username'] == acc['username'] and d['user']['phone'] == acc['phone'] and d['tenant']['name'] == 'Toko ' + acc['username']
      and d['tenant']['region'] == 'Kel Ngentrong, Kec Campurdarat, Kabupaten Tulungagung, Prov Jawa Timur', d)
web = lambda n, **x: {'business_name': n, 'name': n, 'email': f'{n}-{run}@x.test', 'password': 'rahasia123', **x}
s, d2 = call('POST', 'register/check', {**web('p'), 'promo_code': 'SALAH'})
check('kode promo salah ditolak', s == 422 and list(d2['errors']) == ['promo_code'], d2)
s, d2 = call('POST', 'register', web('p', promo_code='gratis3hari'))
check('kode promo memberi masa coba', s == 201 and d2['tenant']['is_active'] and d2['tenant']['is_trial'], d2)
s, d2 = call('POST', 'register', web('q'))
check('tanpa kode promo tidak ada masa coba', s == 201 and not d2['tenant']['is_active'] and not d2['tenant']['is_trial'], d2)
req = urllib.request.Request(BASE + 'billing', headers={'Accept': 'application/json', 'Authorization': 'Bearer ' + d2['token']})
check('tanpa kode promo belum ada tagihan', json.loads(urllib.request.urlopen(req).read())['invoices'] == [])
check('langsung aktif tanpa verifikasi email', d['user']['email_verified'] and d['verification_sent'], d)
s, d = call('POST', 'register/check', acc)
check('email & username terpakai ditolak', s == 422 and sorted(d['errors']) == ['email', 'username'], d)
for who in (acc['username'], acc['email']):
    check(f'masuk dengan {who}', call('POST', 'login', {'email': who, 'password': 'rahasia123'})[0] == 200)
check('sandi salah ditolak', call('POST', 'login', {'email': acc['username'], 'password': 'salah'})[0] == 422)
s, d = call('POST', 'register', {'email': f'w-{run}@x.test', 'password': 'rahasia123'})
check('daftar web tetap wajib nama usaha & nama', s == 422 and sorted(d['errors']) == ['business_name', 'name'], d)
print('\nSEMUA LULUS')
