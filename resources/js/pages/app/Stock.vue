<script setup>
import { onMounted, ref } from 'vue';
import { api, run, dt } from '../../lib';
import ProductPicker from './ProductPicker.vue';

const modes = { in: 'Stok masuk', out: 'Stok keluar', opname: 'Stok opname' };
const types = { sale: 'Penjualan', void: 'Batal jual', purchase: 'Pembelian', return: 'Retur beli', in: 'Masuk', out: 'Keluar', opname: 'Opname', initial: 'Stok awal' };
const mode = ref('in');
const note = ref('');
const items = ref([]);
const moves = ref([]);

const load = () => run(async () => (moves.value = (await api('stock-movements')).data));
onMounted(load);

const pick = (p) => {
    if (!items.value.some((i) => i.product_id === p.id)) items.value.push({ product_id: p.id, name: p.name, stock: p.stock, qty: mode.value === 'opname' ? p.stock : 1 });
};

async function submit() {
    if (await run(() => api('stock-adjustments', { method: 'POST', body: { mode: mode.value, note: note.value, items: items.value } }), 'Stok diperbarui.')) {
        items.value = [];
        note.value = '';
        load();
    }
}
</script>

<template>
    <h1 class="title">Persediaan</h1>
    <form class="card mb-4 space-y-3" @submit.prevent="submit">
        <div class="flex flex-wrap gap-2">
            <select v-model="mode" class="input w-auto!" @change="items = []"><option v-for="(l, k) in modes" :key="k" :value="k">{{ l }}</option></select>
            <input v-model="note" class="input max-w-sm" placeholder="Catatan">
        </div>
        <ProductPicker @pick="pick" />
        <label v-for="(i, n) in items" :key="i.product_id" class="flex items-center gap-2 text-sm">
            <span class="w-44">{{ i.name }} (sistem: {{ i.stock }})</span>
            <input v-model.number="i.qty" type="number" min="0" class="input w-28!" required>
            <span>{{ mode === 'opname' ? 'hasil hitung fisik' : 'jumlah' }}</span>
            <button type="button" class="link-red" @click="items.splice(n, 1)">Hapus</button>
        </label>
        <button class="btn" :disabled="!items.length">Simpan</button>
    </form>
    <div class="card overflow-x-auto">
        <h2 class="mb-2 font-semibold">Mutasi stok</h2>
        <table class="tbl">
            <thead><tr><th>Waktu</th><th>Produk</th><th>Jenis</th><th>Jumlah</th><th>Sisa</th><th>Catatan</th></tr></thead>
            <tbody><tr v-for="m in moves" :key="m.id"><td>{{ dt(m.created_at) }}</td><td>{{ m.product?.name }}</td><td>{{ types[m.type] }}</td><td>{{ m.qty > 0 ? '+' : '' }}{{ m.qty }}</td><td>{{ m.balance }}</td><td>{{ m.note }}</td></tr></tbody>
        </table>
    </div>
</template>
