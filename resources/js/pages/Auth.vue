<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { api, run, rp, session, setSession, config } from '../lib';
import Icon from './Icon.vue';

const props = defineProps({ mode: String });
const router = useRouter();
const route = useRoute();
const form = reactive({ name: '', phone: '', business_name: '', email: '', password: '', promo_code: '', plan_months: null });
// Paket yang ditekan di halaman depan: /daftar?paket=3
form.plan_months = config.plans.find((p) => p.months === Number(route.query.paket))?.months ?? null;
const pickPlan = form.plan_months !== null;
const busy = ref(false);

// Hanya angka, supaya nomor selalu tersimpan dalam satu format: 08xxxxxxxxxx.
function typePhone(e) {
    form.phone = e.target.value = e.target.value.replace(/\D/g, '');
}

// Pendaftaran bertahap seperti di aplikasi: Akun, Wilayah, lalu Konfirmasi Data.
const steps = ['Akun', 'Wilayah', 'Konfirmasi Data'];
const step = ref(1);
// Halaman masuk & daftar memakai komponen yang sama, jadi tahapnya diulang saat berpindah.
watch(() => props.mode, () => { step.value = 1; });

const regions = reactive(['Provinsi', 'Kota / Kabupaten', 'Kecamatan', 'Kelurahan'].map((label) => ({ label, code: '', options: [], loading: false, failed: false })));

async function loadRegion(i) {
    const level = regions[i];
    const parent = i ? regions[i - 1].code : '';
    level.loading = true;
    level.failed = false;
    try {
        const { data } = await api('regions' + (parent ? `?parent=${parent}` : ''));
        // Jawaban untuk pilihan yang sudah diganti diabaikan.
        if (i && regions[i - 1].code !== parent) return;
        level.options = data;
    } catch {
        if (i && regions[i - 1].code !== parent) return;
        level.failed = true;
    }
    level.loading = false;
}

function pickRegion(i) {
    regions.slice(i + 1).forEach((r) => Object.assign(r, { code: '', options: [], loading: false, failed: false }));
    if (i < 3) loadRegion(i + 1);
}

const summary = computed(() => [
    ...(form.plan_months ? [['Paket langganan', `${form.plan_months} bulan`]] : []),
    ['Nama Anda', form.name],
    ['No. Telepon (WhatsApp)', form.phone],
    ['Nama usaha / toko', form.business_name],
    ['Email', form.email],
    // Kode yang salah sudah ditolak server di tahap Akun.
    ...(form.promo_code ? [['Promo Kode', `${form.promo_code} (gratis ${config.trial} hari)`]] : []),
    ...regions.map((r) => [r.label, r.options.find((o) => o.code === r.code)?.name]),
]);

function goTo(n) {
    session.error = '';
    step.value = n;
    window.scrollTo({ top: 0 });
}

async function next() {
    if (props.mode === 'login' || step.value === 3) return submit();
    if (step.value === 2) return goTo(3);
    busy.value = true;
    const { email, phone, password, promo_code } = form;
    const ok = await run(() => api('register/check', { method: 'POST', body: { email, phone, password, promo_code } }));
    busy.value = false;
    if (!ok || props.mode === 'login') return;
    goTo(2);
    if (!regions[0].options.length && !regions[0].loading) loadRegion(0);
}

async function submit() {
    busy.value = true;
    await run(async () => {
        const data = await api(props.mode === 'login' ? 'login' : 'register', { method: 'POST', body: props.mode === 'login' ? form : { ...form, village_code: regions[3].code } });
        setSession(data);
        // Tanpa kode promo belum ada masa aktif, jadi langsung ke pilihan paket.
        await router.push(props.mode === 'register' && !data.tenant?.is_active ? '/app/langganan' : '/app');
        // Setelah pindah halaman, sebab perpindahan menghapus pesan galat.
        if (data.verification_sent === false) session.error = 'Akun sudah dibuat, tetapi email verifikasi gagal dikirim. Tekan "Kirim ulang email".';
    });
    busy.value = false;
}
</script>

<template>
    <main class="mx-auto max-w-sm px-4 py-16">
        <RouterLink to="/" class="logo" :aria-label="`${config.brand}, ke halaman depan`"><Icon name="store" />{{ config.brand }}</RouterLink>
        <h1 class="my-4 text-2xl font-bold">{{ mode === 'login' ? 'Masuk' : 'Daftar Sekarang' }}</h1>
        <ol v-if="mode === 'register'" class="mb-4 flex" aria-label="Tahap pendaftaran">
            <li v-for="(label, i) in steps" :key="label" class="flex-1" :aria-current="step === i + 1 ? 'step' : undefined">
                <button type="button" class="flex w-full flex-col items-center gap-1 border-b-2 pb-2 text-xs font-semibold enabled:cursor-pointer" :class="step === i + 1 ? 'border-brand text-brand' : step > i + 1 ? 'border-brand/40 text-brand' : 'border-line text-sub'" :disabled="busy || step <= i + 1" @click="goTo(i + 1)">
                    <span class="grid size-7 place-items-center rounded-full text-sm font-bold" :class="step >= i + 1 ? 'bg-brand text-white' : 'bg-stone-200 text-sub'"><Icon v-if="step > i + 1" name="check" :size="16" /><template v-else>{{ i + 1 }}</template></span>
                    {{ label }}
                </button>
            </li>
        </ol>
        <form class="card space-y-3" @submit.prevent="next">
            <p v-if="route.query.terverifikasi" class="rounded-lg bg-emerald-50 p-2 text-sm text-emerald-800">Email sudah diverifikasi. Silakan masuk.</p>
            <p v-if="route.query.sandi" class="rounded-lg bg-emerald-50 p-2 text-sm text-emerald-800">Kata sandi berhasil diganti. Silakan masuk.</p>
            <p v-if="session.error" class="rounded-lg bg-red-50 p-2 text-sm text-red-700">{{ session.error }}</p>
            <template v-if="mode === 'register' && step === 1">
                <label v-if="pickPlan" class="block text-sm font-semibold">Paket langganan
                    <select v-model="form.plan_months" class="input mt-1 font-normal"><option v-for="p in config.plans" :key="p.months" :value="p.months">{{ p.months }} bulan — {{ rp(p.price) }}{{ p.discount ? ` (hemat ${p.discount}%)` : '' }}</option></select>
                </label>
                <label class="block text-sm font-semibold">Nama Anda
                    <input v-model.trim="form.name" maxlength="150" class="input mt-1 font-normal" placeholder="Contoh: Budi Santoso" autocomplete="name" required>
                </label>
                <label class="block text-sm font-semibold">No. Telepon (WhatsApp)
                    <input :value="form.phone" type="tel" inputmode="numeric" class="input mt-1 font-normal" placeholder="08xxxxxxxxxx" autocomplete="tel-national" pattern="08[0-9]{8,11}" title="Diawali 08, 10 sampai 13 angka. Contoh: 081234567890" required @input="typePhone">
                </label>
                <label class="block text-sm font-semibold">Nama usaha / toko
                    <input v-model.trim="form.business_name" maxlength="150" class="input mt-1 font-normal" placeholder="Contoh: Warung Berkah" required>
                </label>
            </template>
            <template v-if="mode === 'login' || step === 1">
                <label class="block text-sm font-semibold">Email
                    <input v-model="form.email" type="email" class="input mt-1 font-normal" placeholder="nama@email.com" autocomplete="email" required>
                </label>
                <label class="block text-sm font-semibold">Kata sandi
                    <input v-model="form.password" type="password" class="input mt-1 font-normal" placeholder="Minimal 8 karakter" minlength="8" required>
                </label>
                <p v-if="mode === 'login'" class="text-right text-sm"><RouterLink class="link" to="/lupa-sandi">Lupa kata sandi?</RouterLink></p>
                <label v-if="mode === 'register'" class="block text-sm font-semibold">Promo Kode <span class="font-normal text-stone-600">(opsional)</span>
                    <input :value="form.promo_code" maxlength="50" class="input mt-1 font-normal uppercase placeholder:normal-case" placeholder="Isi jika punya" autocomplete="off" autocapitalize="characters" @input="form.promo_code = $event.target.value.trim().toUpperCase()">
                </label>
            </template>
            <template v-else-if="step === 2">
                <div v-for="(r, i) in regions" :key="r.label">
                    <label class="block text-sm font-semibold">{{ r.label }}
                        <select v-model="r.code" class="input mt-1 font-normal disabled:bg-stone-100 disabled:text-stone-500" :disabled="!r.options.length" required @change="pickRegion(i)">
                            <option value="" disabled>{{ r.loading ? 'Memuat…' : i && !regions[i - 1].code ? `Pilih ${regions[i - 1].label} dulu` : `Pilih ${r.label}` }}</option>
                            <option v-for="o in r.options" :key="o.code" :value="o.code">{{ o.name }}</option>
                        </select>
                    </label>
                    <p v-if="r.failed" class="mt-1 text-sm text-red-700">Data {{ r.label }} belum bisa diambil. <button type="button" class="link" @click="loadRegion(i)">Coba lagi</button></p>
                </div>
            </template>
            <template v-else>
                <p class="text-sm text-stone-600">Periksa kembali data Anda sebelum mendaftar.</p>
                <dl class="divide-y divide-line text-sm">
                    <div v-for="[label, value] in summary" :key="label" class="flex justify-between gap-4 py-2">
                        <dt class="shrink-0 text-sub">{{ label }}</dt>
                        <dd class="min-w-0 text-right font-semibold break-words">{{ value }}</dd>
                    </div>
                </dl>
            </template>
            <div class="flex gap-3">
                <button v-if="mode === 'register' && step > 1" type="button" class="btn-alt flex-1" :disabled="busy" @click="goTo(step - 1)">Kembali</button>
                <!-- Kelurahan kosong berarti pilihan belum lengkap; select yang nonaktif tidak diperiksa peramban. -->
                <button class="btn flex-1" :disabled="busy || (mode === 'register' && step === 2 && !regions[3].code)">{{ mode === 'login' ? 'Masuk' : step === 3 ? 'Daftar' : 'Lanjut' }}</button>
            </div>
        </form>
        <p class="mt-4 text-sm">
            <RouterLink class="link" :to="mode === 'login' ? '/daftar' : '/masuk'">{{ mode === 'login' ? 'Belum punya akun? Daftar' : 'Sudah punya akun? Masuk' }}</RouterLink>
        </p>
    </main>
</template>
