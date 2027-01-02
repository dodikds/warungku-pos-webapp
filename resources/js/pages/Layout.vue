<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { api, config, session, setSession, dt } from '../lib';
import { allowedMenus, to, tones } from '../menu';
import { loadPrefs, prefs, toggle } from '../prefs';
import Icon from './Icon.vue';
import MenuSearch from './MenuSearch.vue';

const router = useRouter();
const route = useRoute();
const open = ref(false);
const outletOpen = ref(false);
const search = ref(null);
const roles = { owner: 'Pemilik', admin: 'Admin', cashier: 'Kasir' };
watch(() => route.path, () => (open.value = outletOpen.value = false));
loadPrefs(session.user.id);

// Laci di ponsel selalu tampil lengkap; ciut hanya berlaku di layar lebar.
const slim = computed(() => prefs.collapsed && !open.value);
const groups = computed(() => {
    const allowed = allowedMenus();
    const shown = allowed.filter((m) => prefs.full || m.basic);
    const pinned = prefs.pins.map((p) => allowed.find((m) => m.path === p)).filter(Boolean);
    return [
        { name: 'Pinned Menu', items: pinned },
        ...['Menu Utama', 'Jualan', 'Barang', 'Toko', 'Akun'].map((name) => ({ name, fold: name !== 'Menu Utama', items: shown.filter((m) => m.group === name) })),
    ].filter((g) => g.items.length);
});
const unfolded = (g) => slim.value || !g.fold || !prefs.closed.includes(g.name);

async function logout() {
    await api('logout', { method: 'POST' }).catch(() => {});
    setSession(null);
    router.push('/masuk');
}
</script>

<template>
    <div class="app-shell min-h-screen bg-canvas text-ink md:flex">
        <div class="flex items-center justify-between border-b border-line bg-white px-4 py-3 md:hidden print:hidden">
            <RouterLink to="/app" class="logo"><Icon name="store" />{{ config.brand }}</RouterLink>
            <button class="icon-btn" aria-label="Buka menu" :aria-expanded="open" @click="open = true"><Icon name="menu" :size="20" /></button>
        </div>
        <div v-if="open" class="fixed inset-0 z-30 bg-black/40 md:hidden" @click="open = false"></div>

        <aside
            class="fixed inset-y-0 left-0 z-40 flex h-dvh w-[232px] shrink-0 flex-col border-r border-line bg-white p-3 md:sticky md:top-0 md:z-20 print:hidden"
            :class="[open ? 'flex' : 'max-md:hidden', slim ? 'md:w-[68px]' : '']"
        >
            <div class="mb-2 flex items-center justify-between border-b border-line pt-2 pb-4">
                <RouterLink to="/app" class="logo" :class="{ 'px-2!': slim }" :aria-label="config.brand"><Icon name="store" /><span v-if="!slim">{{ config.brand }}</span></RouterLink>
                <button class="icon-btn md:hidden" aria-label="Tutup menu" @click="open = false"><Icon name="close" /></button>
            </div>

            <div class="flex gap-1.5" :class="{ 'flex-col': slim }">
                <button class="icon-btn max-md:hidden" :aria-label="slim ? 'Lebarkan menu' : 'Ciutkan menu'" :title="slim ? 'Lebarkan menu' : 'Ciutkan menu'" :aria-expanded="!slim" @click="prefs.collapsed = !prefs.collapsed; outletOpen = false"><Icon name="panel" :class="{ 'rotate-180': slim }" /></button>
                <button v-if="slim" class="icon-btn" aria-label="Cari menu" title="Cari menu (Ctrl K)" @click="search.open()"><Icon name="search" /></button>
                <button v-else class="flex h-10 min-w-0 flex-1 cursor-pointer items-center gap-2 rounded-xl border border-stone-300 px-3 text-sm whitespace-nowrap text-sub hover:bg-canvas" @click="search.open()">
                    <Icon name="search" :size="15" />Cari menu<kbd class="ml-auto rounded border border-line bg-canvas px-1.5 py-0.5 font-sans text-[11px] text-brand">Ctrl K</kbd>
                </button>
            </div>

            <div class="relative mt-3">
                <button class="flex w-full cursor-pointer items-center gap-2.5 rounded-xl border border-line bg-linear-to-r from-tint to-white text-left" :class="slim ? 'justify-center p-1' : 'p-2.5'" :aria-expanded="outletOpen" :title="session.tenant?.name" aria-label="Outlet aktif" @click="outletOpen = !outletOpen">
                    <span class="grid size-8.5 shrink-0 place-items-center rounded-lg bg-brand text-white"><Icon name="store" /></span>
                    <template v-if="!slim">
                        <span class="min-w-0 flex-1 leading-tight"><span class="block text-xs text-sub">Outlet aktif</span><span class="block truncate text-sm font-bold">{{ session.tenant?.name ?? '-' }}</span></span>
                        <Icon name="down" :size="14" class="text-brand" />
                    </template>
                </button>
                <div v-if="outletOpen" class="absolute top-full left-0 z-10 mt-1 w-[206px] rounded-xl border border-line bg-white p-3 text-sm shadow-lg">
                    <p class="flex items-center gap-2 font-semibold"><span class="min-w-0 flex-1 truncate">{{ session.tenant?.name ?? '-' }}</span><Icon name="check" :size="16" class="text-brand" /></p>
                    <p class="mt-1 text-xs text-sub">Akun ini terhubung ke satu outlet.</p>
                    <RouterLink v-if="session.user?.role === 'owner'" to="/app/pengaturan" class="mt-2 inline-block text-xs font-bold text-brand underline" @click="outletOpen = false">Ubah data outlet</RouterLink>
                </div>
            </div>

            <nav class="-mr-2 mt-2 min-h-0 flex-1 overflow-y-auto pr-2" aria-label="Menu aplikasi">
                <section v-for="g in groups" :key="g.name" class="pt-3">
                    <template v-if="!slim">
                        <button v-if="g.fold" class="group-title w-full cursor-pointer" :aria-expanded="unfolded(g)" @click="toggle(prefs.closed, g.name)">{{ g.name }}<Icon name="down" :size="14" :class="{ '-rotate-90': !unfolded(g) }" /></button>
                        <h2 v-else class="group-title">{{ g.name }}</h2>
                    </template>
                    <hr v-else class="mb-2 border-line">
                    <div v-for="m in unfolded(g) ? g.items : []" :key="m.path" class="group relative">
                        <RouterLink :to="to(m)" class="nav-item" :class="{ 'justify-center px-0!': slim }" exact-active-class="nav-on" :title="slim ? m.label : null" :aria-label="m.label">
                            <span class="nav-icon grid size-7 shrink-0 place-items-center rounded-lg" :class="tones[m.tone]"><Icon :name="m.icon" :size="16" /></span><span v-if="!slim">{{ m.label }}</span>
                        </RouterLink>
                        <button
                            v-if="!slim && m.path" class="pin" :class="prefs.pins.includes(m.path) ? 'text-sub' : 'text-stone-400 opacity-0 group-hover:opacity-100 focus-visible:opacity-100 pointer-coarse:opacity-100'"
                            :aria-label="(prefs.pins.includes(m.path) ? 'Lepas sematan ' : 'Sematkan ') + m.label" :title="prefs.pins.includes(m.path) ? 'Lepas sematan' : 'Sematkan'" @click="toggle(prefs.pins, m.path)"
                        ><Icon name="pin" :size="13" :fill="prefs.pins.includes(m.path) ? 'currentColor' : 'none'" /></button>
                    </div>
                </section>
            </nav>

            <div class="mt-2 flex items-center gap-2 rounded-xl border border-line bg-canvas/50" :class="slim ? 'flex-col p-1' : 'p-2.5'">
                <span class="grid size-8 shrink-0 place-items-center rounded-full bg-linear-to-br from-teal-600 to-brand-dark text-sm font-bold text-white" :title="session.user?.name">{{ session.user?.name?.[0]?.toUpperCase() }}</span>
                <div v-if="!slim" class="min-w-0 flex-1 leading-snug">
                    <p class="flex items-center gap-1.5"><span class="rounded-full bg-tint px-1.5 text-[11px] font-semibold text-brand">{{ roles[session.user?.role] }}</span><span class="truncate text-sm font-bold">{{ session.user?.name }}</span></p>
                    <p class="truncate text-[11px] text-sub" :title="session.user?.email">{{ session.user?.email }}</p>
                </div>
                <button class="grid size-8.5 shrink-0 cursor-pointer place-items-center rounded-lg border border-rose-200 bg-white text-rose-700 hover:bg-rose-50" aria-label="Keluar" title="Keluar" @click="logout"><Icon name="logout" :size="16" /></button>
            </div>
        </aside>

        <div class="min-w-0 flex-1">
            <div id="page-header" class="z-10 md:sticky md:top-0 print:hidden"></div>
            <main class="p-4 md:p-6">
                <p v-if="session.tenant && !session.tenant.is_active" class="mb-3 rounded-lg bg-red-100 p-3 text-sm text-red-800">
                    Langganan tidak aktif. Data masih bisa dilihat.
                    <RouterLink v-if="session.user?.role === 'owner'" to="/app/langganan" class="font-bold underline">Pilih paket</RouterLink>
                </p>
                <p v-else-if="session.tenant?.is_trial" class="mb-3 rounded-lg bg-amber-100 p-3 text-sm">Masa coba sampai {{ dt(session.tenant.active_until) }}.</p>
                <p v-if="session.error" class="mb-3 rounded-lg bg-red-50 p-3 text-sm text-red-700" role="alert">{{ session.error }}</p>
                <p v-if="session.notice" class="mb-3 rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800">{{ session.notice }}</p>
                <RouterView :key="route.path" />
            </main>
        </div>
        <MenuSearch ref="search" />
    </div>
</template>
