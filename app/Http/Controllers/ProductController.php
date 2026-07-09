<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Schemas\ProductSchema;
use App\Http\Controllers\Controller;
use App\Http\Requests\Product\StoreProductRequest;
use App\Http\Requests\Product\UpdateProductRequest;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class ProductController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): Response
    {   
        Gate::authorize('viewAny', Product::class);

        $searchableColumns = [
  'id' => 'id',
  'name' => 'name',
  'category_id' => 'category.name',
];

        $items = Product::query()
            ->with(['category'])
            ->applyFilters($request->all(), $searchableColumns)
            ->paginate($request->input('perPage', 10))
            ->withQueryString();

        $items = Product::formatCollection($items);

        return Inertia::render('Products/Index', [
            'items'            => $items,
            'filters'          => $request->all(),
            'rangeLimits'      => ProductSchema::rangeLimits(Product::class),
            'advancedFields'   => ProductSchema::fields(),
            'searchableFields' => ProductSchema::searchable(),
            'can' => [
                'create' => Auth::user()->can('create', Product::class),
                'edit'   => Auth::user()->can('product.action.edit'),
                'delete' => Auth::user()->can('product.action.delete'),
            ]
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): Response
    {
        Gate::authorize('create', Product::class);

        return Inertia::render('Products/Form', [
            'isEdit'         => false,
            'advancedFields' => ProductSchema::fields(),
            'can' => [
                'create' => Auth::user()->can('create', Product::class),
                'edit'   => Auth::user()->can('product.action.edit'),
                'delete' => Auth::user()->can('product.action.delete'),
            ]

        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreProductRequest $request): RedirectResponse
    {
        Gate::authorize('create', Product::class);

        $data = $request->validated();
        
        Product::create($data);

        return redirect()->route('products.index')
            ->with('success', 'product.message.create.success');
    }
    
    /**
     * Show the form for editing the specified resource.
     */
    public function edit($id): Response
    {
        $item = Product::query()
            ->with(['category'])
            ->findOrFail($id);

        Gate::authorize('update', $item);

        return Inertia::render('Products/Form', [
            'item'           => $item,
            'isEdit'         => true,
            'advancedFields' => ProductSchema::fields(),
            'can' => [
                'create' => Auth::user()->can('create', Product::class),
                'edit'   => Auth::user()->can('update', $item),
                'delete' => Auth::user()->can('delete', $item),
            ]

        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateProductRequest $request, $id): RedirectResponse
    {
        $item = Product::query()
            ->findOrFail($id); 

        Gate::authorize('update', $item);

        $data = $request->validated();
        $item->update($data);

        return redirect()->route('products.index')
            ->with('success', 'product.message.update.success');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($id): RedirectResponse
    {
        $item = Product::query()
            ->findOrFail($id); 

        Gate::authorize('delete', $item);

        $item->delete();

        return redirect()->route('products.index')
            ->with('success', 'product.message.delete.success');
    }

    /**
     * Remove multiple resources from storage.
     */
    public function bulkDestroy(Request $request): RedirectResponse
    {
        Gate::authorize('delete', Product::class);

        $ids = $request->input('ids', []);
        
        Product::query()
            ->whereIn('id', $ids)
            ->delete();

        return redirect()->route('products.index')
            ->with('success', 'product.message.bulk.delete.success');
    }

}