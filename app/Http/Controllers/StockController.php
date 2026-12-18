<?php

namespace App\Http\Controllers;

use App\Models\Stock;
use App\Schemas\StockSchema;
use App\Services\Stock\StockReservationGuard;
use App\Http\Requests\Stock\StoreStockRequest;
use App\Http\Requests\Stock\UpdateStockRequest;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Carbon\Carbon;

class StockController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Stock::class);

        $searchableColumns = [
            'id' => 'id',
            'product_id' => 'product.name',
            'quantity' => 'quantity',
        ];

        $filters = $request->all();
        $preciseTimestampFilters = [];

        // Dashboard links use full timestamps so both cards share an exact cutoff.
        // Date-only filters continue to use the existing generic filter behavior.
        foreach (['updated_at_min' => '>=', 'updated_at_max' => '<='] as $key => $operator) {
            $value = $filters[$key] ?? null;

            if (is_string($value) && preg_match('/[T ]\d{2}:\d{2}/', $value)) {
                $preciseTimestampFilters[] = [$operator, Carbon::parse($value)];
                unset($filters[$key]);
            }
        }

        $query = Stock::query()
            ->with(['product'])
            ->applyFilters($filters, $searchableColumns);

        foreach ($preciseTimestampFilters as [$operator, $timestamp]) {
            $query->where('stocks.updated_at', $operator, $timestamp);
        }

        $items = $query
            ->paginate($request->input('perPage', 10))
            ->withQueryString();

        $items = Stock::formatCollection($items);

        return Inertia::render('Stocks/Index', [
            'items' => $items,
            'filters' => $request->all(),
            'rangeLimits' => StockSchema::rangeLimits(Stock::class),
            'advancedFields' => StockSchema::fields(),
            'searchableFields' => StockSchema::searchable(),
            'can' => [
                'create' => Auth::user()->can('create', Stock::class),
                'edit' => Auth::user()->can('stock.action.edit'),
                'delete' => Auth::user()->can('stock.action.delete'),
            ],
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): Response
    {
        Gate::authorize('create', Stock::class);

        return Inertia::render('Stocks/Form', [
            'isEdit' => false,
            'advancedFields' => StockSchema::fields(),
            'can' => [
                'create' => Auth::user()->can('create', Stock::class),
                'edit' => Auth::user()->can('stock.action.edit'),
                'delete' => Auth::user()->can('stock.action.delete'),
            ],
            'products' => \App\Models\Product::all(),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreStockRequest $request): RedirectResponse
    {
        Gate::authorize('create', Stock::class);

        $data = $request->validated();

        DB::transaction(function () use ($data): void {
            // Serialize additions with reservations and other inventory operations.
            app(StockReservationGuard::class)->lockInventory([(int) $data['product_id']]);
            Stock::create($data);
        });

        return redirect()->route('stocks.index')
            ->with('success', 'stock.message.create.success');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit($id): Response
    {
        $item = Stock::query()
            ->with(['product'])
            ->findOrFail($id);

        Gate::authorize('update', $item);

        return Inertia::render('Stocks/Form', [
            'item' => $item,
            'isEdit' => true,
            'advancedFields' => StockSchema::fields(),
            'can' => [
                'create' => Auth::user()->can('create', Stock::class),
                'edit' => Auth::user()->can('update', $item),
                'delete' => Auth::user()->can('delete', $item),
            ],
            'products' => \App\Models\Product::all(),
        ]);
    }

    /**
     * Update a stock row without consuming units reserved by pending SmartApp orders.
     */
    public function update(UpdateStockRequest $request, $id): RedirectResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($id, $data): void {
            $preview = Stock::query()->findOrFail($id);
            Gate::authorize('update', $preview);

            $guard = app(StockReservationGuard::class);
            $lockedStocks = $guard->lockInventory([
                (int) $preview->product_id,
                (int) $data['product_id'],
            ]);

            $item = $lockedStocks->firstWhere('id', (int) $id);

            // A concurrent product reassignment may have happened after the preview read.
            // Abort and ask the operator to reload instead of applying a check to the wrong product.
            if (! $item || (int) $item->product_id !== (int) $preview->product_id) {
                throw ValidationException::withMessages([
                    'product_id' => 'Este registro de estoque foi alterado por outra operação. Atualize a página e tente novamente.',
                ]);
            }

            $removedQuantity = (int) $item->product_id === (int) $data['product_id']
                ? max(0, (int) $item->quantity - (int) $data['quantity'])
                : (int) $item->quantity;

            $guard->ensureCanRemove(
                (int) $item->product_id,
                $removedQuantity,
                $lockedStocks,
                'quantity',
            );

            $item->update($data);
        });

        return redirect()->route('stocks.index')
            ->with('success', 'stock.message.update.success');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($id): RedirectResponse
    {
        DB::transaction(function () use ($id): void {
            $preview = Stock::query()->findOrFail($id);
            Gate::authorize('delete', $preview);

            $guard = app(StockReservationGuard::class);
            $lockedStocks = $guard->lockInventory([(int) $preview->product_id]);
            $item = $lockedStocks->firstWhere('id', (int) $id);

            if (! $item) {
                throw ValidationException::withMessages([
                    'quantity' => 'Este registro de estoque foi alterado por outra operação. Atualize a página e tente novamente.',
                ]);
            }

            $guard->ensureCanRemove(
                (int) $item->product_id,
                (int) $item->quantity,
                $lockedStocks,
                'quantity',
            );

            $item->delete();
        });

        return redirect()->route('stocks.index')
            ->with('success', 'stock.message.delete.success');
    }

    /**
     * Remove multiple resources from storage.
     */
    public function bulkDestroy(Request $request): RedirectResponse
    {
        Gate::authorize('delete', Stock::class);

        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['required', 'integer', 'distinct', 'exists:stocks,id'],
        ]);

        $ids = array_values(array_unique(array_map('intval', $validated['ids'])));

        DB::transaction(function () use ($ids): void {
            $previewRows = Stock::query()
                ->whereIn('id', $ids)
                ->get(['id', 'product_id']);

            if ($previewRows->count() !== count($ids)) {
                throw ValidationException::withMessages([
                    'ids' => 'Um ou mais registros de estoque não estão mais disponíveis. Atualize a página.',
                ]);
            }

            $productIds = $previewRows->pluck('product_id')
                ->map(fn ($productId) => (int) $productId)
                ->unique()
                ->values()
                ->all();

            $guard = app(StockReservationGuard::class);
            $lockedStocks = $guard->lockInventory($productIds);
            $targets = $lockedStocks->whereIn('id', $ids);

            if (
                $targets->count() !== count($ids)
                || $targets->pluck('product_id')->diff($productIds)->isNotEmpty()
            ) {
                throw ValidationException::withMessages([
                    'ids' => 'Um ou mais registros de estoque foram alterados por outra operação. Atualize a página.',
                ]);
            }

            foreach ($targets->groupBy('product_id') as $productId => $productStocks) {
                $quantityToRemove = (int) $productStocks->sum('quantity');

                $guard->ensureCanRemove(
                    (int) $productId,
                    $quantityToRemove,
                    $lockedStocks,
                    'ids',
                );
            }

            $targets->each(fn (Stock $stock) => $stock->delete());
        });

        return redirect()->route('stocks.index')
            ->with('success', 'stock.message.bulk.delete.success');
    }
}
