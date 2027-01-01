<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('phone', 30)->nullable();
            $t->string('address', 500)->nullable();
            $t->decimal('tax_percent', 5, 2)->default(0);
            $t->string('receipt_footer')->nullable();
            $t->unsignedSmallInteger('receipt_width')->default(58);
            $t->boolean('allow_negative_stock')->default(false);
            $t->dateTime('active_until');
            $t->boolean('is_trial')->default(true);
            $t->timestamps();
        });

        Schema::table('users', function (Blueprint $t) {
            $t->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('role', 10)->default('cashier'); // owner | admin | cashier
            $t->boolean('is_active')->default(true);
            $t->boolean('is_platform_admin')->default(false);
        });

        $owned = function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
        };

        Schema::create('categories', function (Blueprint $t) use ($owned) {
            $owned($t);
            $t->string('name', 100);
            $t->timestamps();
            $t->unique(['tenant_id', 'name']);
        });

        foreach (['customers', 'suppliers'] as $table) {
            Schema::create($table, function (Blueprint $t) use ($owned) {
                $owned($t);
                $t->string('name', 150);
                $t->string('phone', 30)->nullable();
                $t->string('address', 500)->nullable();
                $t->timestamps();
                $t->softDeletes();
            });
        }

        Schema::create('products', function (Blueprint $t) use ($owned) {
            $owned($t);
            $t->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name', 150);
            $t->string('sku', 64)->nullable();
            $t->string('barcode', 64)->nullable();
            $t->unsignedBigInteger('buy_price')->default(0);
            $t->unsignedBigInteger('sell_price');
            $t->integer('stock')->default(0);
            $t->unsignedInteger('min_stock')->default(0);
            $t->timestamps();
            $t->softDeletes();
            $t->unique(['tenant_id', 'sku']);
            $t->index(['tenant_id', 'barcode']);
        });

        Schema::create('sales', function (Blueprint $t) use ($owned) {
            $owned($t);
            $t->foreignId('user_id')->constrained();
            $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $t->string('code', 30);
            $t->uuid('client_uuid');
            $t->string('status', 10)->default('completed');
            foreach (['subtotal', 'discount', 'tax', 'total', 'paid', 'change'] as $c) {
                $t->unsignedBigInteger($c)->default(0);
            }
            $t->dateTime('sold_at');
            $t->timestamps();
            $t->unique(['tenant_id', 'client_uuid']);
            $t->unique(['tenant_id', 'code']);
            $t->index(['tenant_id', 'sold_at']);
        });

        Schema::create('sale_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained();
            $t->string('name', 150);
            $t->unsignedInteger('qty');
            $t->unsignedBigInteger('price');
            $t->unsignedBigInteger('cost');
            $t->unsignedBigInteger('discount')->default(0);
            $t->unsignedBigInteger('total');
        });

        Schema::create('sale_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $t->string('method', 20);
            $t->unsignedBigInteger('amount');
        });

        Schema::create('held_sales', function (Blueprint $t) use ($owned) {
            $owned($t);
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('label', 100);
            $t->json('payload');
            $t->timestamps();
        });

        Schema::create('purchases', function (Blueprint $t) use ($owned) {
            $owned($t);
            $t->foreignId('user_id')->constrained();
            $t->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $t->string('code', 30);
            $t->unsignedBigInteger('total');
            $t->unsignedBigInteger('returned_total')->default(0);
            $t->string('note')->nullable();
            $t->timestamps();
        });

        Schema::create('purchase_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained();
            $t->unsignedInteger('qty');
            $t->unsignedInteger('returned_qty')->default(0);
            $t->unsignedBigInteger('cost');
        });

        Schema::create('stock_movements', function (Blueprint $t) use ($owned) {
            $owned($t);
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained();
            $t->string('type', 20); // sale, void, purchase, return, in, out, opname, initial
            $t->integer('qty');
            $t->integer('balance');
            $t->string('note')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'created_at']);
        });

        Schema::create('invoices', function (Blueprint $t) use ($owned) {
            $owned($t);
            $t->string('code', 40)->unique();
            $t->unsignedSmallInteger('months');
            $t->unsignedBigInteger('amount');
            $t->string('status', 10)->default('pending');
            $t->string('method', 10);
            $t->string('payment_url', 500)->nullable();
            $t->dateTime('paid_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['invoices', 'stock_movements', 'purchase_items', 'purchases', 'held_sales', 'sale_payments', 'sale_items', 'sales', 'products', 'suppliers', 'customers', 'categories'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', function (Blueprint $t) {
            $t->dropConstrainedForeignId('tenant_id');
            $t->dropColumn(['role', 'is_active', 'is_platform_admin']);
        });
        Schema::dropIfExists('tenants');
    }
};
