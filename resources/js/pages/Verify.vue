<script setup>
import { useRouter } from 'vue-router';
import { api, run, session, setSession } from '../lib';

const router = useRouter();

const resend = () => run(() => api('email/resend', { method: 'POST' }), 'Email verifikasi dikirim ulang.');

async function check() {
    await run(async () => {
        setSession(await api('me'));
        if (!session.user.email_verified) throw new Error('Email belum diverifikasi. Klik tautan di email Anda.');
        router.push('/app');
    });
}

async function logout() {
    await api('logout', { method: 'POST' }).catch(() => {});
    setSession(null);
    router.push('/masuk');
}
</script>

<template>
    <main class="mx-auto max-w-sm px-4 py-16">
        <h1 class="title">Cek email Anda</h1>
        <div class="card space-y-3">
            <p class="text-sm">Buka tautan verifikasi yang dikirim ke <strong>{{ session.user?.email }}</strong>. Periksa juga folder spam.</p>
            <p v-if="session.error" class="rounded-lg bg-red-50 p-2 text-sm text-red-700">{{ session.error }}</p>
            <p v-if="session.notice" class="rounded-lg bg-emerald-50 p-2 text-sm text-emerald-800">{{ session.notice }}</p>
            <button class="btn w-full" @click="check">Saya sudah verifikasi</button>
            <button class="btn-alt w-full" @click="resend">Kirim ulang email</button>
            <button class="link" @click="logout">Keluar / salah alamat email</button>
        </div>
    </main>
</template>
