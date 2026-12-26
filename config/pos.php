<?php

return [
    'brand' => env('POS_BRAND', 'WarungKu POS'),
    'price_monthly' => (int) env('POS_PRICE_MONTHLY', 20000),
    'trial_days' => (int) env('POS_TRIAL_DAYS', 14),
    'bank_info' => env('POS_BANK_INFO', 'Isi POS_BANK_INFO di .env (nama bank, nomor rekening, atas nama)'),
    'midtrans' => [
        'server_key' => env('MIDTRANS_SERVER_KEY'),
        'production' => (bool) env('MIDTRANS_PRODUCTION', false),
    ],
];
