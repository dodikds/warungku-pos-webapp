<?php

return [
    'brand' => env('POS_BRAND', 'WarungKu POS'),
    'price_monthly' => (int) env('POS_PRICE_MONTHLY', 20000),
    // Diskon paket langganan dalam persen: lama bulan => potongan.
    'plans' => [1 => 0, 3 => 5, 6 => 10, 12 => 15],
    'trial_days' => (int) env('POS_TRIAL_DAYS', 3),
    'bank_info' => env('POS_BANK_INFO', 'Isi POS_BANK_INFO di .env (nama bank, nomor rekening, atas nama)'),
    // Nomor WhatsApp penerima bukti transfer, format 62xxx.
    'whatsapp' => env('POS_WHATSAPP'),
    'midtrans' => [
        'enabled' => (bool) env('MIDTRANS_ENABLED', false),
        'server_key' => env('MIDTRANS_SERVER_KEY'),
        'production' => (bool) env('MIDTRANS_PRODUCTION', false),
    ],
];
