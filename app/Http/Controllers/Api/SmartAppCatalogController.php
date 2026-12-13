<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductComponent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class SmartAppCatalogController extends Controller
{
    /**
     * Return categories that contain at least one active product.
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
     * Return the sales catalog, including out-of-stock products marked as unavailable.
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

        $paginator = Product::query()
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
            ->paginate($perPage);

        $stockProductIds = $paginator->getCollection()
            ->flatMap(fn (Product $product) => array_merge(
                [$product->id],
                $product->components->pluck('component_id')->all()
            ))
            ->unique()
            ->values();

        $reservedQuantities = [];

        if ($stockProductIds->isNotEmpty()) {
            $reservedQuantities = DB::table('smart_app_stock_reservations as reservations')
                ->join('smart_app_orders as orders', 'orders.id', '=', 'reservations.smart_app_order_id')
                ->whereIn('reservations.product_id', $stockProductIds)
                ->where('orders.status', 'awaiting_payment')
                ->where('orders.expires_at', '>', now())
                ->groupBy('reservations.product_id')
                ->selectRaw('reservations.product_id, SUM(reservations.quantity) as reserved_quantity')
                ->pluck('reserved_quantity', 'reservations.product_id')
                ->map(fn ($quantity) => (int) $quantity)
                ->all();
        }

        $products = $paginator->through(
            fn (Product $product) => $this->formatProduct($product, $reservedQuantities)
        );

        return response()->json($products);
    }

    /**
     * @param array<int, int> $reservedQuantities product_id => reserved quantity
     * @return array<string, mixed>
     */
    private function formatProduct(Product $product, array $reservedQuantities): array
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

            // A combo without a configured composition must never be available for sale.
            $availableQuantity = $components->isEmpty()
                ? 0
                : $product->components->map(function (ProductComponent $component) use ($reservedQuantities): int {
                    $requiredQuantity = max(1, (int) $component->quantity);
                    $physicalStock = (int) ($component->component?->stocks->sum('quantity') ?? 0);
                    $reservedStock = (int) ($reservedQuantities[$component->component_id] ?? 0);
                    $componentStock = max(0, $physicalStock - $reservedStock);

                    return intdiv($componentStock, $requiredQuantity);
                })->min();
        } else {
            $components = collect();
            $physicalStock = (int) $product->stocks->sum('quantity');
            $reservedStock = (int) ($reservedQuantities[$product->id] ?? 0);
            $availableQuantity = max(0, $physicalStock - $reservedStock);
        }

        $availableQuantity = (int) $availableQuantity;

        return [
            'id' => $product->id,
            'name' => $product->name,
            'category' => [
                'id' => $product->category?->id,
                'name' => $product->category?->name,
            ],
            // Preserve the database decimal representation to avoid floating-point rounding in the terminal.
            'sale_price' => number_format((float) $product->getRawOriginal('sale_price'), 2, '.', ''),
            'is_combo' => $isCombo,
            'available_quantity' => $availableQuantity,
            'is_available' => $availableQuantity > 0,
            'availability' => $availableQuantity > 0 ? 'available' : 'out_of_stock',
            'components' => $components,
        ];
    }
}
