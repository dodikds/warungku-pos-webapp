<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\MasterController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\RegionController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SaleController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:10,1')->group(function () {
    Route::post('register', [AuthController::class, 'register']);
    Route::post('login', [AuthController::class, 'login']);
});
// Hitungan batasnya dipisah supaya memilih wilayah tidak menghabiskan jatah daftar & masuk.
Route::post('register/check', [AuthController::class, 'check'])->middleware('throttle:20,1,register-check');
Route::post('password/forgot', [PasswordResetController::class, 'send'])->middleware('throttle:5,1,password-forgot');
Route::post('password/reset', [PasswordResetController::class, 'reset'])->middleware('throttle:10,1,password-reset');
Route::get('regions', [RegionController::class, 'index'])->middleware('throttle:120,1,regions');
Route::post('webhooks/midtrans', [BillingController::class, 'midtrans']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('me', [AuthController::class, 'me']);
    Route::post('logout', [AuthController::class, 'logout']);
    // Milik akun sendiri, jadi tetap bisa dipakai saat langganan habis.
    Route::put('profile', [ProfileController::class, 'update']);
    Route::put('profile/password', [ProfileController::class, 'password'])->middleware('throttle:10,1');
    Route::delete('profile', [ProfileController::class, 'destroy']);
    Route::get('profile/logins', [ProfileController::class, 'logins']);
    Route::get('admin/invoices', [BillingController::class, 'adminInvoices']);
    Route::post('admin/invoices/{id}/confirm', [BillingController::class, 'adminConfirm']);

    Route::post('email/resend', [AuthController::class, 'resend'])->middleware('throttle:3,1');

    Route::middleware(['tenant', 'verified.api'])->group(function () {
        // Tagihan & sinkronisasi tetap bisa diakses saat langganan habis.
        Route::middleware('role:owner')->group(function () {
            Route::get('billing', [BillingController::class, 'index']);
            Route::post('billing', [BillingController::class, 'store']);
            Route::get('billing/quota', [BillingController::class, 'quota']);
            Route::post('billing/quota', [BillingController::class, 'buyQuota']);
            Route::put('billing/quota', [BillingController::class, 'updateQuota']);
            Route::post('billing/{invoice}/pay', [BillingController::class, 'pay']);
            Route::get('backup', [AccountController::class, 'backup']);
        });
        Route::post('sync/sales', [SaleController::class, 'sync']);
        Route::get('settings/logo', [AccountController::class, 'logo']);

        Route::middleware('subscribed')->group(function () {
            // Semua peran
            Route::get('dashboard', [ReportController::class, 'dashboard']);
            Route::get('dashboard/overview', [ReportController::class, 'overview']);
            Route::get('products', [ProductController::class, 'index']);
            Route::get('products/{product}', [ProductController::class, 'show']);
            Route::get('categories', [MasterController::class, 'index'])->defaults('type', 'categories');
            Route::get('customers', [MasterController::class, 'index'])->defaults('type', 'customers');
            Route::post('customers', [MasterController::class, 'store'])->defaults('type', 'customers');
            Route::get('sales', [SaleController::class, 'index']);
            Route::post('sales', [SaleController::class, 'store']);
            Route::get('held-sales', [SaleController::class, 'held']);
            Route::post('held-sales', [SaleController::class, 'hold']);
            Route::delete('held-sales/{held}', [SaleController::class, 'release']);

            Route::middleware('role:owner,admin')->group(function () {
                Route::post('sales/{sale}/void', [SaleController::class, 'void']);
                Route::apiResource('products', ProductController::class)->only('store', 'update', 'destroy');

                Route::get('suppliers', [MasterController::class, 'index'])->defaults('type', 'suppliers');
                foreach (['categories', 'customers', 'suppliers'] as $type) {
                    if ($type !== 'customers') {
                        Route::post($type, [MasterController::class, 'store'])->defaults('type', $type);
                    }
                    Route::put("$type/{id}", [MasterController::class, 'update'])->defaults('type', $type);
                    Route::delete("$type/{id}", [MasterController::class, 'destroy'])->defaults('type', $type);
                }
                Route::get('customers/{id}/history', [MasterController::class, 'history'])->defaults('type', 'customers');
                Route::get('suppliers/{id}/history', [MasterController::class, 'history'])->defaults('type', 'suppliers');

                Route::get('purchases', [PurchaseController::class, 'index']);
                Route::post('purchases', [PurchaseController::class, 'store']);
                Route::post('purchases/{purchase}/return', [PurchaseController::class, 'return']);
                Route::get('stock-movements', [InventoryController::class, 'movements']);
                Route::post('stock-adjustments', [InventoryController::class, 'adjust']);
                Route::get('reports/summary', [ReportController::class, 'summary']);
            });

            Route::middleware('role:owner')->group(function () {
                Route::get('users', [AccountController::class, 'users']);
                Route::post('users', [AccountController::class, 'storeUser']);
                Route::put('users/{id}', [AccountController::class, 'updateUser']);
                Route::put('settings', [AccountController::class, 'updateSettings']);
            });
        });
    });
});
