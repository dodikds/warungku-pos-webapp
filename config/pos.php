<?php

return [
    'brand' => env('POS_BRAND', 'WarungKu POS'),
    'price_monthly' => (int) env('POS_PRICE_MONTHLY', 20000),
    // Diskon paket langganan dalam persen: lama bulan => potongan.
    'plans' => [1 => 0, 3 => 5, 6 => 10, 12 => 15],
    'trial_days' => (int) env('POS_TRIAL_DAYS', 3),
    // Pendaftar baru harus membuka tautan di emailnya sebelum bisa masuk. Butuh MAIL_* dan APP_URL yang benar.
    'verify_email' => (bool) env('POS_VERIFY_EMAIL', true),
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
