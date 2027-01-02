<script setup>
import { rp, dt, methods, session } from '../../lib';

defineProps({ sale: Object });
defineEmits(['close']);
const print = () => window.print();
</script>

<template>
    <div class="fixed inset-0 z-20 overflow-auto bg-black/50 p-4" @click.self="$emit('close')">
        <div class="mx-auto w-fit">
            <div id="receipt" class="bg-white p-3 font-mono text-xs shadow" :style="{ width: session.tenant.receipt_width + 'mm', '--paper': session.tenant.receipt_width + 'mm', '--printable': (session.tenant.receipt_width === 80 ? 72 : 48) + 'mm' }">
                <p class="text-center font-bold">{{ session.tenant.name }}</p>
                <p class="text-center">{{ session.tenant.address }}</p>
                <p class="text-center">{{ session.tenant.phone }}</p>
                <p class="my-2 border-y border-dashed border-black py-1">{{ sale.code }}<br>{{ dt(sale.sold_at) }}</p>
                <p v-if="sale.status === 'void'" class="text-center font-bold">** DIBATALKAN **</p>
                <div v-for="i in sale.items" :key="i.id" class="mb-1">
                    <p>{{ i.name }}</p>
                    <p class="flex justify-between"><span>{{ i.qty }} x {{ rp(i.price) }}<template v-if="i.discount"> (-{{ rp(i.discount) }})</template></span><span>{{ rp(i.total) }}</span></p>
                </div>
                <div class="mt-2 border-t border-dashed border-black pt-1">
                    <p class="flex justify-between"><span>Subtotal</span><span>{{ rp(sale.subtotal) }}</span></p>
                    <p v-if="sale.discount" class="flex justify-between"><span>Diskon</span><span>-{{ rp(sale.discount) }}</span></p>
                    <p v-if="sale.tax" class="flex justify-between"><span>Pajak</span><span>{{ rp(sale.tax) }}</span></p>
                    <p class="flex justify-between font-bold"><span>TOTAL</span><span>{{ rp(sale.total) }}</span></p>
                    <p v-for="p in sale.payments" :key="p.id" class="flex justify-between"><span>{{ methods[p.method] }}</span><span>{{ rp(p.amount) }}</span></p>
                    <p class="flex justify-between"><span>Kembali</span><span>{{ rp(sale.change) }}</span></p>
                </div>
                <p class="mt-2 text-center">{{ session.tenant.receipt_footer }}</p>
                <p class="mt-2 text-center text-[10px]">Powered by DeePOS</p>
            </div>
            <div class="mt-3 flex gap-2">
                <button class="btn flex-1" @click="print">Cetak</button>
                <button class="btn-alt" @click="$emit('close')">Tutup</button>
            </div>
        </div>
    </div>
</template>
