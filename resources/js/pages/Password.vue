<script setup>
import { reactive, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { api, run, session, setSession, config } from '../lib';
import Icon from './Icon.vue';

// 'forgot': minta tautan lewat email. 'reset': dibuka dari tautan itu untuk membuat kata sandi baru.
const props = defineProps({ mode: String });
const route = useRoute();
const router = useRouter();
const form = reactive({ email: String(route.query.email ?? ''), password: '', password_confirmation: '' });
const token = String(route.query.token ?? '');
const busy = ref(false);

async function submit() {
    busy.value = true;
    if (props.mode === 'forgot') {
        let message = '';
        if (await run(async () => { ({ message } = await api('password/forgot', { method: 'POST', body: { email: form.email } })); })) session.notice = message;
    } else {
        await run(async () => {
            await api('password/reset', { method: 'POST', body: { ...form, token } });
            // Sesi lama di peramban ini ikut berakhir di server.
            setSession(null);
            await router.replace('/masuk?sandi=baru');
        });
    }
    busy.value = false;
}
</script>

<template>
    <main class="mx-auto max-w-sm px-4 py-16">
        <RouterLink to="/" class="logo" :aria-label="`${config.brand}, ke halaman depan`"><Icon name="store" />{{ config.brand }}</RouterLink>
        <h1 class="my-4 text-2xl font-bold">{{ mode === 'forgot' ? 'Lupa kata sandi' : 'Buat kata sandi baru' }}</h1>
        <div v-if="mode === 'reset' && (!token || !form.email)" class="card space-y-3">
            <p class="rounded-lg bg-red-50 p-2 text-sm text-red-700">Tautan tidak lengkap. Buka lagi tautan dari email Anda, atau minta tautan baru.</p>
        </div>
        <form v-else class="card space-y-3" @submit.prevent="submit">
            <p v-if="session.error" role="alert" class="rounded-lg bg-red-50 p-2 text-sm text-red-700">{{ session.error }}</p>
            <p v-if="session.notice" role="status" class="rounded-lg bg-emerald-50 p-2 text-sm text-emerald-800">{{ session.notice }} Periksa juga folder spam.</p>
            <template v-if="mode === 'forgot'">
                <p class="text-sm text-stone-600">Masukkan email yang terdaftar. Kami akan mengirim tautan untuk membuat kata sandi baru.</p>
                <label class="block text-sm font-semibold">Email
                    <input v-model.trim="form.email" type="email" maxlength="190" class="input mt-1 font-normal" placeholder="nama@email.com" autocomplete="email" required>
                </label>
            </template>
            <template v-else>
                <p class="text-sm text-stone-600">Untuk akun <strong class="break-words">{{ form.email }}</strong></p>
                <label class="block text-sm font-semibold">Kata sandi baru
                    <input v-model="form.password" type="password" class="input mt-1 font-normal" placeholder="Minimal 8 karakter" minlength="8" autocomplete="new-password" required>
                </label>
                <label class="block text-sm font-semibold">Ulangi kata sandi baru
                    <input v-model="form.password_confirmation" type="password" class="input mt-1 font-normal" minlength="8" autocomplete="new-password" required>
                </label>
            </template>
            <button class="btn w-full" :disabled="busy">{{ busy ? 'Memproses…' : mode === 'forgot' ? 'Kirim tautan' : 'Simpan kata sandi' }}</button>
        </form>
        <p class="mt-4 flex justify-between gap-4 text-sm">
            <RouterLink class="link" to="/masuk">Kembali ke halaman masuk</RouterLink>
            <RouterLink v-if="mode === 'reset'" class="link" to="/lupa-sandi">Minta tautan baru</RouterLink>
        </p>
    </main>
</template>
