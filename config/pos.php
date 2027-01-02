<?php

return [
    'brand' => env('POS_BRAND', 'DeePOS'),
    'price_monthly' => (int) env('POS_PRICE_MONTHLY', 20000),
    // Pengguna yang sudah termasuk langganan, dan harga per bulan untuk tiap tambahan pengguna.
    'base_users' => (int) env('POS_BASE_USERS', 1),
    'price_user' => (int) env('POS_PRICE_USER', 20000),
    // Diskon paket langganan dalam persen: lama bulan => potongan.
    'plans' => [1 => 0, 3 => 5, 6 => 10, 12 => 15],
    // Masa coba hanya diberikan kepada pendaftar yang mengisi kode promo ini.
    'trial_code' => env('POS_TRIAL_CODE', 'GRATIS3HARI'),
    'trial_days' => (int) env('POS_TRIAL_DAYS', 3),
    // true: pendaftar baru harus membuka tautan di emailnya sebelum bisa memakai aplikasi.
    // false: langsung masuk, dan hanya dikirimi email pemberitahuan. Keduanya butuh MAIL_* dan APP_URL yang benar.
    'verify_email' => (bool) env('POS_VERIFY_EMAIL', false),
    // Metode bayar yang bisa dipilih di kasir, dipisah koma: cash,qris,transfer,debit,ewallet.
    'payment_methods' => array_map('trim', explode(',', env('POS_PAYMENT_METHODS', 'cash'))),
    'bank_info' => env('POS_BANK_INFO', 'Isi POS_BANK_INFO di .env (nama bank, nomor rekening, atas nama)'),
    // Nomor WhatsApp penerima bukti transfer dan pusat bantuan di halaman depan, format 62xxx.
    'whatsapp' => env('POS_WHATSAPP'),
    // Jumlah pengguna yang ditulis di halaman depan; kosongkan untuk menyembunyikan labelnya.
    'user_count' => (int) env('POS_USER_COUNT', 0),
    'midtrans' => [
        'enabled' => (bool) env('MIDTRANS_ENABLED', false),
        'server_key' => env('MIDTRANS_SERVER_KEY'),
        'production' => (bool) env('MIDTRANS_PRODUCTION', false),
    ],
];
