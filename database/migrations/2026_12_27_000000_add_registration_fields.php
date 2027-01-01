<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $t) {
            $t->string('region_code', 13)->nullable()->index(); // kode kelurahan Kemendagri, mis. 35.04.16.2001
            $t->string('region')->nullable();
            $t->string('referral_code', 50)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $t) {
            $t->dropIndex(['region_code']);
            $t->dropIndex(['referral_code']);
            $t->dropColumn(['region_code', 'region', 'referral_code']);
        });
    }
};
