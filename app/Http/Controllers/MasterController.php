<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Sale;
use App\Models\Purchase;
use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** CRUD kategori, pelanggan, supplier. Jenis ditentukan lewat route default "type". */
class MasterController extends Controller
{
    private const MODELS = ['categories' => Category::class, 'customers' => Customer::class, 'suppliers' => Supplier::class];

    public function index(Request $request)
    {
        $q = $this->model($request)::query()->orderBy('name');
        if ($s = $request->query('q')) {
            $q->where('name', 'like', '%'.addcslashes($s, '%_\\').'%');
        }

        return $q->limit(1000)->get();
    }

    public function store(Request $request)
    {
        return response()->json($this->model($request)::create($this->data($request)), 201);
    }

    public function update(Request $request)
    {
        $row = $this->model($request)::findOrFail($request->route('id'));
        $row->update($this->data($request, $row->id));

        return $row;
    }

    public function destroy(Request $request)
    {
        $this->model($request)::findOrFail($request->route('id'))->delete();

        return response()->noContent();
    }

    public function history(Request $request)
    {
        $row = $this->model($request)::findOrFail($request->route('id'));

        return $request->route('type') === 'customers'
            ? Sale::where('customer_id', $row->id)->latest('sold_at')->limit(100)->get()
            : Purchase::where('supplier_id', $row->id)->latest()->limit(100)->get();
    }

    private function model(Request $request): string
    {
        return self::MODELS[$request->route('type')];
    }

    private function data(Request $request, ?int $id = null): array
    {
        if ($request->route('type') === 'categories') {
            return $request->validate(['name' => ['required', 'string', 'max:100',
                Rule::unique('categories')->where('tenant_id', $request->user()->tenant_id)->ignore($id)]]);
        }

        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:500'],
        ]);
    }
}
