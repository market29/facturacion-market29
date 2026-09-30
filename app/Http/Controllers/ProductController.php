<?php

namespace App\Http\Controllers;

use App\Dian\Catalog;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class ProductController extends Controller
{
    public function index()
    {
        return Inertia::render('productos/index', [
            'productos' => Product::orderBy('nombre')->get(),
            'unidades' => Catalog::UNIDADES,
        ]);
    }

    private function datos(Request $r): array
    {
        return $r->validate([
            'codigo' => 'nullable|string|max:50',
            'nombre' => 'required|string|max:300',
            'precio' => 'required|numeric|min:0',
            'iva' => 'nullable|numeric|in:0,5,19',
            'unidad' => ['required', Rule::in(array_keys(Catalog::UNIDADES))],
        ]);
    }

    public function store(Request $r)
    {
        Product::create($this->datos($r));

        return back()->with('ok', 'Producto creado.');
    }

    public function update(Request $r, Product $product)
    {
        $product->update($this->datos($r));

        return back()->with('ok', 'Producto actualizado.');
    }

    public function destroy(Product $product)
    {
        $product->delete();

        return back()->with('ok', 'Producto eliminado.');
    }
}
