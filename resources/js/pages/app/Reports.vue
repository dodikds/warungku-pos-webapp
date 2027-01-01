<script setup>
import { computed, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { api, run, rp, day, save } from '../../lib';

// Beranda membuka halaman ini dengan periode yang sedang dipilih.
const { query } = useRoute();
const from = ref(query.from || day(-30));
const to = ref(query.to || day());
const data = ref(null);
const load = () => run(async () => (data.value = await api(`reports/summary?from=${from.value}&to=${to.value}`)));
onMounted(load);

const cards = computed(() => data.value && [
    ['Omzet', rp(data.value.revenue)], ['Jumlah transaksi', data.value.count], ['Modal terjual', rp(data.value.cogs)],
    ['Laba kotor', rp(data.value.gross_profit)], ['Pajak', rp(data.value.tax)], ['Pembelian', rp(data.value.purchases)],
]);
const sections = computed(() => data.value && [
    ['Penjualan harian', ['Tanggal', 'Transaksi', 'Omzet'], data.value.daily.map((r) => [r.date, r.count, +r.total])],
    ['Rekap bulanan', ['Bulan', 'Transaksi', 'Omzet'], data.value.monthly.map((r) => [r.month, r.count, +r.total])],
    ['Omzet per kasir', ['Kasir', 'Transaksi', 'Omzet'], data.value.cashiers.map((r) => [r.name, r.count, +r.total])],
    ['Produk terlaris', ['Produk', 'Terjual', 'Omzet'], data.value.best.map((r) => [r.name, +r.qty, +r.total])],
    ['Stok', ['Produk', 'Sisa', 'Nilai modal'], data.value.stock.map((r) => [r.name, r.stock, r.stock * r.buy_price])],
]);

function csv([title, head, rows]) {
    // Awalan petik mencegah teks dibaca sebagai rumus oleh spreadsheet.
    const cell = (v) => `"${String(typeof v === 'string' && /^[=+\-@\t\r]/.test(v) ? "'" + v : v).replaceAll('"', '""')}"`;
    save(new Blob(['\ufeff' + [head, ...rows].map((r) => r.map(cell).join(',')).join('\n')], { type: 'text/csv' }), title + '.csv');
}
</script>

<template>
    <h1 class="title">Laporan</h1>
    <form class="mb-3 flex flex-wrap gap-2" @submit.prevent="load">
        <input v-model="from" type="date" class="input w-auto!"><input v-model="to" type="date" class="input w-auto!"><button class="btn">Tampilkan</button>
    </form>
    <template v-if="data">
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-3">
            <div v-for="[l, v] in cards" :key="l" class="card"><p class="text-xs text-stone-500">{{ l }}</p><p class="text-xl font-bold">{{ v }}</p></div>
        </div>
        <div class="mt-4 grid gap-4 xl:grid-cols-2">
            <div v-for="s in sections" :key="s[0]" class="card overflow-x-auto">
                <div class="flex justify-between"><h2 class="font-semibold">{{ s[0] }}</h2><button class="link" @click="csv(s)">Unduh CSV</button></div>
                <table class="tbl">
                    <thead><tr><th v-for="h in s[1]" :key="h">{{ h }}</th></tr></thead>
                    <tbody><tr v-for="(r, i) in s[2]" :key="i"><td>{{ r[0] }}</td><td>{{ r[1] }}</td><td>{{ rp(r[2]) }}</td></tr></tbody>
                </table>
            </div>
        </div>
    </template>
</template>
