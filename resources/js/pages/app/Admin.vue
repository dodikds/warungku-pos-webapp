<script setup>
import { onMounted, ref } from 'vue';
import { api, run, rp, dt, invoiceLabel } from '../../lib';

const invoices = ref([]);
const query = ref('');
const status = { pending: 'Belum lunas', paid: 'Lunas', cancelled: 'Diganti' };
const load = () => run(async () => (invoices.value = (await api('admin/invoices?q=' + encodeURIComponent(query.value))).data));
onMounted(load);

async function confirmPaid(i) {
    const replaced = i.status === 'cancelled';
    const warning = replaced ? 'PERHATIAN: tagihan ini sudah diganti dengan tagihan lain. Lanjutkan hanya bila pelanggan memang mentransfer untuk nomor ini.\n\n' : '';
    if (!confirm(`${warning}Uang ${rp(i.amount)} dari ${i.tenant.name} (${i.code}) sudah masuk ke rekening?\n\n${i.type === 'quota' ? `Kuota toko langsung bertambah ${i.extra_users} pengguna.` : `Masa aktif toko langsung bertambah ${i.months} bulan.`}`)) return;
    if (await run(() => api(`admin/invoices/${i.id}/confirm`, { method: 'POST', body: { replaced } }), `Pembayaran ${i.tenant.name} dikonfirmasi.`)) load();
}
</script>

<template>
    <h1 class="title">Konfirmasi pembayaran</h1>
    <form class="mb-4 flex max-w-xl gap-2" @submit.prevent="load">
        <input v-model="query" class="input" type="search" placeholder="Nomor invoice atau nama toko" aria-label="Cari tagihan">
        <button class="btn">Cari</button>
    </form>
    <div class="card overflow-x-auto">
        <table class="tbl">
            <thead><tr><th>Nomor invoice</th><th>Toko</th><th>Dibuat</th><th>Paket</th><th>Nominal</th><th>Status</th><th>Aktif sampai</th><th></th></tr></thead>
            <tbody>
                <tr v-for="i in invoices" :key="i.id">
                    <td>{{ i.code }}</td><td>{{ i.tenant.name }}</td><td>{{ dt(i.created_at) }}</td><td>{{ invoiceLabel(i) }}</td><td>{{ rp(i.amount) }}</td><td>{{ status[i.status] }}</td><td>{{ dt(i.tenant.active_until) }}</td>
                    <td><button v-if="i.status !== 'paid'" class="link" @click="confirmPaid(i)">{{ i.status === 'cancelled' ? 'Tetap konfirmasi' : 'Konfirmasi lunas' }}</button></td>
                </tr>
            </tbody>
        </table>
        <p v-if="!invoices.length" class="p-4 text-sm text-sub">Tidak ada tagihan.</p>
    </div>
</template>
