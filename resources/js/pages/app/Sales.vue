<script setup>
import { onMounted, ref } from 'vue';
import { api, run, rp, dt, day, isStaff } from '../../lib';
import { useRoute } from 'vue-router';
import Receipt from './Receipt.vue';

const page = ref({ data: [], current_page: 1, last_page: 1 });
// Beranda membuka halaman ini dengan periode yang sedang dipilih.
const { query } = useRoute();
const from = ref(query.from || day(-30));
const to = ref(query.to || day());
const receipt = ref(null);

const load = (n = 1) => run(async () => (page.value = await api(`sales?from=${from.value}&to=${to.value}&page=${n}`)));
onMounted(load);

async function voidSale(s) {
    if (!confirm(`Batalkan ${s.code}? Stok akan dikembalikan.`)) return;
    if (await run(() => api(`sales/${s.id}/void`, { method: 'POST' }), 'Transaksi dibatalkan.')) load(page.value.current_page);
}
</script>

<template>
    <h1 class="title">Penjualan</h1>
    <form class="mb-3 flex flex-wrap gap-2" @submit.prevent="load()">
        <input v-model="from" type="date" class="input w-auto!"><input v-model="to" type="date" class="input w-auto!"><button class="btn">Tampilkan</button>
    </form>
    <div class="card overflow-x-auto">
        <table class="tbl">
            <thead><tr><th>Kode</th><th>Waktu</th><th>Kasir</th><th>Pelanggan</th><th>Total</th><th></th></tr></thead>
            <tbody>
                <tr v-for="s in page.data" :key="s.id" :class="{ 'text-stone-400 line-through': s.status === 'void' }">
                    <td>{{ s.code }}</td><td>{{ dt(s.sold_at) }}</td><td>{{ s.user?.name }}</td><td>{{ s.customer?.name ?? 'Umum' }}</td><td>{{ rp(s.total) }}</td>
                    <td class="space-x-3 whitespace-nowrap text-right">
                        <button class="link" @click="receipt = s">Struk</button>
                        <button v-if="isStaff() && s.status !== 'void'" class="link-red" @click="voidSale(s)">Batalkan</button>
                    </td>
                </tr>
            </tbody>
        </table>
        <div class="mt-3 flex items-center gap-3 text-sm">
            <button class="btn-alt" :disabled="page.current_page <= 1" @click="load(page.current_page - 1)">Sebelumnya</button>
            <span>{{ page.current_page }} / {{ page.last_page }}</span>
            <button class="btn-alt" :disabled="page.current_page >= page.last_page" @click="load(page.current_page + 1)">Berikutnya</button>
        </div>
    </div>
    <Receipt v-if="receipt" :sale="receipt" @close="receipt = null" />
</template>
