#!/usr/bin/env python3
"""Uji verifikasi email pendaftaran terhadap server yang sedang jalan (database uji, bukan produksi).
Skrip ini menjadi server SMTP tiruan di port 2526. Jalankan server aplikasi dengan:
APP_URL=http://127.0.0.1:8000 POS_VERIFY_EMAIL=true MAIL_MAILER=smtp MAIL_HOST=127.0.0.1 MAIL_PORT=2526 php artisan serve --no-reload --port=8000
Pakai: python3 tests/e2e_verify.py http://127.0.0.1:8000 (dari folder backend, dengan DB_DATABASE yang sama)"""
import email, email.policy, json, re, socketserver, subprocess, sys, threading, uuid, urllib.request, urllib.error

ROOT = sys.argv[1].rstrip('/')
run = uuid.uuid4().hex[:8]
inbox = []


class Smtp(socketserver.StreamRequestHandler):
    def handle(self):
        say = lambda t: self.wfile.write(t.encode() + b'\r\n')
        say('220 uji')
        while line := self.rfile.readline():
            verb = line[:4].upper()
            if verb == b'DATA':
                say('354 lanjut')
                raw = b''
                while (part := self.rfile.readline()) != b'.\r\n':
                    raw += part[1:] if part.startswith(b'.') else part
                inbox.append(email.message_from_bytes(raw, policy=email.policy.default))
            say('221 selesai' if verb == b'QUIT' else '250 ok')
            if verb == b'QUIT':
                return


def call(path, body=None):
    req = urllib.request.Request(ROOT + path, data=json.dumps(body).encode() if body is not None else None,
                                 headers={'Accept': 'application/json', 'Content-Type': 'application/json'})
    try:
        with urllib.request.urlopen(req) as r:
            code, raw = r.status, r.read().decode()
    except urllib.error.HTTPError as e:
        code, raw = e.code, e.read().decode()
    try:
        return code, json.loads(raw)
    except ValueError:
        return code, raw


def check(label, cond, extra=''):
    if not cond:
        sys.exit(f'GAGAL: {label} {extra}')
    print('ok  ', label)


def links(msg):
    return {re.search(r'https?://[^\s"<]+', msg.get_body((kind,)).get_content()).group().replace('&amp;', '&') for kind in ('plain', 'html')}


socketserver.ThreadingTCPServer.allow_reuse_address = True
smtp = socketserver.ThreadingTCPServer(('127.0.0.1', 2526), Smtp)
smtp.daemon_threads = True
threading.Thread(target=smtp.serve_forever, daemon=True).start()

acc = {'email': f'v-{run}@x.test', 'username': f'v_{run}', 'phone': '081234567890', 'password': 'rahasia123'}
hp = {'device_name': 'mobile', 'device_id': f'hp-{run}'}
login = lambda who=acc['email'], pw='rahasia123', **extra: call('/api/login', {'email': who, 'password': pw, **extra})

s, d = call('/api/register', {**acc, **hp})
check('daftar tidak memberi sesi', s == 201 and d['code'] == 'email_unverified' and 'token' not in d, (s, d))
check('email verifikasi terkirim ke pendaftar', len(inbox) == 1 and inbox[0]['To'] == acc['email'], inbox)
found = links(inbox[0])
url = found.pop()
check('tautan sama di versi teks dan HTML, memakai APP_URL', not found and url.startswith(ROOT + '/verifikasi-email/'), (url, found))
for label, got in (('web', login()), ('aplikasi', login(**hp)), ('username', login(acc['username']))):
    check(f'masuk lewat {label} ditolak dengan peringatan', got[0] == 403 and got[1]['code'] == 'email_unverified' and 'belum diverifikasi' in got[1]['message'] and 'token' not in got[1], got)
check('sandi salah tidak membocorkan status', login(pw='salahsalah')[0] == 422)

s, d = call('/api/register/resend', {'email': acc['email'], 'password': 'salahsalah'})
check('kirim ulang butuh kata sandi', s == 422 and len(inbox) == 1, (s, d))
s, d = call('/api/register/resend', {'email': acc['username'], 'password': 'rahasia123'})
check('kirim ulang', s == 200 and len(inbox) == 2, (s, d))

path = url[len(ROOT):]
other = re.sub(r'email/(\d+)', lambda m: f'email/{int(m[1]) + 1}', path)
for label, bad in (('diubah', path[:-1] + ('0' if path[-1] != '0' else '1')), ('untuk akun lain', other), ('tanpa tanda tangan', path.split('?')[0])):
    s, d = call(bad)
    check(f'tautan {label} ditolak', s == 403 and 'Tautan tidak berlaku' in d, (s, d))
check('akun masih belum aktif', login()[0] == 403)
s, d = call(path)
check('tautan asli mengaktifkan akun', s == 200 and 'Email terverifikasi' in d, (s, d))
check('tautan boleh dibuka dua kali', call(path)[0] == 200)
check('masuk web setelah verifikasi', 'token' in login()[1])
check('masuk aplikasi setelah verifikasi', 'token' in login(**hp)[1])
s, d = call('/api/register/resend', {'email': acc['email'], 'password': 'rahasia123'})
check('akun aktif tidak dikirimi lagi', s == 200 and len(inbox) == 2, (s, d))

# Server email mati: akun tetap dibuat dan bisa diaktifkan admin.
smtp.shutdown()
smtp.server_close()
mail2 = f'w-{run}@x.test'
s, d = call('/api/register', {'business_name': 'w', 'name': 'w', 'email': mail2, 'password': 'rahasia123'})
check('gangguan email tidak membatalkan pendaftaran', s == 201 and 'belum terkirim' in d['message'], (s, d))
check('kirim ulang saat email mati', call('/api/register/resend', {'email': mail2, 'password': 'rahasia123'})[0] == 503)
subprocess.run(['php', 'artisan', 'pos:verify-email', mail2], check=True)
check('masuk setelah diaktifkan admin', 'token' in login(mail2)[1])
print('\nSEMUA LULUS')
