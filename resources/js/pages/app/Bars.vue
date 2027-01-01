<script setup>
import { computed, ref, watch } from 'vue';
import { rp } from '../../lib';
import { rpShort } from '../../overview';

/** items: [{ key, label, name, value }]. Batang `start` disorot; arahkan, ketuk, atau fokus ke batang lain untuk melihat nilainya. */
const props = defineProps({ items: Array, start: Number });
const picked = ref(null);
watch(() => props.items, () => (picked.value = null));
const active = computed(() => picked.value ?? props.start);
const max = computed(() => Math.max(1, ...props.items.map((i) => i.value)));
</script>

<template>
    <div class="flex" @pointerleave="picked = null">
        <button v-for="(b, i) in items" :key="b.key" type="button" class="min-w-0 flex-1 cursor-default rounded-lg outline-offset-1 outline-brand focus-visible:outline-2" :aria-label="`${b.name}, ${rp(b.value)}`" @pointerenter="picked = i" @focus="picked = i" @blur="picked = null" @click="picked = i">
            <span class="flex h-36 flex-col items-center justify-end">
                <span v-if="i === active" class="mb-1 text-xs font-bold whitespace-nowrap">{{ rpShort(b.value) }}</span>
                <span class="w-[min(24px,80%)] rounded-t" :class="b.value ? (i === active ? 'bg-brand' : 'bg-[#8cc5bd]') : 'bg-stone-300'" :style="{ height: b.value ? Math.max(4, (b.value / max) * 112) + 'px' : '2px' }"></span>
            </span>
            <span class="mt-2 block text-xs leading-tight whitespace-pre-line" :class="i === active ? 'font-bold' : 'text-sub'">{{ b.label }}</span>
        </button>
    </div>
</template>
