<script setup>
import { config, rp } from '../lib';
import Icon from './Icon.vue';

// Kuota pengguna: harga dan jumlahnya sama dengan yang dipakai di tagihan.
const userCost = `Sudah termasuk ${config.baseUsers} pengguna. Tambahan ${rp(config.priceUser)} per pengguna per bulan.`;
const features = [
    ['Kasir cepat', 'Scan barcode, tahan transaksi, diskon, pajak, bayar campur, dan cetak struk.'],
    ['Stok rapi', 'Stok masuk dan keluar, opname, kartu stok, serta peringatan stok menipis.'],
    ['Pembelian', 'Catat belanja ke supplier dan retur. Harga modal ikut diperbarui.'],
    ['Laporan', 'Penjualan harian dan bulanan, laba kotor, produk terlaris, omzet per kasir.'],
    ['Banyak pengguna', `Peran pemilik, admin, dan kasir. Harga modal tersembunyi dari kasir. ${userCost}`],
    ['Tetap jualan saat offline', 'Aplikasi Android dan iOS menyimpan transaksi lalu mengirimnya saat online.'],
];
const types = ['Warung & kelontong', 'Kafe & kedai kopi', 'Rumah makan', 'Butik', 'Toko bangunan', 'Bengkel', 'Laundry', 'Apotek kecil'];
// Satu warna gelap per paket agar tulisan putih tetap mudah dibaca.
const planColors = ['bg-blue-800', 'bg-emerald-800', 'bg-violet-800', 'bg-orange-800'];
const bestDiscount = Math.max(...config.plans.map((p) => p.discount));
const planPoints = ['Transaksi dan produk tanpa batas', 'Fitur lengkap', 'Bisa beroperasi saat offline dan sync saat online', 'Tersedia pada Web, Android dan iOS', 'Unduh data kapan saja'];
const steps = [['Daftar', 'Isi nama usaha, email, dan kata sandi.'], ['Masukkan produk', 'Tambah harga, barcode, dan stok awal.'], ['Mulai jualan', 'Pakai dari browser atau aplikasi di ponsel.'], ['Pantau', 'Lihat omzet dan stok dari mana saja.']];
// Kiriman pelanggan; tampilkan hanya yang sudah mengizinkan.
const testimonials = [
    { quote: 'DeePOS sangat mudah dipahami. Karyawan baru bisa langsung menggunakannya, dan pengecekan stok dan proses penjualan sekarang jauh lebih cepat.', name: 'Narendra Atariz', shop: 'Cemerlang Kopi' },
    { quote: 'Setelah pakai aplikasi DeePOS, tak perlu repot-repot lagi dengan hitung stok dan laporan penjualan. Semuanya tinggal lihat dan pantau, bisnis jadi lebih mudah dan menyenangkan.', name: 'Rahmad Hidayat', shop: 'Barokah Mart' },
    { quote: 'Laporan omzet harian bisa saya lihat dari HP tanpa harus datang ke outlet. Praktis untuk memantau usaha kapan saja.', name: 'Alex Wijaya', shop: 'Borobudur Fashion' },
];
// Menekan logo saat sudah di halaman depan tidak berpindah rute, jadi gulirkan sendiri.
const toTop = () => window.scrollTo({ top: 0, behavior: 'smooth' });
const supportUrl = config.whatsapp && `https://wa.me/${config.whatsapp}?text=${encodeURIComponent('Halo DeePOS, saya ingin mengetahui informasi lebih lanjut.')}`;
const faqs = [
    ['Apakah ada biaya pasang?', 'Tidak ada. Hanya biaya langganan, bisa per 1, 3, 6, atau 12 bulan.'],
    ['Bagaimana setelah masa langganan habis?', 'Data Anda tetap bisa dibuka. Transaksi baru bisa dibuat lagi setelah langganan diperpanjang.'],
    ['Bisa dipakai tanpa internet?', 'Kasir di aplikasi ponsel bisa. Versi web membutuhkan internet.'],
    ['Printer apa yang didukung?', 'Web memakai dialog cetak browser. Aplikasi ponsel memakai printer thermal Bluetooth ESC/POS 58 atau 80 mm.'],
    ['Bisakah data saya diunduh?', 'Bisa. Pemilik toko dapat mengunduh seluruh data dari menu Pengaturan.'],
];
</script>

<template>
    <header class="sticky top-0 z-10 border-b border-stone-200 bg-stone-50/95">
        <nav class="mx-auto flex max-w-6xl items-center justify-between gap-2 p-4">
            <RouterLink to="/" class="logo" @click="toTop" :aria-label="`${config.brand}, ke halaman depan`"><Icon name="store" />{{ config.brand }}</RouterLink>
            <div class="flex items-center gap-3 text-sm font-medium whitespace-nowrap sm:gap-4 md:gap-5">
                <a href="#fitur" class="hidden sm:inline">Fitur</a>
                <a href="#harga" class="hidden sm:inline">Harga</a>
                <a href="#testimoni" class="hidden sm:inline">Testimoni</a>
                <a href="#faq" class="hidden sm:inline">Tanya jawab</a>
                <RouterLink to="/masuk">Masuk</RouterLink>
                <RouterLink to="/daftar" class="btn max-sm:px-3">Daftar Sekarang</RouterLink>
            </div>
        </nav>
    </header>

    <section class="bg-emerald-900 text-white">
        <div class="mx-auto grid max-w-6xl items-center gap-10 px-4 py-16 md:grid-cols-2 md:py-24">
            <div>
                <p v-if="config.users" class="mb-6 inline-flex items-center gap-2 rounded-full bg-tint px-3 py-2 text-xs font-medium tracking-tight text-ink sm:gap-2.5 sm:px-4 sm:text-sm sm:tracking-normal">
                    <span class="size-2.5 shrink-0 rounded-full bg-brand ring-4 ring-brand/25" aria-hidden="true"></span>
                    <span>Digunakan oleh <strong class="font-bold text-brand">{{ config.users.toLocaleString('id-ID') }}+ pengguna</strong> di seluruh Indonesia</span>
                </p>
                <h1 class="text-4xl font-extrabold leading-tight md:text-5xl">Kasir, stok, dan laba toko Anda dalam satu tempat.</h1>
                <p class="mt-4 text-lg text-emerald-100">Aplikasi POS untuk UMKM. {{ rp(config.price) }} per bulan.</p>
                <div class="mt-8 flex flex-wrap gap-3">
                    <RouterLink to="/daftar" class="rounded-lg bg-amber-400 px-6 py-3 font-bold text-emerald-950 hover:bg-amber-300">Daftar Sekarang</RouterLink>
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

    <section id="fitur" class="scroll-mt-8 mx-auto max-w-6xl px-4 py-16">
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

    <section id="harga" class="scroll-mt-8 bg-white py-16">
        <div class="mx-auto max-w-6xl px-4 text-center">
            <h2 class="text-3xl font-bold">Semua fitur, pilih lama langganan</h2>
            <p class="mt-2 text-stone-600">Makin lama berlangganan, makin hemat.</p>
            <p class="mt-1 font-semibold text-stone-800">{{ userCost }}</p>
            <ul class="mt-10 grid gap-x-4 gap-y-7 sm:grid-cols-2 lg:grid-cols-4">
                <li v-for="(p, i) in config.plans" :key="p.months" class="relative flex flex-col items-center rounded-xl p-6 text-white shadow-lg" :class="planColors[i % planColors.length]">
                    <p v-if="p.discount && p.discount === bestDiscount" class="absolute -top-4 rounded-full border-2 border-orange-800 bg-white px-4 py-1 text-sm font-extrabold text-orange-900">Paling hemat</p>
                    <h3 class="text-lg font-bold">{{ p.months }} bulan</h3>
                    <div v-if="!p.discount" class="my-auto py-3">
                        <p class="text-4xl font-extrabold">{{ rp(p.price) }}</p>
                        <p class="mt-1">per bulan</p>
                    </div>
                    <template v-else>
                        <p class="mt-3 text-3xl font-extrabold">{{ rp(p.price) }}</p>
                        <p class="mt-1 text-white/90"><span class="sr-only">Harga normal </span><s>{{ rp(p.normal) }}</s></p>
                        <p class="mt-4 rounded-full bg-amber-400 px-4 py-1 font-bold text-stone-900">Hemat {{ p.discount }}%</p>
                        <p class="mt-3">Jadi {{ rp(p.price / p.months) }} per bulan</p>
                    </template>
                    <ul class="mt-4 mb-6 list-disc space-y-1 pl-5 text-left text-sm">
                        <li v-for="t in planPoints" :key="t">{{ t }}</li>
                    </ul>
                    <div class="w-full">
                        <RouterLink :to="{ path: '/daftar', query: { paket: p.months } }" :aria-label="`Daftar Sekarang, paket ${p.months} bulan`" class="block rounded-lg bg-white px-4 py-3 font-bold text-stone-900 hover:bg-stone-100">Daftar Sekarang</RouterLink>
                    </div>
                </li>
            </ul>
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

    <section id="testimoni" class="scroll-mt-8 bg-emerald-900 py-16 text-white">
        <div class="mx-auto max-w-6xl px-4">
            <h2 class="mb-8 text-3xl font-bold">Kata mereka</h2>
            <ul class="grid gap-4 md:grid-cols-3">
                <li v-for="(t, i) in testimonials" :key="i" class="flex rounded-xl bg-white p-6 text-stone-800">
                    <figure class="flex w-full flex-col">
                        <div class="mb-3 flex gap-1 text-amber-500" role="img" aria-label="5 dari 5 bintang">
                            <svg v-for="n in 5" :key="n" class="size-6" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2l3.09 6.26 6.91 1-5 4.87 1.18 6.88L12 17.77l-6.18 3.24L7 14.13 2 9.26l6.91-1z" /></svg>
                        </div>
                        <blockquote class="mb-6">“{{ t.quote }}”</blockquote>
                        <figcaption class="mt-auto border-t border-stone-200 pt-4"><span class="block font-bold">{{ t.name }}</span><span class="font-semibold text-emerald-700">{{ t.shop }}</span></figcaption>
                    </figure>
                </li>
            </ul>
        </div>
    </section>

    <section id="faq" class="scroll-mt-8 mx-auto max-w-3xl px-4 py-16">
        <h2 class="mb-6 text-3xl font-bold">Tanya jawab</h2>
        <details v-for="[q, a] in faqs" :key="q" class="card mb-3">
            <summary class="cursor-pointer font-semibold">{{ q }}</summary>
            <p class="mt-2 text-sm text-stone-600">{{ a }}</p>
        </details>
    </section>

    <footer class="bg-emerald-950 py-8 text-center text-sm text-emerald-200">© {{ new Date().getFullYear() }} {{ config.brand }}</footer>

    <a v-if="supportUrl" :href="supportUrl" target="_blank" rel="noopener" aria-label="Hubungi pusat bantuan lewat WhatsApp" title="Hubungi kami lewat WhatsApp" class="fixed right-4 bottom-4 z-20 grid size-16 place-items-center rounded-full bg-[#25d366] text-white shadow-lg ring-2 ring-white hover:bg-[#1ebe5b] focus-visible:outline-4 focus-visible:outline-offset-2 focus-visible:outline-emerald-900 md:right-6 md:bottom-6 md:size-18">
        <svg class="size-9 md:size-10" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z" /></svg>
    </a>
</template>
