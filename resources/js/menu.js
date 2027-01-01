import { session, isStaff } from './lib';

const owner = () => session.user?.role === 'owner';
const all = () => true;

/** basic = tetap tampil di mode Warung (Ringkas). words = kata kunci pencarian. */
const menus = [
    { path: '', label: 'Beranda', icon: 'home', tone: 'teal', group: 'Menu Utama', words: 'dashboard ringkasan', basic: true, can: all },
    { path: 'produk', label: 'Produk', icon: 'tag', tone: 'blue', group: 'Menu Utama', words: 'barang katalog harga', basic: true, can: isStaff },
    { path: 'kasir', label: 'Kasir', icon: 'scan', tone: 'teal', group: 'Menu Utama', words: 'jual bayar pos', basic: true, can: all },
    { path: 'transaksi', label: 'Penjualan', icon: 'bag', tone: 'teal', group: 'Menu Utama', words: 'riwayat transaksi nota struk', basic: true, can: all },
    { path: 'laporan', label: 'Laporan', icon: 'file', tone: 'orange', group: 'Menu Utama', words: 'omzet laba', basic: true, can: isStaff },
    { path: 'pelanggan', label: 'Pelanggan', icon: 'user', tone: 'teal', group: 'Jualan', words: 'customer pembeli', basic: true, can: isStaff },
    { path: 'stok', label: 'Persediaan', icon: 'box', tone: 'blue', group: 'Barang', words: 'stok gudang opname', basic: true, can: isStaff },
    { path: 'pembelian', label: 'Pembelian', icon: 'cart', tone: 'orange', group: 'Barang', words: 'pengeluaran biaya kulakan retur', basic: true, can: isStaff },
    { path: 'kategori', label: 'Kategori', icon: 'grid', tone: 'blue', group: 'Barang', words: 'jenis kelompok', can: isStaff },
    { path: 'supplier', label: 'Supplier', icon: 'truck', tone: 'blue', group: 'Barang', words: 'pemasok', can: isStaff },
    { path: 'pengaturan', label: 'Pengaturan', icon: 'settings', tone: 'violet', group: 'Toko', words: 'toko alamat pajak struk cadangan', basic: true, can: owner },
    { path: 'pengguna', label: 'Pengguna', icon: 'users', tone: 'violet', group: 'Toko', words: 'karyawan pegawai kasir peran', can: owner },
    { path: 'langganan', label: 'Langganan', icon: 'card', tone: 'violet', group: 'Toko', words: 'tagihan perpanjang masa aktif', basic: true, can: owner },
    { path: 'admin', label: 'Admin Platform', icon: 'shield', tone: 'violet', group: 'Toko', words: 'konfirmasi', basic: true, can: () => session.user?.is_platform_admin },
    { path: 'profil', label: 'Profil', icon: 'profile', tone: 'gray', group: 'Akun', words: 'akun data diri kata sandi password riwayat masuk', basic: true, can: all },
];

export const allowedMenus = () => menus.filter((m) => m.can());
export const to = (m) => '/app' + (m.path ? '/' + m.path : '');
export const tones = {
    teal: 'bg-tint text-brand', blue: 'bg-blue-50 text-blue-700', orange: 'bg-orange-50 text-orange-700', violet: 'bg-violet-50 text-violet-700', gray: 'bg-canvas text-sub',
};
