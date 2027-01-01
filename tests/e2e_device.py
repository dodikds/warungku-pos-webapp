#!/usr/bin/env python3
"""Uji satu akun satu ponsel terhadap server yang sedang jalan (database uji, bukan produksi).
Pakai: python3 tests/e2e_device.py http://127.0.0.1:8000 [server kedua dengan database sama, supaya uji bersamaan tidak antre] (10 masuk/daftar per menit, jadi berjalan sekitar 1 menit)"""
import json, sys, time, uuid, urllib.request, urllib.error
from concurrent.futures import ThreadPoolExecutor

BASE = sys.argv[1].rstrip('/') + '/api/'
run = uuid.uuid4().hex[:8]
PESAN = 'Akun dengan Email ini sudah dipakai di HP lain saat ini, Anda tidak bisa masuk sistem saat ini'


def call(method, path, body=None, token=None, base=BASE):
    head = {'Accept': 'application/json', 'Content-Type': 'application/json'} | ({'Authorization': 'Bearer ' + token} if token else {})
    req = urllib.request.Request(base + path, method=method, data=json.dumps(body).encode() if body is not None else None, headers=head)
    try:
        with urllib.request.urlopen(req) as r:
            raw = r.read()
            return r.status, json.loads(raw) if raw else None
    except urllib.error.HTTPError as e:
        if e.code == 429:
            time.sleep(int(e.headers.get('Retry-After', 60)) + 1)
            return call(method, path, body, token, base)
        return e.code, json.loads(e.read())


def check(label, cond, extra=''):
    if not cond:
        sys.exit(f'GAGAL: {label} {extra}')
    print('ok  ', label)


mail = {n: f'{n}-{run}@x.test' for n in 'ab'}


def login(who, hp, pw='rahasia123', base=BASE):
    return call('POST', 'login', {'email': mail[who], 'password': pw, **({'device_name': 'mobile', 'device_id': f'{hp}-{run}'} if hp else {})}, base=base)


hp1 = call('POST', 'register', {'business_name': 'a', 'name': 'a', 'email': mail['a'], 'password': 'rahasia123', 'device_name': 'mobile', 'device_id': f'hp1-{run}'})[1]['token']
alive = lambda t: call('GET', 'me', token=t)[0] == 200
s, r = login('a', 'hp2')
check('HP 2 ditolak dengan pesan', s == 409 and r['message'] == PESAN and 'token' not in r, r)
check('HP 1 tetap masuk', alive(hp1))
check('sandi salah tidak membocorkan status', login('a', 'hp2', 'salahsalah')[0] == 422)
s, web = login('a', None)
check('website tetap bisa masuk, HP 1 tidak keluar', s == 200 and alive(hp1))
s, r = login('a', 'hp1')
check('HP 1 bisa masuk ulang, sesi lamanya berakhir', s == 200 and not alive(hp1))
hp1 = r['token']
check('keluar dari HP 1', call('POST', 'logout', {}, hp1)[0] == 204)
s, r = login('a', 'hp2')
check('HP 2 bisa masuk setelah HP 1 keluar', s == 200)
check('HP 1 ganti ditolak', login('a', 'hp1')[0] == 409)
s, _ = call('POST', 'login', {'email': mail['a'], 'password': 'rahasia123', 'device_name': 'mobile'})
check('aplikasi versi lama diminta diperbarui', s == 422 and 'Perbarui' in _['message'], _)
check('ganti sandi di website melepas HP 2', call('PUT', 'profile/password', {'current_password': 'rahasia123', 'password': 'barubaru1', 'password_confirmation': 'barubaru1'}, web['token'])[0] == 200 and not alive(r['token']))
with ThreadPoolExecutor(2) as pool:
    got = sorted(x[0] for x in pool.map(lambda h, b: login('a', h, 'barubaru1', b), ['hp1', 'hp2'], [BASE, sys.argv[-1].rstrip('/') + '/api/']))
check('dua HP masuk bersamaan: hanya satu lolos', got == [200, 409], got)
call('POST', 'register', {'business_name': 'b', 'name': 'b', 'email': mail['b'], 'password': 'rahasia123'})
won = 'hp1' if login('a', 'hp1', 'barubaru1')[0] == 200 else 'hp2'
other = {'hp1': 'hp2', 'hp2': 'hp1'}[won]
check('akun lain masuk di HP yang sama melepas akun sebelumnya', login('b', won)[0] == 200 and login('a', other, 'barubaru1')[0] == 200)
print('\nSEMUA LULUS')
