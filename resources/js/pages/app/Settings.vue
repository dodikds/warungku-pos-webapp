<script setup>
import { ref } from 'vue';
import { api, run, session, download, day } from '../../lib';

const form = ref({ ...session.tenant });
const submit = () => run(async () => (session.tenant = await api('settings', { method: 'PUT', body: form.value })), 'Pengaturan disimpan.');
const backup = () => run(() => download('backup', `backup-${day()}.json`));
</script>

<template>
    <h1 class="title">Pengaturan</h1>
    <form class="card grid max-w-xl gap-3" @submit.prevent="submit">
        <label class="text-sm">Nama usaha<input v-model="form.name" class="input" required></label>
        <label class="text-sm">Telepon<input v-model="form.phone" class="input"></label>
        <label class="text-sm">Alamat<textarea v-model="form.address" class="input"></textarea></label>
        <label class="text-sm">Pajak (%)<input v-model="form.tax_percent" type="number" min="0" max="100" step="0.01" class="input" required></label>
        <label class="text-sm">Catatan kaki struk<input v-model="form.receipt_footer" class="input"></label>
        <label class="text-sm">Lebar kertas struk<select v-model="form.receipt_width" class="input"><option :value="58">58 mm</option><option :value="80">80 mm</option></select></label>
        <label class="flex gap-2 text-sm"><input v-model="form.allow_negative_stock" type="checkbox"> Izinkan jual walau stok habis</label>
        <button class="btn">Simpan</button>
    </form>
    <div class="card mt-4 max-w-xl">
        <h2 class="font-semibold">Cadangan data</h2>
        <p class="my-2 text-sm text-stone-600">Unduh seluruh data toko dalam format JSON.</p>
        <button class="btn-alt" @click="backup">Unduh cadangan</button>
    </div>
</template>
