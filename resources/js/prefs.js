import { reactive, watch } from 'vue';

/** Pilihan tampilan per pengguna, tersimpan di browser ini. */
const defaults = () => ({ full: true, collapsed: false, pins: ['pelanggan'], closed: [] });

export const prefs = reactive(defaults());
let key = '';

export function loadPrefs(userId) {
    key = '';
    let saved = {};
    try { saved = JSON.parse(localStorage.getItem('tampilan-' + userId)) ?? {}; } catch { /* mode privat / data rusak */ }
    Object.assign(prefs, defaults(), saved);
    if (!Array.isArray(prefs.pins)) prefs.pins = [];
    if (!Array.isArray(prefs.closed)) prefs.closed = [];
    key = 'tampilan-' + userId;
}

export function toggle(list, value) {
    const i = list.indexOf(value);
    i < 0 ? list.push(value) : list.splice(i, 1);
}

watch(prefs, () => {
    if (!key) return;
    try { localStorage.setItem(key, JSON.stringify(prefs)); } catch { /* mode privat */ }
}, { flush: 'sync' });
