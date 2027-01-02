<script setup>
import { onMounted, ref } from 'vue';
import { api, run, rp, dt, session, invoiceLabel } from '../../lib';

const data = ref(null);
const months = ref(null); // awalnya paket yang dipilih saat mendaftar
const status = { pending: 'Menunggu pembayaran', paid: 'Lunas', cancelled: 'Batal' };
const load = () => run(async () => {
    data.value = await api('billing');
    session.tenant = data.value.tenant;
    if (!months.value) months.value = data.value.plans.find((p) => p.months === data.value.tenant.plan_months)?.months ?? data.value.plans[0].months;
});
onMounted(load);

async function pay(id) {
    let invoice;
    if (!(await run(async () => (invoice = await api(`billing/${id}/pay`, { method: 'POST' }))))) return;
    if (invoice.payment_url && invoice.status === 'pending') location.assign(invoice.payment_url);
    else load();
}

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
            <p>Status: <strong>{{ data.tenant.is_active ? (data.tenant.is_trial ? 'Masa coba' : 'Aktif') : 'Tidak aktif' }}</strong><template v-if="data.invoices.some((i) => i.status === 'paid')">, berlaku sampai {{ dt(data.tenant.active_until) }}</template></p>
            <p>{{ rp(data.price_monthly) }} per bulan<template v-if="data.quota.renew"> + {{ data.quota.renew }} tambahan pengguna × {{ rp(data.quota.price_user) }}</template></p>
            <div class="flex gap-2">
                <select v-model="months" class="input w-auto!"><option v-for="p in data.plans" :key="p.months" :value="p.months">{{ p.months }} bulan — {{ rp(p.price) }}{{ p.discount ? ` (hemat ${p.discount}%)` : '' }}</option></select>
                <button class="btn" @click="order">Buat tagihan</button>
            </div>
        </div>
        <div class="card mt-4 overflow-x-auto">
            <table class="tbl">
                <tbody>
                    <tr v-for="i in data.invoices" :key="i.id">
                        <td>{{ i.code }}</td><td>{{ invoiceLabel(i) }}</td><td>{{ rp(i.amount) }}</td><td>{{ status[i.status] }}</td>
                        <td>
                            <button v-if="i.status === 'pending' && data.online_payment" class="link" @click="pay(i.id)">Bayar</button>
                            <span v-else-if="i.status === 'pending'" class="text-xs">Transfer ke {{ data.bank_info }}, cantumkan kode tagihan.
                                <a v-if="i.confirm_url" :href="i.confirm_url" target="_blank" rel="noopener" class="link">Kirim bukti lewat WhatsApp</a>
                            </span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </template>
</template>
