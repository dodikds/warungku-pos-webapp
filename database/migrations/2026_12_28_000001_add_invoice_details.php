<?php

use App\Models\Invoice;
use App\Models\Tenant;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $t) {
            $t->dateTime('period_start')->nullable(); // terisi saat lunas
            $t->dateTime('period_end')->nullable();
            $t->dateTime('due_at')->nullable();
            $t->json('users')->nullable(); // pengguna aktif saat tagihan dibuat
        });

        foreach (Invoice::withoutGlobalScopes()->with('tenant')->whereNull('due_at')->get() as $invoice) {
            $invoice->update(['due_at' => $invoice->created_at->max($invoice->tenant->active_until)]);
        }
        foreach (Tenant::where('is_trial', true)->get() as $tenant) {
            Invoice::recordTrial($tenant);
        }
    }

    public function down(): void
    {
        Invoice::withoutGlobalScopes()->where('method', 'trial')->delete();
        Schema::table('invoices', fn (Blueprint $t) => $t->dropColumn(['period_start', 'period_end', 'due_at', 'users']));
    }
};
