<script setup>
import { reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import { api, run, session, setSession, config } from '../lib';

const props = defineProps({ mode: String });
const router = useRouter();
const form = reactive({ business_name: '', name: '', email: '', password: '' });
const busy = ref(false);

async function submit() {
    busy.value = true;
    await run(async () => {
        setSession(await api(props.mode === 'login' ? 'login' : 'register', { method: 'POST', body: form }));
        router.push('/app');
    });
    busy.value = false;
}
</script>

<template>
    <main class="mx-auto max-w-sm px-4 py-16">
        <RouterLink to="/" class="font-extrabold text-emerald-800">{{ config.brand }}</RouterLink>
        <h1 class="my-4 text-2xl font-bold">{{ mode === 'login' ? 'Masuk' : `Coba gratis ${config.trial} hari` }}</h1>
        <form class="card space-y-3" @submit.prevent="submit">
            <p v-if="session.error" class="rounded-lg bg-red-50 p-2 text-sm text-red-700">{{ session.error }}</p>
            <template v-if="mode === 'register'">
                <input v-model="form.business_name" class="input" placeholder="Nama usaha" required>
                <input v-model="form.name" class="input" placeholder="Nama Anda" required>
            </template>
            <input v-model="form.email" type="email" class="input" placeholder="Email" autocomplete="email" required>
            <input v-model="form.password" type="password" class="input" placeholder="Kata sandi (min. 8 karakter)" minlength="8" required>
            <button class="btn w-full" :disabled="busy">{{ mode === 'login' ? 'Masuk' : 'Buat akun' }}</button>
        </form>
        <p class="mt-4 text-sm">
            <RouterLink class="link" :to="mode === 'login' ? '/daftar' : '/masuk'">{{ mode === 'login' ? 'Belum punya akun? Daftar' : 'Sudah punya akun? Masuk' }}</RouterLink>
        </p>
    </main>
</template>
