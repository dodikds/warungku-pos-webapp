import { reactive } from 'vue';

const el = document.getElementById('app');
export const config = {
    brand: el?.dataset.brand || 'DeePOS',
    price: Number(el?.dataset.price || 20000),
    priceUser: Number(el?.dataset.priceUser || 20000),
    baseUsers: Number(el?.dataset.baseUsers || 1),
    plans: JSON.parse(el?.dataset.plans || '[]'),
    whatsapp: el?.dataset.whatsapp || '',
    users: Number(el?.dataset.users || 0),
    payments: JSON.parse(el?.dataset.payments || '["cash"]'),
    trial: Number(el?.dataset.trial || 3),
};

const read = () => {
    try { return localStorage.getItem('token'); } catch { return null; }
};

export const session = reactive({ token: read(), user: null, tenant: null, error: '', notice: '' });

export function setSession(data) {
    session.token = data?.token ?? (data ? session.token : null);
    session.user = data?.user ?? null;
    session.tenant = data?.tenant ?? null;
    try {
        session.token ? localStorage.setItem('token', session.token) : localStorage.removeItem('token');
    } catch { /* mode privat */ }
}

export async function api(path, { method = 'GET', body } = {}) {
    const res = await fetch('/api/' + path, {
        method,
        headers: {
            Accept: 'application/json',
            ...(body ? { 'Content-Type': 'application/json' } : {}),
            ...(session.token ? { Authorization: 'Bearer ' + session.token } : {}),
        },
        body: body ? JSON.stringify(body) : undefined,
    });
    const data = res.status === 204 ? null : await res.json().catch(() => null);
    if (!res.ok) {
        if (res.status === 401 && session.token) {
            setSession(null);
            location.assign('/masuk');
        }
        if (data?.code === 'email_unverified') location.assign('/verifikasi');
        const first = data?.errors ? Object.values(data.errors)[0][0] : null;
        throw new Error(first || data?.message || 'Terjadi kesalahan.');
    }
    return data;
}

/** Jalankan aksi dan tampilkan galat/sukses di banner. */
export async function run(fn, success = '') {
    session.error = session.notice = '';
    try {
        await fn();
        session.notice = success;
        return true;
    } catch (e) {
        session.error = e.message;
        return false;
    }
}

export const rp = (n) => 'Rp' + Math.round(Number(n) || 0).toLocaleString('id-ID');
export const dt = (s) => (s ? new Date(s).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' }) : '-');
export const day = (offset = 0) => {
    const d = new Date(Date.now() + offset * 86400000);
    return new Date(d - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10);
};
export const uuid = () =>
    crypto.randomUUID?.() ??
    '10000000-1000-4000-8000-100000000000'.replace(/[018]/g, (c) => (c ^ (crypto.getRandomValues(new Uint8Array(1))[0] & (15 >> (c / 4)))).toString(16));
export const methods = { cash: 'Tunai', qris: 'QRIS', transfer: 'Transfer', debit: 'Debit', ewallet: 'E-Wallet' };
export const invoiceLabel = (i) => i.type === 'quota' ? `Kuota +${i.extra_users} pengguna` : i.months ? `${i.months} bulan${i.extra_users ? ` + ${i.extra_users} pengguna` : ''}` : 'Masa coba';
export const isStaff = () => ['owner', 'admin'].includes(session.user?.role);

export async function download(path, filename) {
    const res = await fetch('/api/' + path, { headers: { Authorization: 'Bearer ' + session.token } });
    if (!res.ok) throw new Error('Gagal mengunduh.');
    save(await res.blob(), filename);
}

export function save(blob, filename) {
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = filename;
    a.click();
    URL.revokeObjectURL(a.href);
}
