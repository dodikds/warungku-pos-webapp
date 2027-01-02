<script setup>
import { computed, nextTick, ref } from 'vue';
import { rp, dt, methods, session } from '../../lib';

const props = defineProps({ sale: Object });
defineEmits(['close']);

const num = (n) => rp(n).slice(2); // tanpa "Rp"
const stamp = (s) => dt(s).replace(/(\d)\.(\d)/, '$1:$2');
// Transaksi yang baru dibuat belum memuat kasirnya; itu pasti pengguna yang sedang masuk.
const cashier = computed(() => ('user' in props.sale ? props.sale.user?.name : session.user?.name) ?? '-');
const printedAt = ref(new Date());

async function print() {
    printedAt.value = new Date();
    await nextTick();
    window.print();
}
</script>

<template>
    <div class="fixed inset-0 z-20 overflow-auto bg-black/50 p-4" @click.self="$emit('close')">
        <div class="mx-auto w-fit">
            <div id="receipt" class="bg-white p-3 text-xs font-semibold text-black shadow" :style="{ width: session.tenant.receipt_width + 'mm', '--paper': session.tenant.receipt_width + 'mm', '--printable': (session.tenant.receipt_width === 80 ? 72 : 48) + 'mm' }">
                <div class="text-center">
                    <p class="text-lg leading-tight font-extrabold">{{ session.tenant.name }}</p>
                    <p>{{ session.tenant.address }}</p>
                    <p>{{ session.tenant.phone }}</p>
                </div>
                <div class="mt-2 border-t-2 border-black pt-2">
                    <p class="flex justify-between gap-2"><span>No.</span><span class="font-bold">{{ sale.code }}</span></p>
                    <p class="flex justify-between gap-2"><span>Waktu</span><span class="font-bold">{{ stamp(sale.sold_at).replace(',', '') }}</span></p>
                    <p class="flex justify-between gap-2"><span>Kasir</span><span class="min-w-0 text-right font-bold">{{ cashier }}</span></p>
                </div>
                <p v-if="sale.status === 'void'" class="mt-2 text-center text-sm font-extrabold">** DIBATALKAN **</p>
                <div class="my-2 space-y-1 border-y-2 border-dashed border-black py-2">
                    <div v-for="i in sale.items" :key="i.id" class="flex gap-2">
                        <span class="min-w-4 font-extrabold">{{ i.qty }}</span>
                        <div class="min-w-0 flex-1">
                            <p class="font-bold">{{ i.name }}</p>
                            <p class="flex justify-between gap-2"><span>@ {{ num(i.price) }}</span><span class="font-bold">{{ num(i.price * i.qty) }}</span></p>
                            <p v-if="i.discount" class="flex justify-between gap-2"><span>Diskon</span><span class="font-bold">-{{ num(i.discount) }}</span></p>
                        </div>
                    </div>
                </div>
                <p>{{ sale.items.reduce((n, i) => n + i.qty, 0) }} barang</p>
                <template v-if="sale.discount || sale.tax">
                    <p class="flex justify-between"><span>Subtotal</span><span>{{ num(sale.subtotal) }}</span></p>
                    <p v-if="sale.discount" class="flex justify-between"><span>Diskon</span><span>-{{ num(sale.discount) }}</span></p>
                    <p v-if="sale.tax" class="flex justify-between"><span>Pajak</span><span>{{ num(sale.tax) }}</span></p>
                </template>
                <p class="ink my-2 flex items-center justify-between gap-2 rounded-md px-2 py-1.5 font-extrabold"><span class="text-sm">Total</span><span class="text-lg leading-tight">{{ rp(sale.total) }}</span></p>
                <p v-for="p in sale.payments" :key="p.id" class="flex justify-between"><span>Dibayar{{ p.method === 'cash' ? '' : ` (${methods[p.method]})` }}</span><span>{{ num(p.amount) }}</span></p>
                <p v-if="sale.change" class="flex justify-between"><span>Kembali</span><span>{{ num(sale.change) }}</span></p>
                <div class="mt-2 border-t-2 border-black pt-2 text-center">
                    <p class="font-bold">{{ session.tenant.receipt_footer }}</p>
                    <p class="mt-1 text-[11px]">Dicetak {{ stamp(printedAt) }}</p>
                    <p class="ink mt-1.5 inline-block rounded px-2 py-0.5 text-[10px] font-extrabold">Powered by DeePOS</p>
                </div>
            </div>
            <div class="mt-3 flex gap-2">
                <button class="btn flex-1" @click="print">Cetak</button>
                <button class="btn-alt" @click="$emit('close')">Tutup</button>
            </div>
        </div>
    </div>
</template>
