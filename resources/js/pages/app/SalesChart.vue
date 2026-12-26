<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { niceMax, rpShort } from '../../overview';
import { rp } from '../../lib';

const props = defineProps({ data: Object });
const box = ref(null);
const size = ref({ w: 0, h: 0 });
const picked = ref(null);
watch(() => props.data, () => (picked.value = null));

const observer = new ResizeObserver(([e]) => (size.value = { w: e.contentRect.width, h: e.contentRect.height }));
onMounted(() => observer.observe(box.value));
onBeforeUnmount(() => observer.disconnect());

const pad = { l: 48, r: 8, t: 14, b: 30 };
// Dengan pembanding, sisakan ruang di atas titik tertinggi untuk dua label.
const maxY = computed(() => niceMax(Math.max(...props.data.main.map((p) => p[1]), ...(props.data.compare ?? []).map((p) => p[1])) * (props.data.compare ? 1.45 : 1.15)));
const px = (x) => pad.l + ((x - props.data.minX) / (props.data.maxX - props.data.minX)) * (size.value.w - pad.l - pad.r);
const py = (y) => size.value.h - pad.b - (y / maxY.value) * (size.value.h - pad.t - pad.b);
const line = (points) => points.map(([x, y]) => `${px(x)},${py(y)}`).join(' ');

const index = computed(() => picked.value ?? props.data.main.length - 1);
const labels = computed(() => {
    const { data } = props;
    const i = index.value;
    const list = [{ name: data.mainName, value: data.main[i][1], main: true }];
    if (data.compare) list.push({ name: data.compareName, value: data.compare[i][1] });
    return list.sort((a, b) => b.value - a.value);
});
// Label ditumpuk di atas titik tertinggi supaya tidak menutupi garis maupun titik.
const labelStyle = computed(() => {
    const x = px(props.data.main[index.value][0]);
    const shift = x > size.value.w - 90 ? '-100%' : x < pad.l + 80 ? '0%' : '-50%';
    const height = labels.value.length * 27 + (picked.value === null ? 0 : 20);
    return { left: x + 'px', top: Math.max(height, py(labels.value[0].value) - 9) + 'px', transform: `translate(${shift}, -100%)`, alignItems: { '-100%': 'flex-end', '0%': 'flex-start', '-50%': 'center' }[shift] };
});

function pick(e) {
    const x = e.clientX - box.value.getBoundingClientRect().left;
    let best = 0;
    props.data.main.forEach(([v], i) => {
        if (Math.abs(px(v) - x) < Math.abs(px(props.data.main[best][0]) - x)) best = i;
    });
    picked.value = best;
}
const step = (n) => (picked.value = Math.min(props.data.main.length - 1, Math.max(0, index.value + n)));
const spoken = computed(() => `${props.data.xLabel(props.data.main[index.value][0])}: ${labels.value.map((l) => `${l.name} ${rp(l.value)}`).join(', ')}`);
</script>

<template>
    <div
        ref="box" class="relative h-64 touch-pan-y rounded-lg outline-offset-4 outline-white/70 focus-visible:outline-2 xl:h-[400px]" tabindex="0" role="img" :aria-label="'Grafik penjualan, ' + spoken"
        @pointermove="pick" @pointerdown="pick" @pointerleave="picked = null" @blur="picked = null" @keydown.left.prevent="step(-1)" @keydown.right.prevent="step(1)" @keydown.esc="picked = null"
    >
        <template v-if="size.w">
            <svg :width="size.w" :height="size.h" class="absolute inset-0 text-xs font-medium" aria-hidden="true">
                <g v-for="v in [0, maxY / 2, maxY]" :key="v">
                    <line :x1="pad.l" :x2="size.w - pad.r" :y1="py(v)" :y2="py(v)" stroke="#fff" stroke-opacity=".25" />
                    <text :x="pad.l - 7" :y="py(v) + 4" text-anchor="end" fill="#fff" fill-opacity=".9">{{ rpShort(v) }}</text>
                </g>
                <text v-for="[x, t] in data.ticks" :key="x" :x="Math.min(px(x), size.w - 16)" :y="size.h - 8" text-anchor="middle" fill="#fff" fill-opacity=".9">{{ t }}</text>
                <line v-if="picked !== null" :x1="px(data.main[index][0])" :x2="px(data.main[index][0])" :y1="pad.t" :y2="size.h - pad.b" stroke="#fff" stroke-opacity=".4" />
                <polyline v-if="data.compare" :points="line(data.compare)" fill="none" stroke="#a7d8d1" stroke-width="2" stroke-dasharray="6 5" stroke-linejoin="round" />
                <polyline :points="line(data.main)" fill="none" stroke="#fff" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round" />
                <circle v-if="data.compare" :cx="px(data.compare[index][0])" :cy="py(data.compare[index][1])" r="4" fill="#a7d8d1" stroke="#00695c" stroke-width="2" />
                <circle :cx="px(data.main[index][0])" :cy="py(data.main[index][1])" r="5" fill="#fff" stroke="#00695c" stroke-width="2" />
            </svg>
            <div class="pointer-events-none absolute flex flex-col gap-1 text-[12.5px] font-bold whitespace-nowrap" :style="labelStyle" aria-hidden="true">
                <span v-if="picked !== null" class="h-4 leading-4 font-medium">{{ data.xLabel(data.main[index][0]) }}</span>
                <span v-for="l in labels" :key="l.name" class="h-[23px] rounded-md px-2 leading-[23px]" :class="l.main ? 'bg-white text-brand-dark' : 'bg-[#003f38] text-white'">{{ l.name }} {{ rpShort(l.value) }}</span>
            </div>
        </template>
    </div>
</template>
