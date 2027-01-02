<script setup>
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { api, run, rp, session } from '../../lib';
import Icon from '../Icon.vue';

const router = useRouter();
const back = () => (history.state?.back ? router.back() : router.push('/app'));
const roles = { owner: 'Pemilik', admin: 'Admin', cashier: 'Kasir' };
const badges = { owner: 'bg-indigo-600', admin: 'bg-brand', cashier: 'bg-stone-600' };

const users = ref([]);
const quota = ref(null);
const renew = ref(0);
const busy = ref(false);
const form = ref(null); // pengguna yang sedang ditambah atau diubah
const buying = ref(null); // jumlah kuota yang akan dibeli
const problem = ref(''); // galat di dalam jendela, sebab banner halaman tertutup

async function fetchAll() {
    [users.value, quota.value] = await Promise.all([api('users'), api('billing/quota')]);
    renew.value = quota.value.renew;
}
const load = () => run(fetchAll);
onMounted(load);

// Pemilik dulu, lalu sesuai urutan ditambahkan: urutan yang sama dipakai server untuk membagi kuota.
const sorted = computed(() => [...users.value].sort((a, b) => (b.role === 'owner') - (a.role === 'owner') || a.id - b.id));
const active = computed(() => sorted.value.filter((u) => u.is_active));
const full = computed(() => quota.value?.left === 0);
const over = (u) => quota.value?.is_active && active.value.indexOf(u) >= quota.value.max;
const slots = computed(() => Array.from({ length: quota.value.max }, (_, i) => active.value[i] ?? null));
const due = computed(() => {
    const d = new Date(quota.value.active_until);
    return quota.value.is_active ? `Jatuh tempo tanggal ${d.toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' })}` : 'Langganan tidak aktif';
});
const choices = computed(() => Array.from({ length: Math.max(quota.value.extra, quota.value.renew) + 1 }, (_, i) => i));

/** Jalankan aksi dari dalam jendela; jendela ditutup hanya bila berhasil. */
async function act(fn, success) {
    busy.value = true;
    problem.value = '';
    const ok = await run(fn, success);
    if (!ok && (form.value || buying.value)) [problem.value, session.error] = [session.error, ''];
    busy.value = false;
    return ok;
}

function open(u) {
    if (u?.role === 'owner') return router.push('/app/profil');
    problem.value = '';
    form.value = u ? { ...u, phone: u.phone ?? '', password: '' } : { name: '', phone: '', email: '', password: '', role: 'cashier', is_active: true };
}

async function save() {
    const { id, name, phone, email, password, role, is_active } = form.value;
    const body = { name, phone: phone || null, password: password || null, role };
    await act(async () => {
        await (id ? api('users/' + id, { method: 'PUT', body: { ...body, is_active } }) : api('users', { method: 'POST', body: { ...body, email } }));
        form.value = null;
        await fetchAll();
    }, id ? 'Pengguna disimpan.' : 'Pengguna ditambahkan.');
}

function addQuota() {
    // Tanpa masa aktif, kuota dibeli bersama paket langganan.
    problem.value = '';
    buying.value = 1;
}
async function buy() {
    const n = Number(buying.value);
    await act(async () => {
        if (!quota.value.is_active) {
            await api('billing/quota', { method: 'PUT', body: { renew_users: quota.value.renew + n } });
            return router.push('/app/langganan');
        }
        const invoice = await api('billing/quota', { method: 'POST', body: { users: n } });
        return invoice.payment_url ? location.assign(invoice.payment_url) : router.push('/app/langganan');
    });
}

async function adjust() {
    let result;
    const ok = await act(async () => {
        result = await api('billing/quota', { method: 'PUT', body: { renew_users: renew.value } });
        await fetchAll();
    });
    if (ok) session.notice = result.invoice_updated ? 'Tagihan langganan sudah disesuaikan.' : 'Tersimpan. Berlaku untuk tagihan langganan berikutnya.';
}
</script>

<template>
    <Teleport defer to="#page-header">
        <header class="flex items-center gap-2.5 border-b border-line bg-white px-4 py-3 md:px-7">
            <button class="icon-btn text-brand!" aria-label="Kembali" title="Kembali" @click="back"><Icon name="left" /></button>
            <h1 class="text-xl leading-tight font-bold">Pengguna</h1>
        </header>
    </Teleport>

    <template v-if="quota">
        <template v-if="full">
            <p class="mb-3 text-sm text-rose-800">Pengguna mencapai batas maksimum, beli untuk tambahan kuota pengguna untuk karyawan baru.</p>
            <button class="mb-4 flex w-full cursor-pointer items-center justify-center gap-2 rounded-lg bg-rose-600 px-4 py-4 text-sm font-bold text-white hover:bg-rose-700" @click="addQuota"><Icon name="users" />Tambah Kuota Pengguna</button>
        </template>
        <div v-else class="mb-4 flex flex-wrap gap-2">
            <button class="btn flex-1 py-4!" @click="open(null)"><Icon name="user" />Tambah Pengguna</button>
            <button class="btn-alt" @click="addQuota">Tambah Kuota</button>
        </div>

        <div class="grid items-start gap-4 rounded-2xl bg-white p-3 md:p-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)] lg:gap-6">
            <div class="space-y-3">
                <RouterLink to="/app/langganan" class="flex items-center justify-between gap-3 rounded-lg border border-line p-3 hover:bg-canvas">
                    <span><span class="block text-sm font-bold">Lihat tagihan langganan</span><span class="text-xs text-sub">Tagihan dari penambahan kuota muncul di sini</span></span>
                    <Icon name="right" :size="16" class="text-brand" />
                </RouterLink>
                <h2 class="text-sm font-semibold">Daftar Pengguna ({{ users.length }})</h2>
                <div class="grid grid-cols-2 gap-2">
                    <div class="rounded-lg border border-line p-3"><p class="text-xs text-sub">Kuota maksimum</p><p class="text-lg font-bold">{{ quota.max }}</p></div>
                    <div class="rounded-lg border p-3" :class="full ? 'border-rose-700' : 'border-line'"><p class="text-xs text-sub">Sisa kuota</p><p class="text-lg font-bold" :class="full ? 'text-rose-700' : ''">{{ quota.left }}</p></div>
                </div>
                <section class="divide-y divide-line rounded-lg border border-line">
                    <h2 class="px-4 py-3 text-sm font-bold">Slot langganan ({{ quota.max }})</h2>
                    <div v-for="(u, i) in slots" :key="i" class="flex items-start justify-between gap-3 px-4 py-3">
                        <div class="min-w-0"><p class="text-sm font-semibold break-words">{{ u?.name ?? 'Slot kosong' }}</p><p class="text-xs text-sub">{{ due }}</p></div>
                        <span class="shrink-0 rounded bg-canvas px-3 py-1.5 text-xs font-semibold text-sub">{{ u?.role === 'owner' ? 'Akun pemilik' : 'Tambahan' }}</span>
                    </div>
                    <div class="space-y-3 px-4 py-3">
                        <p class="text-xs text-sub">Menghentikan slot tidak mematikannya seketika. Slot tetap bisa dipakai sampai periode yang sudah dibayar habis, jadi tidak ada uang yang hangus.</p>
                        <label v-if="choices.length > 1" class="block text-xs font-semibold">Slot tambahan yang dilanjutkan pada perpanjangan berikutnya
                            <select v-model.number="renew" class="input mt-1 font-normal"><option v-for="n in choices" :key="n" :value="n">{{ n }} slot — {{ rp(n * quota.price_user) }} per bulan</option></select>
                            <span v-if="renew < quota.extra" class="mt-1 block font-normal text-sub">Setelah periode ini habis, pengguna yang paling akhir ditambahkan tidak bisa masuk. Nonaktifkan pengguna yang tidak dipakai agar Anda yang memilih.</span>
                        </label>
                        <button class="btn-alt w-full" :disabled="busy" @click="adjust">Sesuaikan tagihan sekarang</button>
                    </div>
                </section>
            </div>

            <div class="overflow-hidden rounded-lg border border-line">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-50 text-sub"><tr><th class="w-16 px-4 py-2.5 font-medium">No</th><th class="px-2 py-2.5 font-medium">Nama</th><th class="w-12"><span class="sr-only">Buka</span></th></tr></thead>
                    <tbody>
                        <tr v-for="(u, i) in sorted" :key="u.id" class="border-t border-line align-top">
                            <td class="px-4 py-3">{{ i + 1 }}</td>
                            <td class="min-w-0 px-2 py-3">
                                <button class="cursor-pointer text-left font-semibold break-words text-indigo-700 underline underline-offset-2" @click="open(u)">{{ u.name }}</button>
                                <p v-if="u.phone" class="mt-1 text-xs text-sub">{{ u.phone }}</p>
                                <p class="text-xs break-all text-sub">{{ u.email }}</p>
                                <p class="mt-1.5 flex flex-wrap gap-1 text-[11px] font-semibold">
                                    <span class="rounded-full px-2 py-1 text-white" :class="badges[u.role]">{{ roles[u.role] }}</span>
                                    <span v-if="!u.is_active" class="rounded-full bg-stone-200 px-2 py-1 text-stone-700">Nonaktif</span>
                                    <span v-else-if="over(u)" class="rounded-full bg-rose-100 px-2 py-1 text-rose-800">Tidak dapat kuota</span>
                                </p>
                            </td>
                            <td class="py-3 pr-3 text-right"><button class="cursor-pointer p-1 text-lg leading-none text-sub" :aria-label="`Buka ${u.name}`" @click="open(u)">↗</button></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </template>

    <div v-if="form || buying !== null" class="fixed inset-0 z-50 overflow-auto bg-black/50 p-4" @click.self="form = buying = null" @keydown.esc="form = buying = null">
        <form v-if="form" class="mx-auto mt-10 max-w-md space-y-3 rounded-2xl bg-white p-5" role="dialog" aria-modal="true" aria-labelledby="dialog-title" @submit.prevent="save">
            <h2 id="dialog-title" class="text-lg font-bold">{{ form.id ? 'Ubah Pengguna' : 'Tambah Pengguna' }}</h2>
            <p v-if="problem" class="rounded-lg bg-red-50 p-2 text-sm text-red-700" role="alert">{{ problem }}</p>
            <label class="block text-sm font-semibold">Nama<input v-model.trim="form.name" class="input mt-1 font-normal" maxlength="150" required></label>
            <label class="block text-sm font-semibold">No. Telepon <span class="font-normal text-sub">(opsional)</span><input v-model.trim="form.phone" type="tel" inputmode="numeric" class="input mt-1 font-normal" placeholder="08xxxxxxxxxx" pattern="08[0-9]{8,11}" title="Diawali 08, 10 sampai 13 angka"></label>
            <label class="block text-sm font-semibold">Email<input v-model.trim="form.email" type="email" class="input mt-1 font-normal disabled:bg-stone-100" :disabled="!!form.id" autocomplete="off" required></label>
            <label class="block text-sm font-semibold">{{ form.id ? 'Kata sandi baru' : 'Kata sandi' }} <span v-if="form.id" class="font-normal text-sub">(kosongkan jika tidak diganti)</span><input v-model="form.password" type="password" class="input mt-1 font-normal" minlength="8" placeholder="Minimal 8 karakter" autocomplete="new-password" :required="!form.id"></label>
            <label class="block text-sm font-semibold">Peran<select v-model="form.role" class="input mt-1 font-normal"><option value="cashier">Kasir</option><option value="admin">Admin</option></select></label>
            <label v-if="form.id" class="flex items-center gap-2 text-sm font-semibold"><input v-model="form.is_active" type="checkbox" class="size-4">Aktif (memakai 1 kuota)</label>
            <div class="flex gap-2"><button type="button" class="btn-alt flex-1" @click="form = null">Batal</button><button class="btn flex-1" :disabled="busy">Simpan</button></div>
        </form>
        <form v-else class="mx-auto mt-10 max-w-md space-y-3 rounded-2xl bg-white p-5" role="dialog" aria-modal="true" aria-labelledby="dialog-title" @submit.prevent="buy">
            <h2 id="dialog-title" class="text-lg font-bold">Tambah Kuota Pengguna</h2>
            <p v-if="problem" class="rounded-lg bg-red-50 p-2 text-sm text-red-700" role="alert">{{ problem }}</p>
            <label class="block text-sm font-semibold">Jumlah pengguna tambahan<input v-model.number="buying" type="number" min="1" max="50" class="input mt-1 font-normal" required></label>
            <template v-if="quota.is_active">
                <p class="flex justify-between gap-3 font-bold"><span>Dibayar sekarang</span><span>{{ rp(quota.price_now * (buying || 0)) }}</span></p>
                <p class="text-xs text-sub">Untuk sisa masa aktif. {{ due }}. Setelah itu {{ rp(quota.price_user) }} per pengguna per bulan, ikut tagihan langganan.</p>
            </template>
            <p v-else class="text-xs text-sub">Langganan belum aktif, jadi kuota ditagih bersama paket: tambahan {{ rp(quota.price_user * (buying || 0)) }} per bulan. Anda akan diarahkan untuk memilih paket.</p>
            <div class="flex gap-2"><button type="button" class="btn-alt flex-1" @click="buying = null">Batal</button><button class="btn flex-1" :disabled="busy">{{ quota.is_active ? 'Buat tagihan' : 'Lanjut pilih paket' }}</button></div>
        </form>
    </div>
</template>
