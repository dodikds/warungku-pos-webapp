<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { api, isStaff, rp, session } from '../../lib';
import { chartData, clock, dayCount, dayName, fullDate, iso, parse, rangeText, resolve, shortDate, shortDay, two } from '../../overview';
import { prefs } from '../../prefs';
import Icon from '../Icon.vue';
import SalesChart from './SalesChart.vue';
import Bars from './Bars.vue';

const period = ref({ kind: 'today' });
const view = ref(null); // { data, period, from, to, at }: selalu satu paket supaya judul & angka tidak pernah beda periode
const error = ref('');
const busy = ref(false);
const now = ref(new Date());
const table = ref(false);
const showProfit = ref(false);
const showUnpaid = ref(false);
const showExpenses = ref(false);
const modeOpen = ref(false);
const datesOpen = ref(false);
const dates = ref({ from: '', to: '' });
const dateError = ref('');

let request = 0;
async function load() {
    const id = ++request;
    const at = new Date();
    const p = period.value;
    const [from, to] = resolve(p, at);
    now.value = at;
    busy.value = true;
    try {
        const data = await api(`dashboard/overview?from=${iso(from)}&to=${iso(to)}`);
        if (id !== request) return;
        view.value = { data, period: p, from, to, at };
        error.value = '';
    } catch (e) {
        if (id === request) error.value = e.message;
    } finally {
        if (id === request) busy.value = false;
    }
}

// Angka "sampai jam sekarang" diperbarui tiap menit selama tab terlihat.
let timer;
const refresh = () => document.visibilityState === 'visible' && load();
onMounted(() => {
    load();
    timer = setInterval(refresh, 60000);
    document.addEventListener('visibilitychange', refresh);
});
onBeforeUnmount(() => {
    request++;
    clearInterval(timer);
    document.removeEventListener('visibilitychange', refresh);
});

function choose(kind) {
    period.value = { kind };
    datesOpen.value = false;
    load();
}
function openDates() {
    modeOpen.value = false;
    datesOpen.value = !datesOpen.value;
    dateError.value = '';
    const [from, to] = resolve(period.value, new Date());
    dates.value = { from: iso(from), to: iso(to) };
}
function applyDates() {
    const { from, to } = dates.value;
    dateError.value = from > to ? 'Tanggal awal harus sebelum tanggal akhir.' : dayCount(parse(from), parse(to)) > 366 ? 'Rentang tanggal maksimal 366 hari.' : '';
    if (dateError.value) return;
    period.value = { kind: 'custom', from, to };
    datesOpen.value = false;
    load();
}
const modes = [[true, 'Corporate (Lengkap)', 'Semua menu ditampilkan.'], [false, 'Warung (Ringkas)', 'Hanya menu yang dipakai sehari-hari.']];

const capital = (s) => s[0].toUpperCase() + s.slice(1);
const average = (s) => (s.count ? Math.round(s.total / s.count) : 0);
const compare = (a, b, versus, format = String) => (a === b ? `sama dengan ${versus}` : `${a > b ? 'naik' : 'turun'} ${format(Math.abs(a - b))} dari ${versus}`);

const o = computed(() => {
    const v = view.value;
    if (!v) return null;
    const { current: c, previous: p, last_week: week, unpaid } = v.data;
    const single = iso(v.from) === iso(v.to);
    const isToday = single && iso(v.from) === iso(v.at);
    const name = { today: 'hari ini', week: '7 hari terakhir', month: 'bulan ini' }[v.period.kind] ?? (isToday ? 'hari ini' : rangeText(v.from, v.to));
    const versus = isToday ? 'kemarin' : single ? 'hari sebelumnya' : 'periode sebelumnya';
    const hour = isToday ? ' di jam yang sama' : '';
    const against = (before, label) => {
        if (!before.total) return `${label} belum ada penjualan${hour}`;
        const diff = c.total - before.total;
        if (!diff) return `sama dengan ${label}${hour}`;
        return `${diff > 0 ? 'naik' : 'turun'} ${rp(Math.abs(diff))} (${Math.round((Math.abs(diff) / before.total) * 100)}%) dari ${label}${hour}`;
    };
    const versusLines = [against(p, versus)];
    if (week) versusLines.push(against(week, `${dayName(v.from)} ${isToday ? 'lalu' : 'sebelumnya'}`));
    const money = (a, b) => (a === null ? 'Hanya untuk pemilik dan admin' : capital(compare(a, b, versus, rp)));
    const range = { from: iso(v.from), to: iso(v.to) };
    return {
        ...v, name, isToday, versusLines, range,
        chart: chartData({ data: v.data, single, isToday, at: v.at }),
        cells: [
            ['Transaksi', c.count, compare(c.count, p.count, versus)],
            ['Produk terjual', `${c.qty} pcs`, `dari ${c.products} jenis produk`],
            ['Rata-rata per transaksi', rp(average(c)), compare(average(c), average(p), versus, rp)],
            ['Belum dibayar', rp(unpaid.total), unpaid.count ? `${unpaid.count} nota ditahan` : 'tidak ada nota'],
        ],
        money: {
            in: [c.cash_in, money(c.cash_in, p.cash_in)],
            out: [c.expenses, money(c.expenses, p.expenses)],
            profit: [c.profit, money(c.profit, p.profit)],
            unpaid: [unpaid.total, `${unpaid.count} nota menunggu`],
        },
        tasks: [
            { name: 'Antrian belum bayar', count: unpaid.count, text: `${unpaid.count} nota ditahan, lanjutkan di Kasir`, to: '/app/kasir' },
            { name: 'Cek stok', count: v.data.low_stock, text: `${v.data.low_stock} produk stoknya menipis`, to: isStaff() ? '/app/stok' : null },
        ],
        week: {
            text: rangeText(parse(v.data.week[0].date), parse(v.data.week[6].date)),
            query: { from: v.data.week[0].date, to: v.data.week[6].date },
            bars: v.data.week.map((d) => {
                const date = parse(d.date);
                return { key: d.date, value: d.total, name: fullDate(date), label: `${d.date === iso(v.at) ? 'Hari ini' : shortDay(date)}\n${shortDate(date)}` };
            }),
        },
        hours: busyHours(v.data.hourly),
    };
});
const open = computed(() => (o.value?.tasks ?? []).filter((t) => t.count > 0));
const done = computed(() => (o.value?.tasks ?? []).filter((t) => !t.count));

/** Dari jam pertama sampai jam terakhir yang ada penjualan. */
function busyHours(hours) {
    const first = hours.findIndex((v) => v > 0);
    if (first < 0) return null;
    const last = hours.findLastIndex((v) => v > 0);
    const peak = hours.indexOf(Math.max(...hours));
    const every = last - first < 12 ? 1 : 3;
    return {
        peak, start: peak - first,
        bars: hours.slice(first, last + 1).map((value, i) => ({ key: first + i, value, name: `Pukul ${two(first + i)}.00`, label: i % every ? '\u00a0' : two(first + i) })),
    };
}
</script>

<template>
    <Teleport defer to="#page-header">
        <header class="flex flex-wrap items-center gap-x-8 gap-y-3 border-b border-line bg-white px-4 py-3 md:px-7">
            <div>
                <h1 class="text-xl leading-tight font-bold">Beranda</h1>
                <p class="text-[13px] text-sub">{{ fullDate(now) }}</p>
                <div class="relative flex items-center gap-1.5 text-sm">
                    <Icon name="building" :size="16" class="text-brand" />
                    <span>Mode <strong>{{ prefs.full ? 'Corporate' : 'Warung' }}</strong> {{ prefs.full ? '(Lengkap)' : '(Ringkas)' }}</span>
                    <button class="ml-2 cursor-pointer font-semibold text-sub underline underline-offset-4" :aria-expanded="modeOpen" @click="modeOpen = !modeOpen; datesOpen = false">Ganti</button>
                    <div v-if="modeOpen" class="absolute top-full left-0 z-20 mt-2 w-72 rounded-xl border border-line bg-white p-1.5 shadow-xl">
                        <button v-for="[full, title, text] in modes" :key="title" class="flex w-full cursor-pointer items-center gap-2 rounded-lg px-3 py-2 text-left hover:bg-canvas" :aria-pressed="prefs.full === full" @click="prefs.full = full; modeOpen = false">
                            <span class="flex-1"><strong class="block">{{ title }}</strong><span class="text-xs text-sub">{{ text }}</span></span><Icon v-if="prefs.full === full" name="check" class="text-brand" />
                        </button>
                    </div>
                </div>
            </div>
            <div class="relative max-w-full">
                <div class="flex overflow-x-auto rounded-xl bg-canvas p-0.5 text-sm font-semibold whitespace-nowrap text-sub" role="group" aria-label="Periode">
                    <button class="period" :class="{ 'period-on': period.kind === 'custom' }" :aria-pressed="period.kind === 'custom'" :aria-expanded="datesOpen" @click="openDates"><Icon name="calendar" :size="14" />Pilih Tanggal</button>
                    <button v-for="[k, l] in [['today', 'Hari Ini'], ['week', '7 Hari'], ['month', 'Bulan Ini']]" :key="k" class="period" :class="{ 'period-on': period.kind === k }" :aria-pressed="period.kind === k" @click="choose(k)">{{ l }}</button>
                </div>
                <form v-if="datesOpen" class="absolute top-full left-0 z-20 mt-2 w-72 space-y-3 rounded-xl border border-line bg-white p-4 text-sm shadow-xl" @submit.prevent="applyDates">
                    <label class="block">Dari tanggal<input v-model="dates.from" type="date" class="input" :max="iso(now)" required></label>
                    <label class="block">Sampai tanggal<input v-model="dates.to" type="date" class="input" :max="iso(now)" required></label>
                    <p v-if="dateError" class="text-red-700" role="alert">{{ dateError }}</p>
                    <div class="flex justify-end gap-2"><button type="button" class="btn-alt" @click="datesOpen = false">Batal</button><button class="btn">Terapkan</button></div>
                </form>
            </div>
        </header>
    </Teleport>

    <p v-if="error" class="mb-3 rounded-lg bg-red-50 p-3 text-sm text-red-700" role="alert">Ringkasan gagal dimuat. {{ error }} <button class="cursor-pointer font-bold underline" @click="load">Coba lagi</button></p>
    <div v-if="!o && !error" class="panel grid h-72 place-items-center text-sm text-sub">Memuat ringkasan...</div>

    <div v-if="o" class="space-y-5 transition-opacity" :class="{ 'opacity-60': busy && o.period !== period }" :aria-busy="busy">
        <section class="grid gap-x-10 gap-y-8 rounded-3xl bg-linear-to-tr from-brand-dark via-[#00695c] to-[#0b8a7d] p-5 text-white shadow-lg md:p-8 xl:grid-cols-[360px_1fr]">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-3">
                    <h2 class="text-sm font-semibold text-white/90">Penjualan {{ o.name }}<template v-if="o.isToday">, sampai {{ clock(o.at) }}</template></h2>
                    <!-- Kasir "buka" selama langganan aktif, karena hanya saat itu transaksi bisa disimpan. -->
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-white/20 px-2.5 py-0.5 text-xs font-bold"><span class="size-1.5 rounded-full" :class="session.tenant?.is_active ? 'bg-green-300' : 'bg-red-300'"></span>{{ session.tenant?.is_active ? 'Buka' : 'Tutup' }}</span>
                </div>
                <p class="mt-2 text-4xl font-extrabold break-words md:text-[44px] md:leading-tight">{{ rp(o.data.current.total) }}</p>
                <p v-for="t in o.versusLines" :key="t" class="mt-2.5 text-sm font-medium">{{ t }}</p>
                <dl class="mt-6 grid grid-cols-2 gap-px overflow-hidden rounded-2xl bg-white/15">
                    <div v-for="[label, value, note] in o.cells" :key="label" class="min-w-0 bg-[#00524a] p-4">
                        <dt class="text-[13px] font-medium text-white/85">{{ label }}</dt>
                        <dd class="text-lg font-extrabold break-words">{{ value }}</dd>
                        <dd class="text-[13px] font-semibold text-white/85">{{ note }}</dd>
                    </div>
                </dl>
                <div class="mt-6 flex flex-wrap gap-3 text-sm font-bold">
                    <RouterLink to="/app/kasir" class="inline-flex h-11 items-center gap-2 rounded-xl bg-white px-5 text-brand-dark hover:bg-tint"><Icon name="scan" />Buka Kasir</RouterLink>
                    <RouterLink :to="{ path: '/app/transaksi', query: o.range }" class="inline-flex h-11 items-center rounded-xl border border-white/60 px-5 hover:bg-white/10">Lihat Penjualan</RouterLink>
                </div>
            </div>
            <div class="flex min-w-0 flex-col">
                <div class="mb-4 flex flex-wrap items-center gap-x-4 gap-y-1 text-[13px] font-semibold">
                    <span class="flex items-center gap-1.5"><span class="h-1 w-4 rounded bg-white"></span>{{ o.chart.mainName }}</span>
                    <span v-if="o.chart.compare" class="flex items-center gap-1.5"><span class="w-4 border-t-2 border-dashed border-[#a7d8d1]"></span>{{ o.chart.compareName }}</span>
                    <button class="ml-auto cursor-pointer text-sm font-bold underline underline-offset-4" @click="table = !table">{{ table ? 'Lihat grafik' : 'Lihat tabel' }}</button>
                </div>
                <div v-if="table" class="max-h-[400px] overflow-y-auto text-[13px]">
                    <table class="w-full text-right">
                        <thead><tr class="border-b border-white/20"><th class="py-2 text-left">{{ o.chart.compare ? 'Jam' : 'Tanggal' }}</th><th class="py-2">{{ o.chart.mainName }}</th><th v-if="o.chart.compare" class="py-2">{{ o.chart.compareName }}</th></tr></thead>
                        <tbody>
                            <!-- Titik pertama grafik kumulatif selalu 0, jadi tidak perlu ditampilkan. -->
                            <template v-for="([x, y], i) in o.chart.main" :key="x">
                                <tr v-if="i || !o.chart.compare" class="border-b border-white/15"><td class="py-2 text-left">{{ o.chart.xLabel(x) }}</td><td class="py-2">{{ rp(y) }}</td><td v-if="o.chart.compare" class="py-2">{{ rp(o.chart.compare[i][1]) }}</td></tr>
                            </template>
                        </tbody>
                    </table>
                </div>
                <SalesChart v-else :data="o.chart" />
            </div>
        </section>

        <section class="overflow-hidden rounded-2xl border border-line bg-white shadow-sm" aria-label="Ringkasan uang">
            <div class="grid gap-px bg-line sm:grid-cols-2 xl:grid-cols-4">
                <div class="money"><p><span class="bg-tint text-brand"><Icon name="wallet" /></span>Uang masuk</p><strong>{{ rp(o.money.in[0]) }}</strong><small>{{ o.money.in[1] }}</small></div>
                <div class="money"><p><span class="bg-red-100 text-red-700"><Icon name="upload" /></span>Pengeluaran</p><strong>{{ o.money.out[0] === null ? '-' : rp(o.money.out[0]) }}</strong><small>{{ o.money.out[1] }}</small></div>
                <div class="money">
                    <p><span class="bg-tint text-brand"><Icon name="trend" /></span>Potensi keuntungan<button v-if="o.money.profit[0] !== null" :aria-label="(showProfit ? 'Sembunyikan' : 'Tampilkan') + ' potensi keuntungan'" @click="showProfit = !showProfit"><Icon :name="showProfit ? 'eyeoff' : 'eye'" /></button></p>
                    <strong>{{ o.money.profit[0] === null ? '-' : showProfit ? rp(o.money.profit[0]).replace('Rp-', '-Rp') : 'Rp••••' }}</strong><small>{{ o.money.profit[0] === null || showProfit ? o.money.profit[1] : 'Klik mata untuk melihat' }}</small>
                </div>
                <div class="money">
                    <p><span class="bg-amber-100 text-amber-800"><Icon name="clock" /></span>Belum bayar<button :aria-label="(showUnpaid ? 'Sembunyikan' : 'Tampilkan') + ' belum bayar'" @click="showUnpaid = !showUnpaid"><Icon :name="showUnpaid ? 'eyeoff' : 'eye'" /></button></p>
                    <strong>{{ showUnpaid ? rp(o.money.unpaid[0]) : 'Rp••••' }}</strong><small>{{ o.money.unpaid[1] }}</small>
                </div>
            </div>
            <div v-if="o.data.expenses" class="border-t border-line px-5 py-3">
                <button class="cursor-pointer text-sm font-bold text-brand" :aria-expanded="showExpenses" @click="showExpenses = !showExpenses">{{ showExpenses ? 'Tutup rincian biaya' : `Rincian biaya ${o.name}` }}</button>
                <div v-if="showExpenses" class="mt-2 overflow-x-auto">
                    <table v-if="o.data.expenses.length" class="tbl"><tbody><tr v-for="e in o.data.expenses" :key="e.code"><td>{{ e.code }}</td><td>{{ e.supplier ?? 'Tanpa supplier' }}</td><td>{{ e.note }}</td><td class="text-right font-semibold">{{ rp(e.total) }}</td></tr></tbody></table>
                    <p v-else class="text-sm text-sub">Belum ada pembelian stok pada periode ini.</p>
                    <p v-if="o.data.expenses.length === 50" class="mt-2 text-xs text-sub">Hanya 50 pembelian terbaru yang ditampilkan.</p>
                </div>
            </div>
        </section>

        <div class="grid gap-5 lg:grid-cols-2">
            <section class="panel">
                <h2 class="flex items-center gap-2 text-[17px] font-bold">Perlu dibereskan<span class="rounded-full bg-amber-100 px-2 text-xs text-amber-900">{{ open.length }}</span></h2>
                <div class="my-3 divide-y divide-line border-y border-line text-sm">
                    <p v-if="!open.length" class="py-3.5 text-sub"><strong class="text-ink">Semua beres.</strong> Tidak ada yang menunggu saat ini.</p>
                    <component :is="t.to ? 'RouterLink' : 'div'" v-for="t in open" :key="t.name" :to="t.to" class="flex items-center gap-2 py-3" :class="{ 'hover:text-brand': t.to }"><Icon name="alert" class="text-amber-800" /><span class="flex-1">{{ t.text }}</span><Icon v-if="t.to" name="right" :size="16" /></component>
                </div>
                <p v-if="done.length" class="flex flex-wrap items-center gap-2 text-sm text-sub">Sudah beres:<span v-for="t in done" :key="t.name" class="inline-flex items-center gap-1 rounded-full bg-green-50 px-2.5 py-0.5 font-semibold text-green-800"><Icon name="check" :size="13" />{{ t.name }}</span></p>
            </section>
            <section class="panel">
                <div class="flex justify-between"><h2 class="text-[17px] font-bold">Penjualan 7 hari</h2><RouterLink :to="{ path: '/app/transaksi', query: o.week.query }" class="panel-link">Detail</RouterLink></div>
                <p class="mb-2 text-[13px] text-sub">{{ o.week.text }}</p>
                <Bars :items="o.week.bars" :start="6" />
            </section>
            <section class="panel">
                <div class="flex justify-between"><h2 class="text-[17px] font-bold">Produk terlaku</h2><RouterLink v-if="isStaff()" :to="{ path: '/app/laporan', query: o.range }" class="panel-link">Detail</RouterLink></div>
                <p class="mb-3 text-[13px] text-sub">{{ capital(o.name) }}, menurut jumlah terjual</p>
                <ol v-if="o.data.best.length" class="divide-y divide-line border-t border-line text-sm"><li v-for="(b, i) in o.data.best" :key="i" class="flex gap-3 py-2.5"><span class="w-4 text-sub">{{ i + 1 }}</span><span class="min-w-0 flex-1 truncate font-semibold">{{ b.name }}</span><span class="text-sub">{{ b.qty }} pcs · {{ rp(b.total) }}</span></li></ol>
                <p v-else class="border-t border-line pt-4 text-sm text-sub">Belum ada produk terjual {{ o.name }}.</p>
            </section>
            <section class="panel">
                <h2 class="text-[17px] font-bold">Jam ramai {{ o.name }}</h2>
                <p class="mb-2 text-[13px] text-sub">{{ o.hours ? `Penjualan terbesar pukul ${two(o.hours.peak)}.00 sampai ${two(o.hours.peak + 1)}.00` : `Belum ada penjualan ${o.name}` }}</p>
                <Bars v-if="o.hours" :items="o.hours.bars" :start="o.hours.start" />
            </section>
        </div>
    </div>
</template>

<style scoped>
@reference '../../../css/app.css';
.period { @apply flex h-9 shrink-0 cursor-pointer items-center gap-1.5 rounded-[10px] px-3 hover:text-ink; }
.period-on { @apply bg-brand text-white hover:text-white; }
.money { @apply bg-white p-5; }
.money p { @apply flex items-center gap-2.5 text-sm font-medium text-sub; }
.money p > span { @apply grid size-9 place-items-center rounded-lg; }
.money p > button { @apply ml-auto cursor-pointer rounded p-1 text-ink; }
.money strong { @apply mt-2 block text-xl font-bold break-words; }
.money small { @apply block text-[13px] font-semibold text-sub; }
</style>
