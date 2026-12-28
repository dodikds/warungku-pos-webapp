<?php

use Illuminate\Support\Facades\Route;

// Tujuan Midtrans setelah pembeli selesai di halaman bayar.
Route::view('/bayar-selesai', 'bayar-selesai');

// Semua halaman ditangani Vue Router.
Route::view('/{any?}', 'spa')->where('any', '^(?!api/|up$).*');
