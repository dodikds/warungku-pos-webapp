<script setup>
import { onMounted, ref } from 'vue';
import { api, run } from '../../lib';

const users = ref([]);
const blank = () => ({ name: '', email: '', password: '', role: 'cashier' });
const form = ref(blank());
const roles = { owner: 'Pemilik', admin: 'Admin', cashier: 'Kasir' };
const load = () => run(async () => (users.value = await api('users')));
onMounted(load);

async function add() {
    if (await run(() => api('users', { method: 'POST', body: form.value }), 'Pengguna ditambahkan.')) {
        form.value = blank();
        load();
    }
}
async function update(u, body) {
    await run(() => api('users/' + u.id, { method: 'PUT', body }), 'Tersimpan.');
    load();
}
function reset(u) {
    const password = prompt(`Kata sandi baru untuk ${u.name} (min. 8 karakter)`);
    if (password) update(u, { password });
}
</script>

<template>
    <h1 class="title">Pengguna</h1>
    <form class="card mb-4 flex flex-wrap gap-2" @submit.prevent="add">
        <input v-model="form.name" class="input max-w-40" placeholder="Nama" required>
        <input v-model="form.email" type="email" class="input max-w-xs" placeholder="Email" required>
        <input v-model="form.password" type="password" class="input max-w-48" placeholder="Kata sandi" minlength="8" autocomplete="new-password" required>
        <select v-model="form.role" class="input w-auto!"><option value="cashier">Kasir</option><option value="admin">Admin</option></select>
        <button class="btn">Tambah</button>
    </form>
    <div class="card overflow-x-auto">
        <table class="tbl">
            <tbody>
                <tr v-for="u in users" :key="u.id">
                    <td>{{ u.name }}</td><td>{{ u.email }}</td><td>{{ roles[u.role] }}</td><td>{{ u.is_active ? 'Aktif' : 'Nonaktif' }}</td>
                    <td class="space-x-3 text-right">
                        <template v-if="u.role !== 'owner'">
                            <button class="link" @click="reset(u)">Ganti sandi</button>
                            <button class="link" @click="update(u, { is_active: !u.is_active })">{{ u.is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                        </template>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
