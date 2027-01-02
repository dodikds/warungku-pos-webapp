import { createApp, h } from 'vue';
import { createRouter, createWebHistory, RouterView } from 'vue-router';
import { api, session, setSession, config } from './lib';
import Landing from './pages/Landing.vue';
import Auth from './pages/Auth.vue';
import Layout from './pages/Layout.vue';
import Password from './pages/Password.vue';
import Verify from './pages/Verify.vue';

const page = (name) => pages[`./pages/app/${name}.vue`];
const pages = import.meta.glob('./pages/app/*.vue');
const child = (path, name, roles, props) => ({ path, component: page(name), meta: { roles }, props });
const staff = ['owner', 'admin'];

const router = createRouter({
    history: createWebHistory(),
    routes: [
        { path: '/', component: Landing },
        { path: '/masuk', component: Auth, props: { mode: 'login' } },
        { path: '/daftar', component: Auth, props: { mode: 'register' } },
        // key: pindah antara keduanya harus mulai dari formulir kosong.
        { path: '/lupa-sandi', component: Password, props: { mode: 'forgot', key: 'forgot' } },
        { path: '/sandi-baru', component: Password, props: { mode: 'reset', key: 'reset' } },
        { path: '/verifikasi', component: Verify, meta: { auth: true, unverified: true } },
        {
            path: '/app',
            component: Layout,
            meta: { auth: true },
            children: [
                child('', 'Dashboard'),
                child('kasir', 'Pos'),
                child('transaksi', 'Sales'),
                child('produk', 'Products', staff),
                child('kategori', 'Master', staff, { type: 'categories' }),
                child('pelanggan', 'Master', staff, { type: 'customers' }),
                child('supplier', 'Master', staff, { type: 'suppliers' }),
                child('pembelian', 'Purchases', staff),
                child('stok', 'Stock', staff),
                child('laporan', 'Reports', staff),
                child('pengguna', 'Users', ['owner']),
                child('pengaturan', 'Settings', ['owner']),
                child('langganan', 'Billing', ['owner']),
                child('admin', 'Admin'),
                child('profil', 'Profile'),
            ],
        },
        { path: '/:any(.*)', redirect: '/' },
    ],
    scrollBehavior: (to) => (to.hash ? { el: to.hash, behavior: 'smooth' } : { top: 0 }),
});

router.beforeEach(async (to) => {
    session.error = session.notice = '';
    if (!to.matched.some((r) => r.meta.auth)) return true;
    if (!session.token) return '/masuk';
    if (!session.user) {
        try {
            setSession(await api('me'));
        } catch {
            return '/masuk';
        }
    }
    if (!session.user.email_verified && !to.meta.unverified) return '/verifikasi';
    if (session.user.email_verified && to.meta.unverified) return '/app';
    if (to.meta.roles && !to.meta.roles.includes(session.user.role)) return '/app';
    return true;
});

document.title ||= config.brand;
createApp({ render: () => h(RouterView) }).use(router).mount('#app');
