<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { allowedMenus, to, tones } from '../menu';
import Icon from './Icon.vue';

const router = useRouter();
const dialog = ref(null);
const q = ref('');
const at = ref(0);
const found = computed(() => {
    const s = q.value.trim().toLowerCase();
    return allowedMenus().filter((m) => `${m.label} ${m.words}`.toLowerCase().includes(s));
});
watch(q, () => (at.value = 0));

function open() {
    if (dialog.value.open) return;
    q.value = '';
    at.value = 0;
    dialog.value.showModal();
}
function go(m) {
    if (!m) return;
    dialog.value.close();
    router.push(to(m));
}
function move(n) {
    if (!found.value.length) return;
    at.value = (at.value + n + found.value.length) % found.value.length;
    nextTick(() => dialog.value.querySelector('[aria-selected=true]')?.scrollIntoView({ block: 'nearest' }));
}
function shortcut(e) {
    if ((e.ctrlKey || e.metaKey) && !e.altKey && !e.shiftKey && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        open();
    }
}
onMounted(() => addEventListener('keydown', shortcut));
onBeforeUnmount(() => removeEventListener('keydown', shortcut));
defineExpose({ open });
</script>

<template>
    <dialog ref="dialog" aria-label="Cari menu" class="mx-auto mt-[12vh] w-[min(28rem,calc(100vw-2rem))] rounded-2xl p-0 shadow-2xl backdrop:bg-black/40" @click.self="dialog.close()">
        <label class="flex items-center gap-3 border-b border-line px-4 text-sub">
            <Icon name="search" />
            <input v-model="q" autofocus class="w-full py-4 text-ink outline-none" placeholder="Cari menu (mis. stok, struk, laba)" aria-label="Cari menu" @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)" @keydown.enter.prevent="go(found[at])">
        </label>
        <ul class="max-h-80 overflow-y-auto p-2" role="listbox">
            <li v-for="(m, i) in found" :key="m.path" role="option" :aria-selected="i === at" class="flex cursor-pointer items-center gap-3 rounded-xl px-3 py-2 text-sm font-medium" :class="{ 'bg-tint': i === at }" @mousemove="at = i" @click="go(m)">
                <span class="grid size-7 place-items-center rounded-lg" :class="tones[m.tone]"><Icon :name="m.icon" :size="16" /></span>{{ m.label }}
                <span class="ml-auto text-xs text-sub">{{ m.group }}</span>
            </li>
            <li v-if="!found.length" class="p-4 text-center text-sm text-sub">Menu tidak ditemukan.</li>
        </ul>
    </dialog>
</template>
