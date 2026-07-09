<?php

namespace App\Http\Controllers;

use App\Models\Supplier;
use App\Schemas\SupplierSchema;
use App\Http\Controllers\Controller;
use App\Http\Requests\Supplier\StoreSupplierRequest;
use App\Http\Requests\Supplier\UpdateSupplierRequest;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class SupplierController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): Response
    {   
        Gate::authorize('viewAny', Supplier::class);

        $searchableColumns = [
  'id' => 'id',
  'name' => 'name',
];

        $items = Supplier::query()
            ->with([])
            ->applyFilters($request->all(), $searchableColumns)
            ->paginate($request->input('perPage', 10))
            ->withQueryString();

        $items = Supplier::formatCollection($items);

        return Inertia::render('Suppliers/Index', [
            'items'            => $items,
            'filters'          => $request->all(),
            'rangeLimits'      => SupplierSchema::rangeLimits(Supplier::class),
            'advancedFields'   => SupplierSchema::fields(),
            'searchableFields' => SupplierSchema::searchable(),
            'can' => [
                'create' => Auth::user()->can('create', Supplier::class),
                'edit'   => Auth::user()->can('supplier.action.edit'),
                'delete' => Auth::user()->can('supplier.action.delete'),
            ]
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): Response
    {
        Gate::authorize('create', Supplier::class);

        return Inertia::render('Suppliers/Form', [
            'isEdit'         => false,
            'advancedFields' => SupplierSchema::fields(),
            'can' => [
                'create' => Auth::user()->can('create', Supplier::class),
                'edit'   => Auth::user()->can('supplier.action.edit'),
                'delete' => Auth::user()->can('supplier.action.delete'),
            ]

        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreSupplierRequest $request): RedirectResponse
    {
        Gate::authorize('create', Supplier::class);

        $data = $request->validated();
        
        Supplier::create($data);

        return redirect()->route('suppliers.index')
            ->with('success', 'supplier.message.create.success');
    }
    
    /**
     * Show the form for editing the specified resource.
     */
    public function edit($id): Response
    {
        $item = Supplier::query()
            ->with([])
            ->findOrFail($id);

        Gate::authorize('update', $item);

        return Inertia::render('Suppliers/Form', [
            'item'           => $item,
            'isEdit'         => true,
            'advancedFields' => SupplierSchema::fields(),
            'can' => [
                'create' => Auth::user()->can('create', Supplier::class),
                'edit'   => Auth::user()->can('update', $item),
                'delete' => Auth::user()->can('delete', $item),
            ]

        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateSupplierRequest $request, $id): RedirectResponse
    {
        $item = Supplier::query()
            ->findOrFail($id); 

        Gate::authorize('update', $item);

        $data = $request->validated();
        $item->update($data);

        return redirect()->route('suppliers.index')
            ->with('success', 'supplier.message.update.success');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($id): RedirectResponse
    {
        $item = Supplier::query()
            ->findOrFail($id); 

        Gate::authorize('delete', $item);

        $item->delete();

        return redirect()->route('suppliers.index')
            ->with('success', 'supplier.message.delete.success');
    }

    /**
     * Remove multiple resources from storage.
     */
    public function bulkDestroy(Request $request): RedirectResponse
    {
        Gate::authorize('delete', Supplier::class);

        $ids = $request->input('ids', []);
        
        Supplier::query()
            ->whereIn('id', $ids)
            ->delete();

        return redirect()->route('suppliers.index')
            ->with('success', 'supplier.message.bulk.delete.success');
    }

}