<script setup>
import { onMounted, ref } from 'vue';
import { api, run, rp, dt } from '../../lib';

const props = defineProps({ type: String });
const label = { categories: 'Kategori', customers: 'Pelanggan', suppliers: 'Supplier' }[props.type];
const contact = props.type !== 'categories';
const rows = ref([]);
const form = ref({});
const history = ref(null);

const load = () => run(async () => (rows.value = await api(props.type)));
onMounted(load);

async function submit() {
    const f = form.value;
    if (await run(() => api(f.id ? `${props.type}/${f.id}` : props.type, { method: f.id ? 'PUT' : 'POST', body: f }), 'Tersimpan.')) {
        form.value = {};
        load();
    }
}
async function remove(r) {
    if (confirm(`Hapus ${r.name}?`) && (await run(() => api(`${props.type}/${r.id}`, { method: 'DELETE' }), 'Dihapus.'))) load();
}
const show = (r) => run(async () => (history.value = { name: r.name, rows: await api(`${props.type}/${r.id}/history`) }));
</script>

<template>
    <h1 class="title">{{ label }}</h1>
    <form class="card mb-4 flex flex-wrap gap-2" @submit.prevent="submit">
        <input v-model="form.name" class="input max-w-xs" :placeholder="'Nama ' + label.toLowerCase()" required>
        <template v-if="contact">
            <input v-model="form.phone" class="input max-w-40" placeholder="Telepon">
            <input v-model="form.address" class="input max-w-xs" placeholder="Alamat">
        </template>
        <button class="btn">{{ form.id ? 'Simpan' : 'Tambah' }}</button>
        <button v-if="form.id" type="button" class="btn-alt" @click="form = {}">Batal</button>
    </form>
    <div class="card overflow-x-auto">
        <table class="tbl">
            <tbody>
                <tr v-for="r in rows" :key="r.id">
                    <td class="font-medium">{{ r.name }}</td><td v-if="contact">{{ r.phone }}</td><td v-if="contact">{{ r.address }}</td>
                    <td class="space-x-3 whitespace-nowrap text-right">
                        <button v-if="contact" class="link" @click="show(r)">Riwayat</button>
                        <button class="link" @click="form = { ...r }">Ubah</button>
                        <button class="link-red" @click="remove(r)">Hapus</button>
                    </td>
                </tr>
            </tbody>
        </table>
        <p v-if="!rows.length" class="text-sm text-stone-500">Belum ada data.</p>
    </div>
    <div v-if="history" class="card mt-4">
        <h2 class="mb-2 font-semibold">Riwayat {{ history.name }}</h2>
        <table class="tbl"><tbody><tr v-for="h in history.rows" :key="h.id"><td>{{ h.code }}</td><td>{{ dt(h.sold_at ?? h.created_at) }}</td><td>{{ h.status === 'void' ? 'Batal' : '' }}</td><td class="text-right">{{ rp(h.total) }}</td></tr></tbody></table>
        <p v-if="!history.rows.length" class="text-sm text-stone-500">Belum ada transaksi.</p>
    </div>
</template>
