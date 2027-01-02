#!/usr/bin/env python3
"""Uji kuota pengguna terhadap server yang sedang jalan (database uji, bukan produksi). POS_BASE_USERS dan POS_PRICE_USER bawaan.
Pakai: DB_DATABASE=<database uji> python3 tests/e2e_users.py http://127.0.0.1:8000"""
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


def tinker(code):
    boot = 'require "vendor/autoload.php"; $a=require "bootstrap/app.php"; $a->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); '
    subprocess.run(['php', '-r', boot + code], check=True)


def register(n, **extra):
    return call('POST', 'register', {'business_name': n, 'name': n, 'email': f'{n}-{run}@x.test', 'password': 'rahasia123', **extra})[1]


def user(n, token):
    return call('POST', 'users', {'name': n, 'email': f'{n}-{run}@x.test', 'phone': '081234567890', 'password': 'rahasia123', 'role': 'cashier'}, token)


def quota():
    d = call('GET', 'billing/quota', token=A)[1]
    return d['max'], d['used'], d['left'], d['renew']


pend = lambda: [i for i in call('GET', 'billing', token=A)[1]['invoices'] if i['status'] == 'pending']
confirm = lambda i: call('POST', f"admin/invoices/{i['id']}/confirm", {}, B)[0]
a, b = register('a', promo_code='GRATIS3HARI'), register('b')
A, B, T = a['token'], b['token'], a['tenant']['id']
tinker(f'App\\Models\\User::where("email","b-{run}@x.test")->update(["is_platform_admin"=>true]);')
check('kuota awal satu, pemilik saja', quota() == (1, 1, 0, 0), quota())
s, d = user('k1', A)
check('kuota habis: tambah pengguna ditolak', s == 422 and 'batas maksimum' in d['message'], d)
check('tidak bisa menambah perpanjangan tanpa membeli', call('PUT', 'billing/quota', {'renew_users': 1}, A)[0] == 422)
s, q = call('POST', 'billing/quota', {'users': 2}, A)
check('tagihan kuota 3 hari untuk 2 pengguna = 4000', s == 201 and (q['type'], q['amount'], q['extra_users'], q['status']) == ('quota', 4000, 2, 'pending'), q)
check('kuota belum bertambah sebelum lunas', quota() == (1, 1, 0, 0))
plan = call('POST', 'billing', {'months': 1}, A)[1]
check('tagihan paket dan kuota bisa berdampingan', sorted(i['type'] for i in pend()) == ['plan', 'quota'] and plan['amount'] == 20000)
until = call('GET', 'me', token=A)[1]['tenant']['active_until']
check('konfirmasi kuota', confirm(q) == 204 and confirm(q) == 204 and quota() == (3, 1, 2, 2), quota())
me = call('GET', 'me', token=A)[1]['tenant']
check('masa aktif dan masa coba tidak berubah', me['active_until'] == until and me['is_trial'])
check('tagihan paket lama yang hitungannya usang dibatalkan', pend() == [])
k1, k2 = user('k1', A), user('k2', A)
check('dua kasir bisa ditambah, ketiga ditolak', k1[0] == k2[0] == 201 and user('k3', A)[0] == 422 and k1[1]['phone'] == '081234567890', (k1, k2))
K1, K2 = (call('POST', 'login', {'email': f'{n}-{run}@x.test', 'password': 'rahasia123'})[1]['token'] for n in ('k1', 'k2'))
check('kasir bekerja', call('GET', 'products', token=K1)[0] == call('GET', 'products', token=K2)[0] == 200)
check('kasir tidak bisa mengurus kuota', call('GET', 'billing/quota', token=K1)[0] == 403)
check('nonaktif melepas kuota', call('PUT', f"users/{k2[1]['id']}", {'is_active': False}, A)[0] == 200 and quota()[2] == 1)
check('mengaktifkan lagi memakai kuota', call('PUT', f"users/{k2[1]['id']}", {'is_active': True}, A)[0] == 200 and quota()[2] == 0)
K2 = call('POST', 'login', {'email': f'k2-{run}@x.test', 'password': 'rahasia123'})[1]['token']
plan = call('POST', 'billing', {'months': 3}, A)[1]
check('paket 3 bulan + 2 pengguna = 171000', plan['amount'] == 171000 and plan['extra_users'] == 2, plan)
s, d = call('PUT', 'billing/quota', {'renew_users': 1}, A)
check('hentikan satu slot: tagihan disesuaikan, kuota tetap', s == 200 and d['invoice_updated'] and [i['amount'] for i in pend()] == [114000] and quota() == (3, 3, 0, 1), d)
check('perpanjang', confirm(pend()[0]) == 204 and quota() == (3, 3, 0, 1), quota())
# Majukan waktu: masa coba dan kuota lamanya berakhir, periode paket mulai berjalan.
tinker(f'foreach(App\\Models\\Invoice::where("tenant_id",{T})->where("status","paid")->get() as $i) $i->update(["period_start"=>$i->period_start->subDays(4),"period_end"=>$i->period_end->subDays(4)]);')
check('periode baru: kuota turun', quota() == (2, 3, 0, 1), quota())
s, d = call('GET', 'products', token=K2)
check('kasir terakhir tidak dapat tempat, yang lain jalan', s == 403 and 'Kuota' in d['message'] and call('GET', 'products', token=K1)[0] == 200 and call('GET', 'products', token=A)[0] == 200, d)
check('transaksi yang sudah terjadi tetap bisa dikirim', call('POST', 'sync/sales', {'sales': [{}]}, K2)[0] == 200)
# Langganan habis
tinker(f'App\\Models\\Tenant::whereKey({T})->update(["active_until"=>now()->subDay()]); App\\Models\\Invoice::where("tenant_id",{T})->update(["period_end"=>now()->subDay()]);')
check('habis: kuota tidak bisa dibeli terpisah', call('POST', 'billing/quota', {'users': 1}, A)[0] == 422)
check('habis: kasir masih bisa baca', call('GET', 'products', token=K1)[0] == 200)
check('habis: kuota perpanjangan bebas diatur', call('PUT', 'billing/quota', {'renew_users': 2}, A)[0] == 200)
plan = call('POST', 'billing', {'months': 1}, A)[1]
check('aktif lagi beserta kuotanya', plan['amount'] == 60000 and confirm(plan) == 204 and quota() == (3, 3, 0, 2), (plan, quota()))
s, q = call('POST', 'billing/quota', {'users': 1}, A)
check('satu bulan penuh = 20000', q['amount'] == 20000, q)
print('\nSEMUA LULUS')
