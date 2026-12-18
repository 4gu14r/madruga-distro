<?php

namespace App\Http\Controllers;

use App\Models\Stock;
use App\Schemas\StockSchema;
use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\StoreStockRequest;
use App\Http\Requests\Stock\UpdateStockRequest;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\DB;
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
            'items'            => $items,
            'filters'          => $request->all(),
            'rangeLimits'      => StockSchema::rangeLimits(Stock::class),
            'advancedFields'   => StockSchema::fields(),
            'searchableFields' => StockSchema::searchable(),
            'can' => [
                'create' => Auth::user()->can('create', Stock::class),
                'edit'   => Auth::user()->can('stock.action.edit'),
                'delete' => Auth::user()->can('stock.action.delete'),
            ]
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): Response
    {
        Gate::authorize('create', Stock::class);

        return Inertia::render('Stocks/Form', [
            'isEdit'         => false,
            'advancedFields' => StockSchema::fields(),
            'can' => [
                'create' => Auth::user()->can('create', Stock::class),
                'edit'   => Auth::user()->can('stock.action.edit'),
                'delete' => Auth::user()->can('stock.action.delete'),
            ]
            
            ,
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
        
        Stock::create($data);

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
            'item'           => $item,
            'isEdit'         => true,
            'advancedFields' => StockSchema::fields(),
            'can' => [
                'create' => Auth::user()->can('create', Stock::class),
                'edit'   => Auth::user()->can('update', $item),
                'delete' => Auth::user()->can('delete', $item),
            ]
            
            ,
            'products' => \App\Models\Product::all(),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateStockRequest $request, $id): RedirectResponse
    {
        $item = Stock::query()
            ->findOrFail($id); 

        Gate::authorize('update', $item);

        $data = $request->validated();
        $item->update($data);

        return redirect()->route('stocks.index')
            ->with('success', 'stock.message.update.success');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($id): RedirectResponse
    {
        $item = Stock::query()
            ->findOrFail($id); 

        Gate::authorize('delete', $item);

        $item->delete();

        return redirect()->route('stocks.index')
            ->with('success', 'stock.message.delete.success');
    }

    /**
     * Remove multiple resources from storage.
     */
    public function bulkDestroy(Request $request): RedirectResponse
    {
        Gate::authorize('delete', Stock::class);

        $ids = $request->input('ids', []);
        
        DB::transaction(function () use ($ids): void {
            Stock::query()
                ->whereIn('id', $ids)
                ->get()
                ->each(fn (Stock $stock) => $stock->delete());
        });

        return redirect()->route('stocks.index')
            ->with('success', 'stock.message.bulk.delete.success');
    }

}