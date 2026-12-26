<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Pengguna, pengaturan toko, dan cadangan data. */
class AccountController extends Controller
{
    public function users(Request $request)
    {
        return User::where('tenant_id', $request->user()->tenant_id)->orderBy('name')->get(['id', 'name', 'email', 'role', 'is_active']);
    }

    public function storeUser(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:190', 'unique:users'],
            'password' => ['required', 'string', 'min:8'],
            'role' => ['required', Rule::in(['admin', 'cashier'])],
        ]);
        $user = new User($data);
        $user->tenant_id = $request->user()->tenant_id;
        $user->save();

        return response()->json($user->only('id', 'name', 'email', 'role'), 201);
    }

    public function updateUser(Request $request, int $id)
    {
        $user = User::where('tenant_id', $request->user()->tenant_id)->where('role', '!=', 'owner')->findOrFail($id);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:150'],
            'role' => ['sometimes', Rule::in(['admin', 'cashier'])],
            'is_active' => ['sometimes', 'boolean'],
            'password' => ['nullable', 'string', 'min:8'],
        ]);
        if (empty($data['password'])) {
            unset($data['password']);
        }
        $user->update($data);
        if (isset($data['password']) || ! $user->is_active) {
            $user->tokens()->delete();
        }

        return $user->only('id', 'name', 'email', 'role', 'is_active');
    }

    public function updateSettings(Request $request)
    {
        $tenant = $request->user()->tenant;
        $tenant->update($request->validate([
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:500'],
            'tax_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'receipt_footer' => ['nullable', 'string', 'max:255'],
            'receipt_width' => ['required', Rule::in([58, 80])],
            'allow_negative_stock' => ['required', 'boolean'],
        ]));

        return $tenant;
    }

    /** Unduh cadangan seluruh data toko (JSON). */
    public function backup(Request $request)
    {
        return response()->streamDownload(function () use ($request) {
            echo json_encode([
                'exported_at' => now()->toIso8601String(),
                'tenant' => $request->user()->tenant,
                'users' => $this->users($request),
                'categories' => Category::all(),
                'products' => Product::withTrashed()->get(),
                'customers' => Customer::withTrashed()->get(),
                'suppliers' => Supplier::withTrashed()->get(),
                'sales' => Sale::with('items', 'payments')->get()->each(fn ($s) => $s->items->makeVisible('cost')),
                'purchases' => Purchase::with('items')->get(),
                'stock_movements' => StockMovement::all(),
                'invoices' => Invoice::all(),
            ]);
        }, 'backup-'.now()->format('Ymd-His').'.json', ['Content-Type' => 'application/json']);
    }
}
