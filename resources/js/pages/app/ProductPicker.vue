<script setup>
import { ref } from 'vue';
import { api, run } from '../../lib';

const emit = defineEmits(['pick']);
const q = ref('');
const results = ref([]);
let seq = 0;

async function search() {
    const mine = ++seq;
    await run(async () => {
        const res = q.value.trim() ? (await api('products?per_page=8&q=' + encodeURIComponent(q.value))).data : [];
        if (mine === seq) results.value = res;
    });
}
function pick(p) {
    emit('pick', p);
    q.value = '';
    results.value = [];
}
</script>

<template>
    <div>
        <input v-model="q" class="input" placeholder="Cari produk untuk ditambahkan" @input="search" @keydown.enter.prevent>
        <button v-for="p in results" :key="p.id" type="button" class="block w-full border-b border-stone-100 px-3 py-2 text-left text-sm hover:bg-stone-100" @click="pick(p)">{{ p.name }} · stok {{ p.stock }}</button>
    </div>
</template>
