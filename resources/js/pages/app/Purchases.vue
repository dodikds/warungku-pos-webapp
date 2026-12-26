<script setup>
import { computed, onMounted, ref } from 'vue';
import { api, run, rp, dt } from '../../lib';
import ProductPicker from './ProductPicker.vue';

const list = ref([]);
const suppliers = ref([]);
const supplierId = ref(null);
const items = ref([]);
const returning = ref(null);
const total = computed(() => items.value.reduce((s, i) => s + i.qty * i.cost, 0));

const load = () => run(async () => (list.value = (await api('purchases')).data));
onMounted(async () => {
    await load();
    await run(async () => (suppliers.value = await api('suppliers')));
});

const pick = (p) => {
    if (!items.value.some((i) => i.product_id === p.id)) items.value.push({ product_id: p.id, name: p.name, qty: 1, cost: p.buy_price });
};

async function submit() {
    if (await run(() => api('purchases', { method: 'POST', body: { supplier_id: supplierId.value, items: items.value } }), 'Pembelian dicatat, stok bertambah.')) {
        items.value = [];
        load();
    }
}

async function submitReturn() {
    const rows = returning.value.items.filter((i) => i.back > 0).map((i) => ({ item_id: i.id, qty: i.back }));
    if (await run(() => api(`purchases/${returning.value.id}/return`, { method: 'POST', body: { items: rows } }), 'Retur dicatat.')) {
        returning.value = null;
        load();
    }
}
</script>

<template>
    <h1 class="title">Pembelian</h1>
    <form class="card mb-4 space-y-3" @submit.prevent="submit">
        <select v-model="supplierId" class="input max-w-xs"><option :value="null">Tanpa supplier</option><option v-for="s in suppliers" :key="s.id" :value="s.id">{{ s.name }}</option></select>
        <ProductPicker @pick="pick" />
        <div v-for="(i, n) in items" :key="i.product_id" class="flex flex-wrap items-center gap-2 text-sm">
            <span class="w-44">{{ i.name }}</span>
            <label>Jumlah <input v-model.number="i.qty" type="number" min="1" class="input w-24!" required></label>
            <label>Harga beli <input v-model.number="i.cost" type="number" min="0" class="input w-32!" required></label>
            <button type="button" class="link-red" @click="items.splice(n, 1)">Hapus</button>
        </div>
        <div class="flex items-center justify-between"><strong>Total {{ rp(total) }}</strong><button class="btn" :disabled="!items.length">Simpan pembelian</button></div>
    </form>
    <div class="card overflow-x-auto">
        <table class="tbl">
            <thead><tr><th>Kode</th><th>Waktu</th><th>Supplier</th><th>Total</th><th>Retur</th><th></th></tr></thead>
            <tbody>
                <tr v-for="p in list" :key="p.id">
                    <td>{{ p.code }}</td><td>{{ dt(p.created_at) }}</td><td>{{ p.supplier?.name ?? '-' }}</td><td>{{ rp(p.total) }}</td><td>{{ rp(p.returned_total) }}</td>
                    <td><button class="link" @click="returning = { ...p, items: p.items.map((i) => ({ ...i, back: 0 })) }">Retur</button></td>
                </tr>
            </tbody>
        </table>
    </div>
    <form v-if="returning" class="card mt-4 space-y-2" @submit.prevent="submitReturn">
        <h2 class="font-semibold">Retur {{ returning.code }}</h2>
        <label v-for="i in returning.items" :key="i.id" class="flex items-center gap-3 text-sm">
            <span class="w-44">{{ i.product.name }}</span>
            <input v-model.number="i.back" type="number" min="0" :max="i.qty - i.returned_qty" class="input w-24!">
            <span class="text-stone-500">maks. {{ i.qty - i.returned_qty }}</span>
        </label>
        <button class="btn">Simpan retur</button> <button type="button" class="btn-alt" @click="returning = null">Batal</button>
    </form>
</template>
