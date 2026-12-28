<script setup>
import { onMounted, ref } from 'vue';
import { api, run, rp, dt, session } from '../../lib';

const data = ref(null);
const months = ref(1);
const status = { pending: 'Menunggu pembayaran', paid: 'Lunas', cancelled: 'Batal' };
const load = () => run(async () => {
    data.value = await api('billing');
    session.tenant = data.value.tenant;
});
onMounted(load);

async function order() {
    let invoice;
    if (!(await run(async () => (invoice = await api('billing', { method: 'POST', body: { months: months.value } }))))) return;
    if (invoice.payment_url) location.assign(invoice.payment_url);
    else load();
}
</script>

<template>
    <h1 class="title">Langganan</h1>
    <template v-if="data">
        <div class="card max-w-xl space-y-3">
            <p>Status: <strong>{{ data.tenant.is_active ? (data.tenant.is_trial ? 'Masa coba' : 'Aktif') : 'Tidak aktif' }}</strong>, berlaku sampai {{ dt(data.tenant.active_until) }}</p>
            <p>{{ rp(data.price_monthly) }} per bulan</p>
            <div class="flex gap-2">
                <select v-model="months" class="input w-auto!"><option v-for="m in [1, 3, 6, 12]" :key="m" :value="m">{{ m }} bulan — {{ rp(m * data.price_monthly) }}</option></select>
                <button class="btn" @click="order">Buat tagihan</button>
            </div>
        </div>
        <div class="card mt-4 overflow-x-auto">
            <table class="tbl">
                <tbody>
                    <tr v-for="i in data.invoices" :key="i.id">
                        <td>{{ i.code }}</td><td>{{ i.months ? `${i.months} bulan` : 'Masa coba' }}</td><td>{{ rp(i.amount) }}</td><td>{{ status[i.status] }}</td>
                        <td>
                            <a v-if="i.status === 'pending' && i.payment_url" :href="i.payment_url" class="link">Bayar</a>
                            <span v-else-if="i.status === 'pending'" class="text-xs">Transfer ke {{ data.bank_info }}, cantumkan kode tagihan.</span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </template>
</template>
