<script setup>
import { onMounted, ref } from 'vue';
import { api, run, rp } from '../../lib';

const page = ref({ data: [], current_page: 1, last_page: 1 });
const categories = ref([]);
const q = ref('');
const form = ref(null);
const fields = [['name', 'Nama produk', 'text'], ['sku', 'SKU', 'text'], ['barcode', 'Barcode', 'text'], ['buy_price', 'Harga beli', 'number'], ['sell_price', 'Harga jual', 'number'], ['min_stock', 'Stok minimum', 'number']];

const load = (n = 1) => run(async () => (page.value = await api(`products?page=${n}&q=${encodeURIComponent(q.value)}`)));
onMounted(async () => {
    await load();
    await run(async () => (categories.value = await api('categories')));
});

async function submit() {
    const f = form.value;
    const ok = await run(() => api(f.id ? `products/${f.id}` : 'products', { method: f.id ? 'PUT' : 'POST', body: f }), 'Produk disimpan.');
    if (ok) {
        form.value = null;
        load(page.value.current_page);
    }
}

async function remove(p) {
    if (!confirm(`Hapus ${p.name}?`)) return;
    if (await run(() => api('products/' + p.id, { method: 'DELETE' }), 'Produk dihapus.')) load();
}
</script>

<template>
    <h1 class="title">Produk</h1>
    <div class="mb-3 flex gap-2">
        <input v-model="q" class="input max-w-xs" placeholder="Cari lalu Enter" @keydown.enter="load()">
        <button class="btn" @click="form = { category_id: null, buy_price: 0, stock: 0, min_stock: 0 }">Tambah produk</button>
    </div>
    <form v-if="form" class="card mb-4 grid gap-3 sm:grid-cols-3" @submit.prevent="submit">
        <label v-for="[key, label, type] in fields" :key="key" class="text-sm">{{ label }}<input v-model="form[key]" :type="type" min="0" class="input" :required="key === 'name' || key === 'sell_price'"></label>
        <label class="text-sm">Kategori<select v-model="form.category_id" class="input"><option :value="null">Tanpa kategori</option><option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option></select></label>
        <label v-if="!form.id" class="text-sm">Stok awal<input v-model="form.stock" type="number" min="0" class="input"></label>
        <div class="flex items-end gap-2"><button class="btn">Simpan</button><button type="button" class="btn-alt" @click="form = null">Batal</button></div>
    </form>
    <div class="card overflow-x-auto">
        <table class="tbl">
            <thead><tr><th>Nama</th><th>SKU</th><th>Beli</th><th>Jual</th><th>Stok</th><th></th></tr></thead>
            <tbody>
                <tr v-for="p in page.data" :key="p.id">
                    <td>{{ p.name }}</td><td>{{ p.sku }}</td><td>{{ rp(p.buy_price) }}</td><td>{{ rp(p.sell_price) }}</td>
                    <td :class="{ 'font-bold text-red-600': p.stock <= p.min_stock }">{{ p.stock }}</td>
                    <td class="space-x-3 whitespace-nowrap text-right"><button class="link" @click="form = { ...p }">Ubah</button><button class="link-red" @click="remove(p)">Hapus</button></td>
                </tr>
            </tbody>
        </table>
        <div class="mt-3 flex items-center gap-3 text-sm">
            <button class="btn-alt" :disabled="page.current_page <= 1" @click="load(page.current_page - 1)">Sebelumnya</button>
            <span>{{ page.current_page }} / {{ page.last_page }}</span>
            <button class="btn-alt" :disabled="page.current_page >= page.last_page" @click="load(page.current_page + 1)">Berikutnya</button>
        </div>
    </div>
</template>
