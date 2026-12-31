<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Hanya pendaftar baru yang ditandai true. Akun lama, akun impor, dan pengguna buatan pemilik toko tetap bisa masuk.
        Schema::table('users', fn (Blueprint $t) => $t->boolean('must_verify_email')->default(false));
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('must_verify_email'));
    }
};
