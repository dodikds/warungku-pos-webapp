<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('pos.brand') }} — Aplikasi kasir online Rp{{ number_format(config('pos.price_monthly'), 0, ',', '.') }}/bulan</title>
    <meta name="description" content="Kasir, stok, pembelian, dan laporan untuk UMKM.">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-stone-50 text-stone-800 antialiased">
    <div id="app" data-brand="{{ config('pos.brand') }}" data-price="{{ config('pos.price_monthly') }}" data-price-user="{{ config('pos.price_user') }}" data-base-users="{{ config('pos.base_users') }}" data-plans="{{ json_encode(App\Services\BillingService::plans()) }}" data-whatsapp="{{ config('pos.whatsapp') }}" data-users="{{ config('pos.user_count') }}" data-payments="{{ json_encode(config('pos.payment_methods')) }}" data-trial="{{ config('pos.trial_days') }}"></div>
</body>
</html>
