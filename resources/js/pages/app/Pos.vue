<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { api, run, rp, uuid, methods, session, config } from '../../lib';
import Receipt from './Receipt.vue';

const products = ref([]);
const customers = ref([]);
const held = ref([]);
const search = ref('');
const cart = ref([]);
const discount = ref(0);
const customerId = ref(null);
const active = config.payments; // metode bayar yang sedang diaktifkan
const payments = ref([{ method: active[0], amount: 0 }]);
const receipt = ref(null);
const busy = ref(false);
let requestId = uuid();

// Perubahan keranjang = transaksi baru; kirim ulang tanpa perubahan memakai id yang sama.
watch([cart, discount, customerId, payments], () => (requestId = uuid()), { deep: true });

const load = () => run(async () => {
    let page = 1, last = 1, all = [];
    do {
        const res = await api(`products?per_page=500&page=${page}`);
        all = all.concat(res.data);
        last = res.last_page;
    } while (page++ < last);
    products.value = all;
    customers.value = await api('customers');
    held.value = await api('held-sales');
});
onMounted(load);

const shown = computed(() => {
    const q = search.value.toLowerCase();
    return products.value.filter((p) => !q || p.name.toLowerCase().includes(q) || p.sku?.toLowerCase() === q || p.barcode === q).slice(0, 60);
});

function add(p) {
    const line = cart.value.find((l) => l.product_id === p.id);
    if (line) line.qty++;
    else cart.value.push({ product_id: p.id, name: p.name, price: p.sell_price, qty: 1, discount: 0 });
}

// Scanner barcode mengetik kode lalu Enter.
function scan() {
    const code = search.value.trim();
    const p = products.value.find((x) => x.barcode === code || x.sku === code) ?? (shown.value.length === 1 ? shown.value[0] : null);
    if (p) {
        add(p);
        search.value = '';
    }
}

const num = (v) => Math.max(0, Math.round(Number(v) || 0));
const subtotal = computed(() => cart.value.reduce((s, l) => s + l.price * num(l.qty) - Math.min(num(l.discount), l.price * num(l.qty)), 0));
const orderDiscount = computed(() => Math.min(num(discount.value), subtotal.value));
const tax = computed(() => Math.floor(((subtotal.value - orderDiscount.value) * Math.round(session.tenant.tax_percent * 100) + 5000) / 10000));
const total = computed(() => subtotal.value - orderDiscount.value + tax.value);
const paid = computed(() => payments.value.reduce((s, p) => s + num(p.amount), 0));

function reset() {
    cart.value = [];
    discount.value = 0;
    customerId.value = null;
    payments.value = [{ method: active[0], amount: 0 }];
}

async function pay() {
    busy.value = true;
    await run(async () => {
        receipt.value = await api('sales', {
            method: 'POST',
            body: {
                client_uuid: requestId,
                customer_id: customerId.value,
                discount: orderDiscount.value,
                items: cart.value.map((l) => ({ product_id: l.product_id, qty: num(l.qty), discount: num(l.discount) })),
                payments: payments.value.map((p) => ({ method: p.method, amount: num(p.amount) })),
            },
        });
        reset();
    });
    busy.value = false;
    if (receipt.value) load();
}

async function hold() {
    const label = prompt('Nama untuk transaksi ditahan', 'Meja 1');
    if (!label) return;
    await run(async () => {
        await api('held-sales', { method: 'POST', body: { label, payload: { items: cart.value, discount: discount.value, customer_id: customerId.value } } });
        reset();
        held.value = await api('held-sales');
    }, 'Transaksi ditahan.');
}

async function resume(h) {
    if (cart.value.length && !confirm('Ganti keranjang saat ini?')) return;
    await run(async () => {
        await api('held-sales/' + h.id, { method: 'DELETE' });
        // Harga diambil ulang dari katalog terbaru.
        cart.value = h.payload.items.map((l) => ({ ...l, price: products.value.find((p) => p.id === l.product_id)?.sell_price ?? l.price }));
        discount.value = h.payload.discount;
        customerId.value = h.payload.customer_id;
        held.value = await api('held-sales');
    });
}
</script>

<template>
    <div class="grid gap-4 lg:grid-cols-[1fr_24rem]">
        <section>
            <input v-model="search" class="input mb-3" placeholder="Cari nama, SKU, atau scan barcode lalu Enter" autofocus @keydown.enter="scan">
            <div v-if="held.length" class="mb-3 flex flex-wrap gap-2">
                <button v-for="h in held" :key="h.id" class="btn-alt" @click="resume(h)">Lanjutkan: {{ h.label }}</button>
            </div>
            <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 xl:grid-cols-4">
                <button v-for="p in shown" :key="p.id" class="card cursor-pointer text-left hover:border-emerald-600" @click="add(p)">
                    <p class="text-sm font-semibold">{{ p.name }}</p>
                    <p class="text-emerald-700">{{ rp(p.sell_price) }}</p>
                    <p class="text-xs" :class="p.stock <= p.min_stock ? 'text-red-600' : 'text-stone-400'">Stok {{ p.stock }}</p>
                </button>
            </div>
            <p v-if="!products.length" class="text-sm text-stone-500">Belum ada produk. Tambahkan di menu Produk.</p>
        </section>

        <section class="card h-fit space-y-3">
            <p v-if="!cart.length" class="py-6 text-center text-sm text-stone-400">Keranjang kosong</p>
            <div v-for="(l, i) in cart" :key="l.product_id" class="border-b border-stone-100 pb-2">
                <div class="flex justify-between text-sm font-medium"><span>{{ l.name }}</span><button class="link-red" @click="cart.splice(i, 1)">Hapus</button></div>
                <div class="mt-1 flex items-center gap-2 text-sm">
                    <input v-model.number="l.qty" type="number" min="1" class="input w-20!" aria-label="Jumlah">
                    <input v-model.number="l.discount" type="number" min="0" class="input w-28!" aria-label="Diskon item" placeholder="Diskon">
                    <span class="ml-auto">{{ rp(Math.max(0, l.price * num(l.qty) - num(l.discount))) }}</span>
                </div>
            </div>
            <select v-model="customerId" class="input"><option :value="null">Pelanggan umum</option><option v-for="c in customers" :key="c.id" :value="c.id">{{ c.name }}</option></select>
            <label class="flex items-center justify-between gap-2 text-sm">Diskon (Rp)<input v-model.number="discount" type="number" min="0" class="input w-32!"></label>
            <p class="flex justify-between text-sm"><span>Pajak {{ session.tenant.tax_percent }}%</span><span>{{ rp(tax) }}</span></p>
            <p class="flex justify-between text-2xl font-extrabold"><span>Total</span><span>{{ rp(total) }}</span></p>
            <div v-for="(p, i) in payments" :key="i" class="flex gap-2">
                <span v-if="active.length === 1" class="w-32 shrink-0 self-center text-sm font-medium">{{ methods[p.method] }}</span>
                <select v-else v-model="p.method" class="input w-32!"><option v-for="key in active" :key="key" :value="key">{{ methods[key] }}</option></select>
                <input v-model.number="p.amount" type="number" min="0" class="input" aria-label="Nominal bayar">
                <button v-if="i > 0" class="link-red" @click="payments.splice(i, 1)">×</button>
            </div>
            <div class="flex justify-between">
                <button class="link" @click="payments[payments.length - 1].amount = Math.max(0, total - (paid - num(payments[payments.length - 1].amount)))">Uang pas</button>
                <button v-if="active.length > 1 && payments.length < 5" class="link" @click="payments.push({ method: active[1], amount: 0 })">+ Bayar campur</button>
            </div>
            <p class="flex justify-between text-sm"><span>Kembalian</span><span class="font-bold">{{ rp(Math.max(0, paid - total)) }}</span></p>
            <div class="flex gap-2">
                <button class="btn-alt" :disabled="!cart.length" @click="hold">Tahan</button>
                <button class="btn flex-1" :disabled="busy || !cart.length || paid < total" @click="pay">Bayar</button>
            </div>
        </section>
    </div>
    <Receipt v-if="receipt" :sale="receipt" @close="receipt = null" />
</template>
