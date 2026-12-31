<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;

/** Data contoh untuk pengembangan. Jangan dijalankan di produksi. */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        abort_if(app()->isProduction(), 1, 'Seeder demo tidak boleh dijalankan di produksi.');

        $tenant = Tenant::create(['name' => 'Toko Demo', 'active_until' => now()->addDays(config('pos.trial_days'))]);
        $user = new User(['name' => 'Pemilik Demo', 'email' => 'demo@example.com', 'password' => 'password123', 'role' => 'owner']);
        $user->tenant_id = $tenant->id;
        $user->email_verified_at = now();
        $user->save();
        auth()->setUser($user);

        $items = [
            'Minuman' => [['Kopi Susu', 7000, 12000], ['Es Teh', 1500, 4000], ['Air Mineral', 2200, 4000]],
            'Makanan' => [['Nasi Goreng', 9000, 15000], ['Mie Goreng', 8000, 13000], ['Roti Bakar', 6000, 11000]],
        ];
        $n = 0;
        foreach ($items as $categoryName => $products) {
            $category = Category::create(['name' => $categoryName]);
            foreach ($products as [$name, $buy, $sell]) {
                $p = Product::create(['category_id' => $category->id, 'name' => $name, 'sku' => sprintf('PRD%03d', ++$n), 'buy_price' => $buy, 'sell_price' => $sell, 'min_stock' => 5]);
                $p->forceFill(['stock' => 50])->save();
            }
        }
    }
}
