<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import { api, run, session, setSession } from '../../lib';
import Icon from '../Icon.vue';

const router = useRouter();
const roles = { owner: 'Pemilik', admin: 'Admin', cashier: 'Kasir' };
const tabs = [['data', 'Data Diri'], ['password', 'Kata Sandi'], ['logins', 'Riwayat Masuk']];
const tab = ref('data');
const busy = ref(false);
const copied = ref(false);
const logins = ref(null);

const user = computed(() => session.user);
const own = () => ({ name: user.value.name, phone: user.value.phone ?? '', email: user.value.email, username: user.value.username ?? '' });
const form = reactive(own());
const blank = () => ({ current_password: '', password: '', password_confirmation: '' });
const secret = reactive(blank());
const removal = reactive({ current_password: '' });

onMounted(() => run(async () => (logins.value = await api('profile/logins'))));

async function save() {
    busy.value = true;
    const ok = await run(async () => setSession(await api('profile', { method: 'PUT', body: form })), 'Data diri disimpan.');
    if (ok) Object.assign(form, own());
    busy.value = false;
}
async function savePassword() {
    busy.value = true;
    const ok = await run(async () => setSession(await api('profile/password', { method: 'PUT', body: secret })), 'Kata sandi diganti. Perangkat lain harus masuk ulang.');
    if (ok) Object.assign(secret, blank());
    busy.value = false;
}
async function removeAccount() {
    if (!confirm('Hapus akun ini? Akun tidak bisa dipulihkan dan Anda akan keluar dari aplikasi.')) return;
    busy.value = true;
    const ok = await run(() => api('profile', { method: 'DELETE', body: removal }), 'Akun dihapus.');
    busy.value = false;
    if (ok) {
        setSession(null);
        location.assign('/masuk');
    }
}
function show(name) {
    session.error = session.notice = '';
    tab.value = name;
}
async function copy() {
    await run(async () => {
        try { await navigator.clipboard.writeText(user.value.username); } catch { throw new Error('Browser menolak menyalin. Salin username secara manual.'); }
        copied.value = true;
        setTimeout(() => (copied.value = false), 1500);
    });
}
const back = () => (history.state?.back ? router.back() : router.push('/app'));

const midnight = (d) => new Date(d.getFullYear(), d.getMonth(), d.getDate());
const daysAgo = (s) => Math.round((midnight(new Date()) - midnight(new Date(s))) / 86400000);
const near = (s) => ['hari ini', 'kemarin'][daysAgo(s)];
const date = (s, year = true) => new Date(s).toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'short', ...(year ? { year: 'numeric' } : {}) });
const time = (s) => new Date(s).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
function loginTime(s) {
    const n = near(s);
    return n ? `${n[0].toUpperCase()}${n.slice(1)}, ${date(s, false).replace(',', '')}, ${time(s)}` : `${date(s)}, ${time(s)}`;
}
const last = computed(() => logins.value?.[0]);
const wait = computed(() => (logins.value ? 'Belum tercatat' : '…'));
const facts = computed(() => [['No. Telepon', user.value.phone || 'Belum diisi'], ['Toko', session.tenant?.name ?? '-'], ['Email', user.value.email]]);
const safety = computed(() => {
    const changed = user.value.password_changed_at;
    return [
        ['Terakhir masuk', last.value ? loginTime(last.value.created_at) : wait.value],
        ['Perangkat', last.value?.device ?? wait.value],
        ['Sandi diganti', changed ? date(changed) + (near(changed) ? ` · ${near(changed)}` : '') : 'Belum tercatat'],
    ];
});
</script>

<template>
    <Teleport defer to="#page-header">
        <header class="flex items-center gap-2.5 border-b border-line bg-white px-4 py-3 md:px-7">
            <button class="icon-btn text-brand!" aria-label="Kembali" title="Kembali" @click="back"><Icon name="left" /></button>
            <div>
                <h1 class="text-xl leading-tight font-bold">Profil</h1>
                <p class="text-[13px] text-sub">Data diri dan kata sandi akun yang sedang masuk</p>
            </div>
        </header>
    </Teleport>

    <div class="grid overflow-hidden rounded-2xl border border-line bg-white shadow-sm lg:min-h-[530px] lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
        <section class="min-w-0">
            <div class="flex overflow-x-auto border-b border-line px-4 text-sm font-semibold whitespace-nowrap" role="tablist" aria-label="Bagian profil">
                <button
                    v-for="[key, label] in tabs" :id="'tab-' + key" :key="key" role="tab" :aria-selected="tab === key" aria-controls="profile-panel"
                    class="cursor-pointer border-b-2 px-2.5 py-4" :class="tab === key ? 'border-brand text-brand' : 'border-transparent text-sub hover:text-ink'" @click="show(key)"
                >{{ label }}</button>
            </div>

            <div id="profile-panel" class="p-4" role="tabpanel" :aria-labelledby="'tab-' + tab">
                <form v-if="tab === 'data'" class="space-y-4" @submit.prevent="save">
                    <label class="field">Nama<input v-model="form.name" class="input" maxlength="150" autocomplete="name" required></label>
                    <label class="field">No. Telepon<input v-model="form.phone" type="tel" class="input" maxlength="30" autocomplete="tel"></label>
                    <label class="field">Email<input v-model="form.email" type="email" class="input" maxlength="190" autocomplete="email" required></label>
                    <label class="field">Username<input v-model="form.username" class="input" minlength="3" maxlength="50" autocomplete="off" autocapitalize="none" spellcheck="false"></label>
                    <button class="save" :disabled="busy">Simpan Perubahan</button>
                </form>

                <form v-else-if="tab === 'password'" class="space-y-4" @submit.prevent="savePassword">
                    <input type="text" :value="user.email" autocomplete="username" class="hidden" tabindex="-1" aria-hidden="true" readonly>
                    <label class="field">Kata sandi sekarang<input v-model="secret.current_password" type="password" class="input" autocomplete="current-password" required></label>
                    <label class="field">Kata sandi baru<input v-model="secret.password" type="password" class="input" minlength="8" autocomplete="new-password" required></label>
                    <label class="field">Ulangi kata sandi baru<input v-model="secret.password_confirmation" type="password" class="input" minlength="8" autocomplete="new-password" required></label>
                    <p class="text-[13px] text-sub">Minimal 8 karakter. Setelah diganti, perangkat lain keluar otomatis.</p>
                    <button class="save" :disabled="busy">Ganti Kata Sandi</button>
                </form>

                <form v-else-if="tab === 'delete'" class="space-y-4" @submit.prevent="removeAccount">
                    <p class="text-sm text-sub">Akun <strong class="text-ink">{{ user.email }}</strong> akan dinonaktifkan dan tidak bisa masuk lagi. Data diri akun ini dihapus, sedangkan riwayat penjualan toko tetap tersimpan. Tindakan ini tidak bisa dibatalkan.</p>
                    <label class="field">Kata sandi sekarang<input v-model="removal.current_password" type="password" class="input" autocomplete="current-password" required></label>
                    <button class="w-full cursor-pointer rounded-lg bg-rose-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-rose-700 disabled:opacity-50" :disabled="busy">Hapus Akun Saya</button>
                </form>

                <template v-else>
                    <ul class="divide-y divide-line">
                        <li v-for="l in logins ?? []" :key="l.id" class="flex flex-wrap items-baseline justify-between gap-x-4 py-2.5 text-sm">
                            <span class="font-semibold">{{ l.device }}</span><span>{{ loginTime(l.created_at) }}</span>
                            <span v-if="l.ip_address" class="w-full text-xs text-sub">IP {{ l.ip_address }}</span>
                        </li>
                    </ul>
                    <p v-if="!logins" class="py-2 text-sm text-sub">Memuat…</p>
                    <p v-else-if="!logins.length" class="py-2 text-sm text-sub">Belum ada riwayat masuk.</p>
                    <p v-else class="mt-2 text-xs text-sub">Menampilkan paling banyak 50 kali masuk terakhir.</p>
                </template>
            </div>
        </section>

        <aside class="flex min-w-0 flex-col border-line bg-canvas/20 max-lg:border-t lg:border-l" aria-label="Ringkasan akun">
            <div class="border-b border-line p-6">
                <div class="flex min-h-8 items-center justify-between gap-3">
                    <span class="rounded-full bg-emerald-100 px-3 py-1 text-[13px] font-semibold text-emerald-900">{{ roles[user.role] }}</span>
                    <button v-if="user.username" class="flex min-w-0 cursor-pointer items-center gap-2 rounded-lg border border-line bg-white px-2 py-1 text-xs text-sub hover:bg-canvas" :aria-label="'Salin username ' + user.username" title="Salin username" @click="copy">
                        <span class="truncate" aria-live="polite">{{ copied ? 'Tersalin' : user.username }}</span><Icon :name="copied ? 'check' : 'copy'" :size="13" />
                    </button>
                </div>
                <h2 class="mt-4 text-3xl font-bold break-words">{{ user.name }}</h2>
                <p v-if="session.tenant" class="mt-1.5 text-sm text-sub">{{ session.tenant.name }} · outlet utama</p>
            </div>
            <div class="flex-1 p-6">
                <dl class="facts"><div v-for="[k, v] in facts" :key="k"><dt>{{ k }}</dt><dd>{{ v }}</dd></div></dl>
                <h3 class="mt-5 mb-2 text-sm font-bold">Keamanan</h3>
                <dl class="facts"><div v-for="[k, v] in safety" :key="k"><dt>{{ k }}</dt><dd>{{ v }}</dd></div></dl>
            </div>
            <div class="flex flex-wrap gap-2 border-t border-line p-6 pt-4">
                <button class="cursor-pointer rounded-xl border border-brand bg-white px-5 py-3 text-sm font-semibold text-brand hover:bg-tint" @click="show('logins')">Riwayat Masuk</button>
                <button class="flex-1 cursor-pointer rounded-xl border border-rose-300 bg-white px-5 py-3 text-sm font-semibold whitespace-nowrap text-rose-700 hover:bg-rose-50" @click="show('delete')">Hapus Akun</button>
            </div>
        </aside>
    </div>
</template>

<style scoped>
@reference '../../../css/app.css';
.field { @apply block text-sm font-medium; }
.field .input { @apply mt-1.5 font-normal; }
.save { @apply w-full cursor-pointer rounded-lg bg-brand px-4 py-2.5 text-sm font-bold text-white hover:bg-brand-dark disabled:opacity-50; }
.facts { @apply grid gap-x-4 gap-y-3 sm:grid-cols-2; }
.facts dt { @apply text-xs text-sub; }
.facts dd { @apply text-[15px] font-medium break-words; }
</style>
