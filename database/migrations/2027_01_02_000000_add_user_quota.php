<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $t) {
            $t->string('type', 10)->default('plan'); // plan = langganan, quota = tambahan pengguna
            $t->unsignedSmallInteger('extra_users')->default(0); // kuota tambahan yang dibayar tagihan ini
        });
        // Kuota tambahan yang ikut ditagih pada perpanjangan berikutnya.
        Schema::table('tenants', fn (Blueprint $t) => $t->unsignedSmallInteger('renew_users')->default(0));
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $t) => $t->dropColumn(['type', 'extra_users']));
        Schema::table('tenants', fn (Blueprint $t) => $t->dropColumn('renew_users'));
    }
};
