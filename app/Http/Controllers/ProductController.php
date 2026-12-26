<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Schemas\ProductSchema;
use App\Services\Stock\StockCleanupService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Product\StoreProductRequest;
use App\Http\Requests\Product\UpdateProductRequest;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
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
            'sale_price' => 'sale.price',
            'category_id' => 'category.name',
        ];

        $items = Product::query()
            ->with(['category'])
            ->when(
                $request->filled('category_id'),
                fn ($query) => $query->where('category_id', $request->input('category_id'))
            )
            ->applyFilters($request->all(), $searchableColumns)
            ->paginate($request->input('perPage', 10))
            ->withQueryString();

        $items = Product::formatCollection($items);

        return Inertia::render('Products/Index', [
            'items' => $items,
            'filters' => $request->all(),
            'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
            'rangeLimits' => ProductSchema::rangeLimits(Product::class),
            'advancedFields' => ProductSchema::fields(),
            'searchableFields' => ProductSchema::searchable(),
            'can' => [
                'create' => Auth::user()->can('create', Product::class),
                'edit' => Auth::user()->can('product.action.edit'),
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
            'isEdit' => false,
            'advancedFields' => ProductSchema::fields(),
            'comboCategoryIds' => Product::comboCategoryIds(),
            'componentOptions' => $this->componentOptions(),
            'packProductOptions' => $this->packProductOptions(),
            'can' => [
                'create' => Auth::user()->can('create', Product::class),
                'edit' => Auth::user()->can('product.action.edit'),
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
        $components = $data['components'] ?? [];
        unset($data['components']);

        DB::transaction(function () use ($data, $components) {
            $product = Product::create($data);
            $this->syncComponents($product, $components);
        });

        return redirect()->route('products.index')
            ->with('success', 'product.message.create.success');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit($id): Response
    {
        $item = Product::query()
            ->with(['category', 'components', 'packProduct'])
            ->findOrFail($id);

        Gate::authorize('update', $item);

        return Inertia::render('Products/Form', [
            'item' => $item,
            'isEdit' => true,
            'advancedFields' => ProductSchema::fields(),
            'comboCategoryIds' => Product::comboCategoryIds(),
            'componentOptions' => $this->componentOptions($item->id),
            'packProductOptions' => $this->packProductOptions($item),
            'can' => [
                'create' => Auth::user()->can('create', Product::class),
                'edit' => Auth::user()->can('update', $item),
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
        $components = $data['components'] ?? [];
        unset($data['components']);

        DB::transaction(function () use ($item, $data, $components) {
            $item->update($data);
            $this->syncComponents($item, $components);
        });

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

        DB::transaction(function () use ($ids): void {
            Product::query()
                ->whereIn('id', $ids)
                ->delete();

            // Query-builder bulk deletes bypass model observers. Clean zero-balance
            // stock rows explicitly in one set-based statement for this path.
            app(StockCleanupService::class)->deleteEmptyRowsForDeletedProducts($ids);
        });

        return redirect()->route('products.index')
            ->with('success', 'product.message.bulk.delete.success');
    }

    /**
     * Mantém a composição de acordo com a categoria: combos guardam seus componentes;
     * se o produto deixou de ser combo (ou nunca foi), qualquer composição é removida.
     */
    private function syncComponents(Product $product, array $components): void
    {
        $product->components()->delete();

        if (! $product->isCombo()) {
            return;
        }

        foreach ($components as $component) {
            $product->components()->create([
                'component_id' => $component['product_id'],
                'quantity' => $component['quantity'],
            ]);
        }
    }

    /**
     * Produtos que podem ser componentes: qualquer produto que não seja combo (nem o próprio).
     */
    private function componentOptions(?int $exceptId = null): array
    {
        $comboCategoryIds = Product::comboCategoryIds();

        return Product::query()
            ->when($exceptId, fn ($query) => $query->where('id', '!=', $exceptId))
            ->whereNotIn('category_id', $comboCategoryIds ?: [0])
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Product $product) => ['value' => $product->id, 'label' => $product->name])
            ->all();
    }
    /**
     * Products that can be selected as the package containing an individual product.
     * A package cannot be a combo, another individual product, or already be linked
     * to a different individual product.
     */
    private function packProductOptions(?Product $current = null): array
    {
        $comboCategoryIds = Product::comboCategoryIds();

        return Product::query()
            ->whereNotIn('category_id', $comboCategoryIds ?: [0])
            ->whereNull('pack_product_id')
            ->where(function ($query) use ($current): void {
                $query->whereDoesntHave('unitProduct', fn ($unitQuery) => $unitQuery->withTrashed());

                if ($current?->pack_product_id) {
                    $query->orWhere('id', $current->pack_product_id);
                }
            })
            ->when($current, fn ($query) => $query->where('id', '!=', $current->id))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Product $product) => ['value' => $product->id, 'label' => $product->name])
            ->all();
    }

}
