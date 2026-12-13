<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductComponent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class SmartAppCatalogController extends Controller
{
    /**
     * Lista as categorias que possuem ao menos um produto ativo.
     */
    public function categories(): JsonResponse
    {
        $categoryIds = Product::query()
            ->select('category_id')
            ->distinct();

        $categories = Category::query()
            ->whereIn('id', $categoryIds)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Category $category) => [
                'id' => $category->id,
                'name' => $category->name,
            ]);

        return response()->json(['data' => $categories]);
    }

    /**
     * Catálogo de venda. Produtos sem estoque também são retornados, mas marcados
     * como indisponíveis para que o terminal os exiba desabilitados.
     */
    public function products(Request $request): JsonResponse
    {
        $filters = Validator::make($request->query(), [
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'category_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('categories', 'id')->whereNull('deleted_at'),
            ],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ])->validate();

        $perPage = (int) ($filters['per_page'] ?? 50);
        $search = trim((string) ($filters['q'] ?? ''));

        $products = Product::query()
            ->with([
                'category:id,name',
                'stocks:id,product_id,quantity',
                'components.component:id,name',
                'components.component.stocks:id,product_id,quantity',
            ])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($nested) use ($search): void {
                    $nested
                        ->where('name', 'like', "%{$search}%")
                        ->orWhereHas('category', fn ($categoryQuery) => $categoryQuery
                            ->where('name', 'like', "%{$search}%"));
                });
            })
            ->when(isset($filters['category_id']), fn ($query) => $query->where('category_id', $filters['category_id']))
            ->orderBy('name')
            ->paginate($perPage)
            ->through(fn (Product $product) => $this->formatProduct($product));

        return response()->json($products);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatProduct(Product $product): array
    {
        $isCombo = Product::isComboCategoryName($product->category?->name);

        if ($isCombo) {
            $components = $product->components
                ->map(fn (ProductComponent $component) => [
                    'product_id' => $component->component_id,
                    'name' => $component->component?->name,
                    'quantity' => (int) $component->quantity,
                ])
                ->values();

            // Um combo sem composição cadastrada nunca deve ser vendido como disponível.
            $availableQuantity = $components->isEmpty()
                ? 0
                : $product->components->map(function (ProductComponent $component): int {
                    $requiredQuantity = max(1, (int) $component->quantity);
                    $componentStock = max(0, (int) ($component->component?->stocks->sum('quantity') ?? 0));

                    return intdiv($componentStock, $requiredQuantity);
                })->min();
        } else {
            $components = collect();
            $availableQuantity = max(0, (int) $product->stocks->sum('quantity'));
        }

        $availableQuantity = (int) $availableQuantity;

        return [
            'id' => $product->id,
            'name' => $product->name,
            'category' => [
                'id' => $product->category?->id,
                'name' => $product->category?->name,
            ],
            // Mantém a representação decimal exata do banco para evitar arredondamento no terminal.
            'sale_price' => number_format((float) $product->getRawOriginal('sale_price'), 2, '.', ''),
            'is_combo' => $isCombo,
            'available_quantity' => $availableQuantity,
            'is_available' => $availableQuantity > 0,
            'availability' => $availableQuantity > 0 ? 'available' : 'out_of_stock',
            'components' => $components,
        ];
    }
}
