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
use App\Services\Regions;
use App\Services\UserQuota;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Pengguna, pengaturan toko, dan cadangan data. */
class AccountController extends Controller
{
    private const PHONE = ['nullable', 'string', 'regex:/^08[0-9]{8,11}$/D'];

    private const PHONE_MESSAGE = ['phone.regex' => 'Nomor telepon harus diawali 08 dan terdiri dari 10 sampai 13 angka, contoh 081234567890.'];

    public function users(Request $request)
    {
        return User::where('tenant_id', $request->user()->tenant_id)->orderBy('name')->get(['id', 'name', 'email', 'phone', 'role', 'is_active']);
    }

    public function storeUser(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:190', 'unique:users'],
            'phone' => self::PHONE,
            'password' => ['required', 'string', 'min:8'],
            'role' => ['required', Rule::in(['admin', 'cashier'])],
        ], self::PHONE_MESSAGE);
        $user = new User($data);
        $user->tenant_id = $request->user()->tenant_id;
        $user->email_verified_at = now();
        DB::transaction(function () use ($user) {
            UserQuota::ensureRoom($user->tenant_id);
            $user->save();
        });

        return response()->json($user->only('id', 'name', 'email', 'phone', 'role'), 201);
    }

    public function updateUser(Request $request, int $id)
    {
        $user = User::where('tenant_id', $request->user()->tenant_id)->where('role', '!=', 'owner')->findOrFail($id);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:150'],
            'phone' => self::PHONE,
            'role' => ['sometimes', Rule::in(['admin', 'cashier'])],
            'is_active' => ['sometimes', 'boolean'],
            'password' => ['nullable', 'string', 'min:8'],
        ], self::PHONE_MESSAGE);
        if (empty($data['password'])) {
            unset($data['password']);
        }
        DB::transaction(function () use ($user, $data) {
            if (($data['is_active'] ?? false) && ! $user->is_active) {
                UserQuota::ensureRoom($user->tenant_id);
            }
            $user->update($data);
        });
        if (isset($data['password']) || ! $user->is_active) {
            $user->tokens()->delete();
        }

        return $user->only('id', 'name', 'email', 'phone', 'role', 'is_active');
    }

    public function updateSettings(Request $request)
    {
        $tenant = $request->user()->tenant;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'business_type' => ['sometimes', Rule::in(['shop', 'restaurant'])],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:190'],
            'address' => ['nullable', 'string', 'max:500'],
            'village_code' => ['sometimes', 'string', 'regex:/^\d{2}\.\d{2}\.\d{2}\.\d{4}$/D'],
            'logo_image' => ['sometimes', 'nullable', 'string', 'max:1400000'], // base64; null menghapus logo
            'tax_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'receipt_footer' => ['nullable', 'string', 'max:255'],
            'receipt_width' => ['required', Rule::in([58, 80])],
            'allow_negative_stock' => ['required', 'boolean'],
        ], ['village_code.regex' => 'Wilayah tidak valid.', 'logo_image.max' => 'Ukuran logo maksimal 1 MB.']);

        if (isset($data['village_code'])) {
            $data['region'] = Regions::resolve($data['village_code']);
            $data['region_code'] = $data['village_code'];
        }
        $oldLogo = $tenant->logo;
        if (array_key_exists('logo_image', $data)) {
            $data['logo'] = $data['logo_image'] === null ? null : $this->storeLogo($data['logo_image']);
        }
        $tenant->update(Arr::except($data, ['village_code', 'logo_image']));
        if ($oldLogo && $oldLogo !== $tenant->logo) {
            Storage::disk('local')->delete("logos/$oldLogo");
        }

        return $tenant;
    }

    /** Logo toko sendiri, untuk dicetak di struk semua peran. */
    public function logo(Request $request)
    {
        $path = 'logos/'.$request->user()->tenant->logo;
        abort_unless($request->user()->tenant->logo && Storage::disk('local')->exists($path), 404, 'Logo belum ada.');

        return Storage::disk('local')->response($path);
    }

    private function storeLogo(string $base64): string
    {
        $bytes = base64_decode($base64, true);
        $type = $bytes ? (@getimagesizefromstring($bytes)[2] ?? null) : null;
        $extension = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'][$type] ?? null;
        if (! $extension) {
            throw ValidationException::withMessages(['logo_image' => 'Logo harus berupa gambar PNG, JPG, atau WebP.']);
        }
        $name = Str::random(40).'.'.$extension;
        abort_unless(Storage::disk('local')->put("logos/$name", $bytes), 500, 'Logo gagal disimpan.');

        return $name;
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
