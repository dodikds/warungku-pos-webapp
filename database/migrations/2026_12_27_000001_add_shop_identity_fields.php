<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $t) {
            $t->string('business_type', 20)->default('shop'); // shop | restaurant
            $t->string('email', 190)->nullable(); // kontak toko, bukan akun masuk
            $t->string('logo', 100)->nullable(); // nama berkas di storage/app/private/logos
        });
    }

    public function down(): void
    {
        Schema::table('tenants', fn (Blueprint $t) => $t->dropColumn(['business_type', 'email', 'logo']));
    }
};
