#!/usr/bin/env python3
"""Uji lupa kata sandi terhadap server yang sedang jalan (database uji, bukan produksi).
Skrip ini menjadi server SMTP tiruan di port 2526. Jalankan server aplikasi dengan:
APP_URL=http://127.0.0.1:8000 MAIL_MAILER=smtp MAIL_HOST=127.0.0.1 MAIL_PORT=2526 php artisan serve --no-reload --port=8000
Pakai: DB_DATABASE=<database uji> python3 tests/e2e_password.py http://127.0.0.1:8000 (PHP= untuk perintah php lain)
Batas permintaan dihitung per menit, jadi beri jeda satu menit sebelum mengulang."""
import email, email.policy, json, os, re, shlex, socketserver, subprocess, sys, threading, uuid, urllib.error, urllib.parse, urllib.request

ROOT = sys.argv[1].rstrip('/')
PHP = shlex.split(os.environ.get('PHP', 'php'))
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


def start_smtp():
    socketserver.ThreadingTCPServer.allow_reuse_address = True
    server = socketserver.ThreadingTCPServer(('127.0.0.1', 2526), Smtp)
    server.daemon_threads = True
    threading.Thread(target=server.serve_forever, daemon=True).start()
    return server


def call(path, body=None, token=None, **extra):
    head = {'Accept': 'application/json', 'Content-Type': 'application/json'} | ({'Authorization': 'Bearer ' + token} if token else {}) | extra
    req = urllib.request.Request(ROOT + '/api/' + path, data=json.dumps(body).encode() if body is not None else None, headers=head)
    try:
        with urllib.request.urlopen(req, timeout=30) as r:
            return r.status, json.loads(r.read() or 'null')
    except urllib.error.HTTPError as e:
        return e.code, json.loads(e.read())


def check(label, cond, extra=''):
    if not cond:
        sys.exit(f'GAGAL: {label} {extra}')
    print('ok  ', label)


def tinker(code):
    subprocess.run([*PHP, 'artisan', 'tinker', '--execute', code], check=True)


def link(msg):
    found = {re.search(r'https?://[^\s"<]+', msg.get_body((kind,)).get_content()).group().replace('&amp;', '&') for kind in ('plain', 'html')}
    check('tautan sama di versi teks dan HTML, memakai APP_URL', len(found) == 1 and next(iter(found)).startswith(ROOT + '/sandi-baru?'), found)
    return dict(urllib.parse.parse_qsl(urllib.parse.urlsplit(found.pop()).query))


smtp = start_smtp()
# Tanda + memastikan email di tautan disandikan dengan benar.
a, b = f'a+{run}@x.test', f'b-{run}@x.test'
tokens = {}
for who in (a, b):
    s, d = call('register', {'business_name': 'Uji', 'name': 'Uji', 'email': who, 'password': 'rahasia123'})
    check('daftar', s == 201, (s, d))
    tokens[who] = d['token']
inbox.clear()
login = lambda who, pw: call('login', {'email': who, 'password': pw})[0]
reset = lambda q, pw='sandibaru123', again=None: call('password/reset', {**q, 'password': pw, 'password_confirmation': again or pw})

unknown = call('password/forgot', {'email': f'z-{run}@x.test'})
check('email tak terdaftar tidak dikirimi', unknown[0] == 200 and not inbox, unknown)
known = call('password/forgot', {'email': a}, Host='jahat.test')
check('tautan terkirim ke pemilik akun', len(inbox) == 1 and inbox[0]['To'] == a, inbox)
html = inbox[0].get_body(('html',)).get_content()
cids = {p['Content-ID'].strip('<>') for p in inbox[0].walk() if p.get_content_type() == 'image/png' and p['Content-ID']}
check('logo terlampir dan dipakai di isi email', len(cids) == 1 and f'src="cid:{next(iter(cids))}"' in html, (cids, html[:600]))
check('jawaban sama untuk email terdaftar atau tidak', known == unknown, (known, unknown))
check('permintaan beruntun tidak mengirim ulang', call('password/forgot', {'email': a}) == known and len(inbox) == 1)
q = link(inbox[0])
check('email di tautan utuh', q['email'] == a, q)

check('token salah ditolak', reset({**q, 'token': 'x' * 64})[0] == 422)
check('token tidak berlaku untuk akun lain', reset({**q, 'email': b})[0] == 422)
check('ulangan berbeda ditolak', reset(q, again='lainlain123')[0] == 422)
check('kata sandi pendek ditolak', reset(q, 'pendek')[0] == 422)
check('kata sandi lama masih berlaku', login(a, 'rahasia123') == 200)
s, d = reset(q)
check('kata sandi diganti', s == 200, (s, d))
check('tautan hanya sekali pakai', reset(q, 'sandilain123')[0] == 422)
check('sesi lama berakhir', call('me', token=tokens[a])[0] == 401)
check('sesi akun lain tetap', call('me', token=tokens[b])[0] == 200)
check('kata sandi lama ditolak', login(a, 'rahasia123') == 422)
check('masuk dengan kata sandi baru', login(a, 'sandibaru123') == 200)

smtp.shutdown()
smtp.server_close()
check('gangguan email diberitahukan', call('password/forgot', {'email': b})[0] == 503)
smtp = start_smtp()
check('bisa langsung dicoba lagi', call('password/forgot', {'email': b})[0] == 200 and len(inbox) == 2)
q = link(inbox[1])
age = lambda minutes: tinker(f"DB::table('password_reset_tokens')->where('email', '{b}')->update(['created_at' => now()->subMinutes({minutes})]);")
age(61)
check('tautan kedaluwarsa ditolak', reset(q)[0] == 422)
age(0)
tinker(f"App\\Models\\User::where('email', '{b}')->update(['is_active' => false]);")
check('akun nonaktif ditolak', reset(q)[0] == 422)
check('permintaan dibatasi per menit', call('password/forgot', {'email': b})[0] == 429)
print('\nSEMUA LULUS')
