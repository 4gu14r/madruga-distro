<?php

namespace App\Http\Controllers;

use App\Models\Transition;
use App\Models\Supplier;
use App\Models\Product;
use App\Services\Transition\TransitionItemBuilder;
use App\Services\Audit\TransitionAuditLogger;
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
            'products' => $this->productsForForm(),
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
            $builder = app(TransitionItemBuilder::class);

            // Combos são expandidos nos componentes e o subtotal é recalculado aqui:
            // o preço comercial pertence ao combo, nunca à soma dos componentes.
            ['rows' => $rows] = $builder->build($data['type'], $data['items']);

            // Venda de unidades avulsas sem estoque suficiente: abre as caixinhas necessárias.
            // A abertura vem ANTES da venda (o ajuste recebe o número menor e aparece primeiro no histórico).
            $adjustment = $builder->openPacks($data['type'], $rows);

            $transition = Transition::create([
                'type' => $data['type'],
                'supplier_id' => $data['supplier_id'] ?? null,
                'notes' => $data['notes'] ?? null,
                'subtotal' => $builder->subtotal($data['type'], $rows),
            ]);

            $builder->linkOpening($adjustment, $transition);

            $builder->persist($transition, $rows);
            app(TransitionAuditLogger::class)->recordCreated($transition);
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
            ->with([
                'supplier',
                // Só as linhas "de topo": os componentes de um combo são regerados a partir do cadastro.
                'items' => fn ($query) => $query->whereNull('parent_item_id')->orderBy('id'),
            ])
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
            'enums' => $this->getModuleEnums($item->type),
            'suppliers' => Supplier::all(),
            'products' => $this->productsForForm(),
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
            $builder = app(TransitionItemBuilder::class);
            $auditLogger = app(TransitionAuditLogger::class);
            $beforeSnapshot = $auditLogger->snapshot($item);

            ['rows' => $rows] = $builder->build($data['type'], $data['items']);

            // Primeiro remove os itens antigos: o observer estorna o estoque com o tipo ORIGINAL
            // da movimentação (antes de ele ser alterado abaixo).
            foreach ($item->items as $oldItem) {
                $oldItem->delete(); 
            }

            $item->update([
                'type' => $data['type'],
                'supplier_id' => $data['supplier_id'] ?? null,
                'notes' => $data['notes'] ?? null,
                'subtotal' => $builder->subtotal($data['type'], $rows),
            ]);

            // O estoque já está sem o efeito da versão anterior da venda; abre caixinhas se faltar unidade avulsa.
            $builder->applyPackOpenings($item, $rows);

            $builder->persist($item, $rows);
            $auditLogger->recordUpdated($item, $beforeSnapshot);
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
            $auditLogger = app(TransitionAuditLogger::class);
            $beforeSnapshot = $auditLogger->snapshot($item);

            // Delete items individually so the inventory observer can reverse each stock effect.
            foreach ($item->items as $transitionItem) {
                $transitionItem->delete();
            }
            
            $item->delete();
            $auditLogger->recordDeleted($item, $beforeSnapshot);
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
            $auditLogger = app(TransitionAuditLogger::class);
            // Load all selected movements with their items.
            $transitions = Transition::with('items')->whereIn('id', $ids)->get();

            foreach ($transitions as $transition) {
                $beforeSnapshot = $auditLogger->snapshot($transition);

                // Delete items individually to trigger the inventory observer.
                foreach ($transition->items as $transitionItem) {
                    $transitionItem->delete();
                }
                $transition->delete();
                $auditLogger->recordDeleted($transition, $beforeSnapshot);
            }
        });

        return redirect()->route('transitions.index')
            ->with('success', 'transition.message.bulk.delete.success');
    }

    private function getModuleEnums(?string $currentType = null): array
    {
        return [
            'type' => TransitionTypeEnum::options($currentType),
        ];
    }

    /**
     * Produtos para o formulário. Combos trazem a composição cadastrada para a tela
     * carregar os componentes (quantidade do componente x quantidade de combos vendidos).
     */
    private function productsForForm(): array
    {
        $comboCategoryIds = Product::comboCategoryIds();

        return Product::query()
            ->with('components.component')
            ->orderBy('name')
            ->get()
            ->map(function (Product $product) use ($comboCategoryIds) {
                $isCombo = in_array((int) $product->category_id, $comboCategoryIds, true);

                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'sale_price' => $product->sale_price,
                    'is_combo' => $isCombo,
                    'components' => $isCombo
                        ? $product->components
                            ->filter(fn ($component) => $component->component !== null)
                            ->map(fn ($component) => [
                                'product_id' => $component->component_id,
                                'name' => $component->component->name,
                                'quantity' => $component->quantity,
                            ])->values()->all()
                        : [],
                ];
            })
            ->all();
    }
}
