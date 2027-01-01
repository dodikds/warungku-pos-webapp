<script setup>
import { reactive, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { api, run, rp, session, setSession, config } from '../lib';
import Icon from './Icon.vue';

const props = defineProps({ mode: String });
const router = useRouter();
const route = useRoute();
const form = reactive({ name: '', phone: '', business_name: '', email: '', password: '', plan_months: null });
// Paket yang ditekan di halaman depan: /daftar?paket=3
form.plan_months = config.plans.find((p) => p.months === Number(route.query.paket))?.months ?? null;
const pickPlan = form.plan_months !== null;
const busy = ref(false);

// Hanya angka, supaya nomor selalu tersimpan dalam satu format: 08xxxxxxxxxx.
function typePhone(e) {
    form.phone = e.target.value = e.target.value.replace(/\D/g, '');
}

async function submit() {
    busy.value = true;
    await run(async () => {
        const data = await api(props.mode === 'login' ? 'login' : 'register', { method: 'POST', body: form });
        setSession(data);
        await router.push('/app');
        // Setelah pindah halaman, sebab perpindahan menghapus pesan galat.
        if (data.verification_sent === false) session.error = 'Akun sudah dibuat, tetapi email verifikasi gagal dikirim. Tekan "Kirim ulang email".';
    });
    busy.value = false;
}
</script>

<template>
    <main class="mx-auto max-w-sm px-4 py-16">
        <RouterLink to="/" class="logo" :aria-label="`${config.brand}, ke halaman depan`"><Icon name="store" />{{ config.brand }}</RouterLink>
        <h1 class="my-4 text-2xl font-bold">{{ mode === 'login' ? 'Masuk' : `Coba gratis ${config.trial} hari` }}</h1>
        <form class="card space-y-3" @submit.prevent="submit">
            <p v-if="route.query.terverifikasi" class="rounded-lg bg-emerald-50 p-2 text-sm text-emerald-800">Email sudah diverifikasi. Silakan masuk.</p>
            <p v-if="session.error" class="rounded-lg bg-red-50 p-2 text-sm text-red-700">{{ session.error }}</p>
            <template v-if="mode === 'register'">
                <label v-if="pickPlan" class="block text-sm font-semibold">Paket setelah masa coba
                    <select v-model="form.plan_months" class="input mt-1 font-normal"><option v-for="p in config.plans" :key="p.months" :value="p.months">{{ p.months }} bulan — {{ rp(p.price) }}{{ p.discount ? ` (hemat ${p.discount}%)` : '' }}</option></select>
                    <span class="mt-1 block font-normal text-stone-600">Gratis {{ config.trial }} hari. Belum perlu membayar sekarang.</span>
                </label>
                <label class="block text-sm font-semibold">Nama Anda
                    <input v-model="form.name" class="input mt-1 font-normal" placeholder="Contoh: Budi Santoso" autocomplete="name" required>
                </label>
                <label class="block text-sm font-semibold">No. Telepon (WhatsApp)
                    <input :value="form.phone" type="tel" inputmode="numeric" class="input mt-1 font-normal" placeholder="08xxxxxxxxxx" autocomplete="tel-national" pattern="08[0-9]{8,11}" title="Diawali 08, 10 sampai 13 angka. Contoh: 081234567890" required @input="typePhone">
                </label>
                <label class="block text-sm font-semibold">Nama usaha / toko
                    <input v-model="form.business_name" class="input mt-1 font-normal" placeholder="Contoh: Warung Berkah" required>
                </label>
            </template>
            <label class="block text-sm font-semibold">Email
                <input v-model="form.email" type="email" class="input mt-1 font-normal" placeholder="nama@email.com" autocomplete="email" required>
            </label>
            <label class="block text-sm font-semibold">Kata sandi
                <input v-model="form.password" type="password" class="input mt-1 font-normal" placeholder="Minimal 8 karakter" minlength="8" required>
            </label>
            <button class="btn w-full" :disabled="busy">{{ mode === 'login' ? 'Masuk' : 'Buat akun' }}</button>
        </form>
        <p class="mt-4 text-sm">
            <RouterLink class="link" :to="mode === 'login' ? '/daftar' : '/masuk'">{{ mode === 'login' ? 'Belum punya akun? Daftar' : 'Sudah punya akun? Masuk' }}</RouterLink>
        </p>
    </main>
</template>
