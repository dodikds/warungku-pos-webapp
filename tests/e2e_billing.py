#!/usr/bin/env python3
"""Uji tagihan langganan terhadap server yang sedang jalan (database uji, bukan produksi).
Server dijalankan dengan POS_BASE_USERS=5 supaya bisa menambah kasir tanpa membeli kuota.
Pakai: DB_DATABASE=<database uji> python3 tests/e2e_billing.py http://127.0.0.1:8000"""
import json, subprocess, sys, uuid, urllib.request, urllib.error
from concurrent.futures import ThreadPoolExecutor
from datetime import datetime, timedelta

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


date = lambda s: datetime.fromisoformat(s.replace('Z', '+00:00'))
A, B = owner('a'), owner('b')
s, d = call('GET', 'billing', token=A)
trial = d['invoices'][0]
check('masa coba tercatat Rp0 lunas', s == 200 and len(d['invoices']) == 1 and (trial['amount'], trial['status'], trial['method'], trial['months']) == (0, 'paid', 'trial', 0), d)
end = date(d['tenant']['active_until'])
check('periode masa coba', date(trial['period_end']) == end and timedelta(days=0) < end - date(trial['period_start']) < timedelta(days=30), trial)
call('POST', 'users', {'name': 'kasir', 'email': f'k-{run}@x.test', 'password': 'rahasia123', 'role': 'cashier'}, A)
s, inv = call('POST', 'billing', {'months': 3}, A)
check('tagihan memuat pengguna dan batas bayar', s == 201 and inv['users'] == [{'name': 'a', 'role': 'owner'}, {'name': 'kasir', 'role': 'cashier'}] and date(inv['due_at']) == end, inv)
d = call('GET', 'billing', token=A)[1]
top = d['invoices'][0]
check('perkiraan periode sebelum dibayar', d['active_users'] == 2 and top['id'] == inv['id'] and top['status'] == 'pending' and date(top['period_start']) == end and 88 <= (date(top['period_end']) - end).days <= 92, d)
check('harga paket setelah diskon', [(p['months'], p['discount'], p['normal'], p['price']) for p in d['plans']] == [(1, 0, 20000, 20000), (3, 5, 60000, 57000), (6, 10, 120000, 108000), (12, 15, 240000, 204000)] and inv['amount'] == 57000, d)
check('lama paket lain ditolak', call('POST', 'billing', {'months': 2}, A)[0] == 422)
again = call('POST', 'billing', {'months': 3}, A)[1]
check('tagihan yang sama dipakai lagi', again['id'] == inv['id'], again)
year = call('POST', 'billing', {'months': 12}, A)[1]
pend = lambda: [i['id'] for i in call('GET', 'billing', token=A)[1]['invoices'] if i['status'] != 'paid']
check('pilihan lain menggantikan, tetap satu belum lunas', pend() == [year['id']] != [inv['id']] and year['amount'] == 204000, year)
with ThreadPoolExecutor(4) as pool:
    list(pool.map(lambda m: call('POST', 'billing', {'months': m}, A), [1, 6, 1, 6]))
check('dibuat bersamaan tetap satu', len(pend()) == 1, pend())
subprocess.run(['php', 'artisan', 'pos:make-admin', f'b-{run}@x.test'], check=True, capture_output=True)
check('tagihan yang diganti perlu penegasan', call('POST', f"admin/invoices/{inv['id']}/confirm", {}, B)[0] == 409)
check('tagihan lama yang terlanjur dibayar tetap diterima', call('POST', f"admin/invoices/{inv['id']}/confirm", {'replaced': True}, B)[0] == 204)
d2 = call('GET', 'billing', token=A)[1]
paid = next(i for i in d2['invoices'] if i['id'] == inv['id'])
check('periode tetap setelah lunas', (paid['status'], paid['period_start'], paid['period_end']) == ('paid', top['period_start'], top['period_end']) and d2['tenant']['active_until'] == paid['period_end'] and paid['paid_at'], d2)
check('toko lain tidak melihat', [i['method'] for i in call('GET', 'billing', token=B)[1]['invoices']] == ['trial'])
reg = lambda n, m: call('POST', 'register', {'business_name': n, 'name': n, 'email': f'{n}-{run}@x.test', 'password': 'rahasia123', 'promo_code': 'GRATIS3HARI', 'plan_months': m})
s, c = reg('c', 6)
subprocess.run(['php', 'artisan', 'pos:verify-email', c['user']['email']], check=True, stdout=subprocess.DEVNULL)
check('paket pilihan saat daftar tersimpan, belum ada tagihan', s == 201 and call('GET', 'billing', token=c['token'])[1]['tenant']['plan_months'] == 6 and len(call('GET', 'billing', token=c['token'])[1]['invoices']) == 1, c)
check('paket yang tidak ada ditolak saat daftar', reg('d', 5)[0] == 422)
print('\nSEMUA LULUS')
