<script setup>
import { config, rp } from '../lib';

const features = [
    ['Kasir cepat', 'Scan barcode, tahan transaksi, diskon, pajak, bayar campur, dan cetak struk.'],
    ['Stok rapi', 'Stok masuk dan keluar, opname, kartu stok, serta peringatan stok menipis.'],
    ['Pembelian', 'Catat belanja ke supplier dan retur. Harga modal ikut diperbarui.'],
    ['Laporan', 'Penjualan harian dan bulanan, laba kotor, produk terlaris, omzet per kasir.'],
    ['Banyak pengguna', 'Peran pemilik, admin, dan kasir. Harga modal tersembunyi dari kasir.'],
    ['Tetap jualan saat offline', 'Aplikasi Android dan iOS menyimpan transaksi lalu mengirimnya saat online.'],
];
const types = ['Warung & kelontong', 'Kafe & kedai kopi', 'Rumah makan', 'Butik', 'Toko bangunan', 'Bengkel', 'Laundry', 'Apotek kecil'];
const steps = [['Daftar', 'Isi nama usaha, email, dan kata sandi.'], ['Masukkan produk', 'Tambah harga, barcode, dan stok awal.'], ['Mulai jualan', 'Pakai dari browser atau aplikasi di ponsel.'], ['Pantau', 'Lihat omzet dan stok dari mana saja.']];
const faqs = [
    ['Apakah ada biaya pasang?', 'Tidak ada. Hanya biaya langganan, bisa per 1, 3, 6, atau 12 bulan.'],
    ['Bagaimana setelah masa coba habis?', 'Data Anda tetap bisa dibuka. Transaksi baru bisa dibuat lagi setelah berlangganan.'],
    ['Bisa dipakai tanpa internet?', 'Kasir di aplikasi ponsel bisa. Versi web membutuhkan internet.'],
    ['Printer apa yang didukung?', 'Web memakai dialog cetak browser. Aplikasi ponsel memakai printer thermal Bluetooth ESC/POS 58 atau 80 mm.'],
    ['Bisakah data saya diunduh?', 'Bisa. Pemilik toko dapat mengunduh seluruh data dari menu Pengaturan.'],
];
</script>

<template>
    <header class="sticky top-0 z-10 border-b border-stone-200 bg-stone-50/95">
        <nav class="mx-auto flex max-w-6xl items-center justify-between p-4">
            <span class="text-lg font-extrabold text-emerald-800">{{ config.brand }}</span>
            <div class="flex items-center gap-5 text-sm font-medium">
                <a href="#fitur" class="hidden sm:inline">Fitur</a>
                <a href="#harga" class="hidden sm:inline">Harga</a>
                <a href="#faq" class="hidden sm:inline">Tanya jawab</a>
                <RouterLink to="/masuk">Masuk</RouterLink>
                <RouterLink to="/daftar" class="btn">Coba gratis</RouterLink>
            </div>
        </nav>
    </header>

    <section class="bg-emerald-900 text-white">
        <div class="mx-auto grid max-w-6xl items-center gap-10 px-4 py-16 md:grid-cols-2 md:py-24">
            <div>
                <h1 class="text-4xl font-extrabold leading-tight md:text-5xl">Kasir, stok, dan laba toko Anda dalam satu tempat.</h1>
                <p class="mt-4 text-lg text-emerald-100">Aplikasi POS untuk UMKM. {{ rp(config.price) }} per bulan, gratis {{ config.trial }} hari pertama.</p>
                <div class="mt-8 flex flex-wrap gap-3">
                    <RouterLink to="/daftar" class="rounded-lg bg-amber-400 px-6 py-3 font-bold text-emerald-950 hover:bg-amber-300">Mulai gratis</RouterLink>
                    <a href="#fitur" class="rounded-lg border border-emerald-500 px-6 py-3 font-semibold">Lihat fitur</a>
                </div>
            </div>
            <div class="rounded-2xl bg-white p-5 text-stone-800 shadow-2xl" aria-hidden="true">
                <p class="text-xs font-semibold text-stone-400">CONTOH STRUK</p>
                <div v-for="row in [['2 × Kopi Susu', 24000], ['1 × Nasi Goreng', 15000], ['1 × Es Teh', 4000]]" :key="row[0]" class="flex justify-between border-b border-dashed border-stone-200 py-3 text-sm">
                    <span>{{ row[0] }}</span><span>{{ rp(row[1]) }}</span>
                </div>
                <div class="flex justify-between py-3 text-xl font-extrabold"><span>Total</span><span>{{ rp(43000) }}</span></div>
                <div class="rounded-lg bg-emerald-700 py-3 text-center font-bold text-white">Bayar</div>
            </div>
        </div>
    </section>

    <section id="fitur" class="mx-auto max-w-6xl px-4 py-16">
        <h2 class="mb-8 text-3xl font-bold">Yang Anda dapatkan</h2>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <article v-for="[t, d] in features" :key="t" class="card">
                <h3 class="font-bold text-emerald-800">{{ t }}</h3>
                <p class="mt-2 text-sm text-stone-600">{{ d }}</p>
            </article>
        </div>
        <h2 class="mb-4 mt-14 text-2xl font-bold">Cocok untuk</h2>
        <div class="flex flex-wrap gap-2">
            <span v-for="t in types" :key="t" class="rounded-full bg-amber-100 px-4 py-2 text-sm font-medium">{{ t }}</span>
        </div>
    </section>

    <section id="harga" class="bg-white py-16">
        <div class="mx-auto max-w-6xl px-4 text-center">
            <h2 class="text-3xl font-bold">Semua fitur, pilih lama langganan</h2>
            <p class="mt-2 text-stone-600">Makin lama berlangganan, makin hemat.</p>
            <ul class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <li v-for="p in config.plans" :key="p.months" class="card flex flex-col p-6">
                    <h3 class="text-lg font-bold">{{ p.months }} bulan</h3>
                    <p class="mt-3 text-3xl font-extrabold">{{ rp(p.price) }}</p>
                    <template v-if="p.discount">
                        <p class="mt-1 text-sm text-stone-500"><span class="sr-only">Harga normal </span><s>{{ rp(p.normal) }}</s></p>
                        <p class="mt-3 text-sm font-semibold text-emerald-700">Hemat {{ p.discount }}%</p>
                        <p class="text-sm text-stone-600">Jadi {{ rp(p.price / p.months) }} per bulan</p>
                    </template>
                </li>
            </ul>
            <div class="mx-auto max-w-md">
                <ul class="mt-8 space-y-2 text-sm">
                    <li>Transaksi dan produk tanpa batas</li>
                    <li>Akun kasir tanpa biaya tambahan</li>
                    <li>Web, Android, dan iOS</li>
                    <li>Unduh data kapan saja</li>
                </ul>
                <RouterLink to="/daftar" class="btn mt-6 w-full py-3">Coba gratis {{ config.trial }} hari</RouterLink>
            </div>
        </div>
    </section>

    <section class="mx-auto max-w-6xl px-4 py-16">
        <h2 class="mb-8 text-3xl font-bold">Empat langkah mulai</h2>
        <ol class="grid gap-4 md:grid-cols-4">
            <li v-for="([t, d], i) in steps" :key="t" class="card">
                <span class="text-3xl font-extrabold text-amber-500">{{ i + 1 }}</span>
                <h3 class="font-bold">{{ t }}</h3>
                <p class="text-sm text-stone-600">{{ d }}</p>
            </li>
        </ol>
    </section>

    <section id="faq" class="mx-auto max-w-3xl px-4 pb-16">
        <h2 class="mb-6 text-3xl font-bold">Tanya jawab</h2>
        <details v-for="[q, a] in faqs" :key="q" class="card mb-3">
            <summary class="cursor-pointer font-semibold">{{ q }}</summary>
            <p class="mt-2 text-sm text-stone-600">{{ a }}</p>
        </details>
    </section>

    <footer class="bg-emerald-950 py-8 text-center text-sm text-emerald-200">© {{ new Date().getFullYear() }} {{ config.brand }}</footer>
</template>
