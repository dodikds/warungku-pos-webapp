<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('phone', 30)->nullable();
            $t->string('username', 50)->nullable()->unique();
            $t->dateTime('password_changed_at')->nullable();
        });

        Schema::create('login_histories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('source', 100)->nullable(); // device_name dari klien: web, mobile
            $t->string('ip_address', 45)->nullable();
            $t->string('user_agent', 500)->nullable();
            $t->dateTime('created_at');
            $t->index(['user_id', 'created_at']);
        });

        // Sesi yang masih hidup adalah satu-satunya jejak masuk sebelum tabel ini ada.
        DB::table('personal_access_tokens')->where('tokenable_type', User::class)->whereNotNull('created_at')
            ->whereIn('tokenable_id', DB::table('users')->select('id'))->orderBy('id')
            ->each(fn ($token) => DB::table('login_histories')->insert([
                'user_id' => $token->tokenable_id, 'source' => mb_substr($token->name, 0, 100), 'created_at' => $token->created_at,
            ]));
    }

    public function down(): void
    {
        Schema::dropIfExists('login_histories');
        Schema::table('users', function (Blueprint $t) {
            $t->dropUnique(['username']);
            $t->dropColumn(['phone', 'username', 'password_changed_at']);
        });
    }
};
