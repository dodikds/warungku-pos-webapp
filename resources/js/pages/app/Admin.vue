<script setup>
import { onMounted, ref } from 'vue';
import { api, run, rp, dt } from '../../lib';

const invoices = ref([]);
const load = () => run(async () => (invoices.value = (await api('admin/invoices')).data));
onMounted(load);

async function confirmPaid(i) {
    if (!confirm(`Pembayaran ${rp(i.amount)} dari ${i.tenant.name} sudah masuk?`)) return;
    if (await run(() => api(`admin/invoices/${i.id}/confirm`, { method: 'POST' }), 'Langganan diperpanjang.')) load();
}
</script>

<template>
    <h1 class="title">Admin platform: tagihan</h1>
    <div class="card overflow-x-auto">
        <table class="tbl">
            <thead><tr><th>Kode</th><th>Toko</th><th>Dibuat</th><th>Nominal</th><th>Status</th><th></th></tr></thead>
            <tbody>
                <tr v-for="i in invoices" :key="i.id">
                    <td>{{ i.code }}</td><td>{{ i.tenant.name }}</td><td>{{ dt(i.created_at) }}</td><td>{{ rp(i.amount) }}</td><td>{{ i.status }}</td>
                    <td><button v-if="i.status === 'pending'" class="link" @click="confirmPaid(i)">Konfirmasi lunas</button></td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
