<?php

use Illuminate\Support\Facades\Route;

// Semua halaman ditangani Vue Router.
Route::view('/{any?}', 'spa')->where('any', '^(?!api/|up$).*');
