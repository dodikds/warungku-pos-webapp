<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Paket yang dipilih saat mendaftar; menjadi pilihan awal di halaman langganan.
        Schema::table('tenants', fn (Blueprint $t) => $t->unsignedTinyInteger('plan_months')->nullable());
    }

    public function down(): void
    {
        Schema::table('tenants', fn (Blueprint $t) => $t->dropColumn('plan_months'));
    }
};
