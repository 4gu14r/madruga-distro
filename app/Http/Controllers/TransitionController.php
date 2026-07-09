<?php

namespace App\Http\Controllers;

use App\Models\Transition;
use App\Models\Supplier;
use App\Models\Product;
use \App\Enums\TransitionTypeEnum;
use App\Schemas\TransitionSchema;
use App\Http\Controllers\Controller;
use App\Http\Requests\Transition\StoreTransitionRequest;
use App\Http\Requests\Transition\UpdateTransitionRequest;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\DB;

class TransitionController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): Response
    { 
        Gate::authorize('viewAny', Transition::class);

        $searchableColumns = [
            'id' => 'id',
            'type' => 'type',
            'supplier_id' => 'supplier.name',
            'subtotal' => 'subtotal',
        ];

        $items = Transition::query()
            ->with(['supplier'])
            ->applyFilters($request->all(), $searchableColumns)
            ->paginate($request->input('perPage', 10))
            ->withQueryString();

        $items = Transition::formatCollection($items);

        return Inertia::render('Transitions/Index', [
            'items'            => $items,
            'filters'          => $request->all(),
            'rangeLimits'      => TransitionSchema::rangeLimits(Transition::class),
            'advancedFields'   => TransitionSchema::fields(),
            'searchableFields' => TransitionSchema::searchable(),
            'enums' => $this->getModuleEnums(),
            'can' => [
                'create' => Auth::user()->can('create', Transition::class),
                'edit'   => Auth::user()->can('transition.action.edit'),
                'delete' => Auth::user()->can('transition.action.delete'),
            ]
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): Response
    {
        Gate::authorize('create', Transition::class);

        return Inertia::render('Transitions/Form', [
            'isEdit'         => false,
            'advancedFields' => TransitionSchema::fields(),
            'can' => [
                'create' => Auth::user()->can('create', Transition::class),
                'edit'   => Auth::user()->can('transition.action.edit'),
                'delete' => Auth::user()->can('transition.action.delete'),
            ],
            'enums' => $this->getModuleEnums(),
            'suppliers' => Supplier::all(),
            'products' => Product::all(), 
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreTransitionRequest $request): RedirectResponse
    {
        Gate::authorize('create', Transition::class);

        $data = $request->validated();

        DB::transaction(function () use ($data) {
            $transition = Transition::create([
                'type' => $data['type'],
                'supplier_id' => $data['supplier_id'],
                'subtotal' => $data['subtotal'],
            ]);

            foreach ($data['items'] as $item) {
                $transition->items()->create([
                    'product_id' => $item['product_id'],
                    'quantity'   => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                ]);
            }
        });

        return redirect()->route('transitions.index')
            ->with('success', 'transition.message.create.success');
    }
    
    /**
     * Show the form for editing the specified resource.
     */
    public function edit($id): Response
    {
        $item = Transition::query()
            ->with(['supplier', 'items']) 
            ->findOrFail($id);

        Gate::authorize('update', $item);

        return Inertia::render('Transitions/Form', [
            'item'           => $item,
            'isEdit'         => true,
            'advancedFields' => TransitionSchema::fields(),
            'can' => [
                'create' => Auth::user()->can('create', Transition::class),
                'edit'   => Auth::user()->can('update', $item),
                'delete' => Auth::user()->can('delete', $item),
            ],
            'enums' => $this->getModuleEnums(),
            'suppliers' => Supplier::all(),
            'products' => Product::all(), 
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateTransitionRequest $request, $id): RedirectResponse
    {
        $item = Transition::query()->findOrFail($id); 

        Gate::authorize('update', $item);

        $data = $request->validated();

        DB::transaction(function () use ($item, $data) {
            $item->update([
                'type' => $data['type'],
                'supplier_id' => $data['supplier_id'],
                'subtotal' => $data['subtotal'],
            ]);

            foreach ($item->items as $oldItem) {
                $oldItem->delete(); 
            }

            foreach ($data['items'] as $productItem) {
                $item->items()->create([
                    'product_id' => $productItem['product_id'],
                    'quantity'   => $productItem['quantity'],
                    'unit_price' => $productItem['unit_price'],
                ]);
            }
        });

        return redirect()->route('transitions.index')
            ->with('success', 'transition.message.update.success');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($id): RedirectResponse
    {
        $item = Transition::query()->findOrFail($id); 

        Gate::authorize('delete', $item);
        
        DB::transaction(function () use ($item) {
            // CORREÇÃO: Passa deletando item por item para o Observer atualizar as quantidades do estoque
            foreach ($item->items as $transitionItem) {
                $transitionItem->delete();
            }
            
            $item->delete();
        });

        return redirect()->route('transitions.index')
            ->with('success', 'transition.message.delete.success');
    }

    /**
     * Remove multiple resources from storage.
     */
    public function bulkDestroy(Request $request): RedirectResponse
    {
        Gate::authorize('delete', Transition::class);

        $ids = $request->input('ids', []);
        
        DB::transaction(function () use ($ids) {
            // CORREÇÃO: Busca as transações selecionadas com seus itens
            $transitions = Transition::with('items')->whereIn('id', $ids)->get();

            foreach ($transitions as $transition) {
                // Deleta os itens um a um disparando o Observer
                foreach ($transition->items as $transitionItem) {
                    $transitionItem->delete();
                }
                $transition->delete();
            }
        });

        return redirect()->route('transitions.index')
            ->with('success', 'transition.message.bulk.delete.success');
    }

    private function getModuleEnums(): array
    {
        return [
            'type' => TransitionTypeEnum::options(),
        ];
    }
}