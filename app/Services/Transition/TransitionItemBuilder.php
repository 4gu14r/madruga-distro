<?php

namespace App\Services\Transition;

use App\Enums\TransitionItemDirectionEnum;
use App\Enums\TransitionTypeEnum;
use App\Models\Product;
use App\Models\Transition;
use App\Models\TransitionItem;
use App\Services\Stock\PackConversion;
use App\Services\Audit\TransitionAuditLogger;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Transforma as linhas enviadas pela tela nas linhas que realmente são gravadas.
 *
 * Regras:
 *  - Venda de combo: a linha do combo carrega o preço comercial cadastrado e NÃO altera estoque
 *    (affects_stock = false). Os componentes viram linhas próprias, com preço 0, ligadas ao combo
 *    por parent_item_id e com a quantidade (cadastro x quantidade vendida). O estoque é baixado
 *    por elas, pelo TransitionItemObserver (único responsável por mexer no estoque).
 *  - Ajuste: cada linha tem sua direção (IN/OUT) e não tem preço.
 *  - Demais tipos: a linha segue o que a tela enviou; o sentido vem do tipo.
 *
 * O servidor nunca confia no preço, nos componentes nem no subtotal enviados pela tela para combos.
 */
class TransitionItemBuilder
{
    /**
     * @param  array<int, array<string, mixed>>  $items  Linhas enviadas pela tela
     * @return array{rows: array<int, array<string, mixed>>, errors: array<string, string>}
     */
    public function build(?string $type, array $items): array
    {
        $type = strtoupper((string) $type);
        $isAdjustment = $type === TransitionTypeEnum::ADJUSTMENT->value;
        $isSale = $type === TransitionTypeEnum::SALE->value;

        $productIds = collect($items)->pluck('product_id')->filter()->unique()->all();
        $products = Product::query()
            ->with('components.component')
            ->whereIn('id', $productIds)
            ->get()
            ->keyBy('id');

        $comboCategoryIds = Product::comboCategoryIds();

        $rows = [];
        $errors = [];

        foreach (array_values($items) as $index => $item) {
            $product = $products->get($item['product_id'] ?? null);

            if (! $product) {
                continue;
            }

            $quantity = (int) ($item['quantity'] ?? 0);
            $isCombo = in_array((int) $product->category_id, $comboCategoryIds, true);

            if ($isCombo) {
                if (! $isSale) {
                    $errors["items.{$index}.product_id"] = 'transition.message.combo.only.sale';
                    continue;
                }

                $components = $product->components;
                $invalid = $components->isEmpty() || $components->contains(fn ($c) => $c->component === null);

                if ($invalid) {
                    $errors["items.{$index}.product_id"] = 'transition.message.combo.empty';
                    continue;
                }

                $parentIndex = count($rows);

                $rows[] = [
                    'source_index' => $index,
                    'parent' => null,
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'quantity' => $quantity,
                    'unit_price' => Money::normalize($product->getRawOriginal('sale_price')),
                    'direction' => TransitionItemDirectionEnum::IN->value,
                    'affects_stock' => false,
                ];

                foreach ($components as $component) {
                    $rows[] = [
                        'source_index' => $index,
                        'parent' => $parentIndex,
                        'product_id' => $component->component_id,
                        'product_name' => $component->component->name,
                        'quantity' => $quantity * $component->quantity,
                        'unit_price' => '0.00',
                        'direction' => TransitionItemDirectionEnum::IN->value,
                        'affects_stock' => true,
                    ];
                }

                continue;
            }

            $rows[] = [
                'source_index' => $index,
                'parent' => null,
                'product_id' => $product->id,
                'product_name' => $product->name,
                'quantity' => $quantity,
                'unit_price' => $isAdjustment ? '0.00' : Money::normalize($item['unit_price'] ?? '0.00'),
                'direction' => $isAdjustment
                    ? (string) ($item['direction'] ?? TransitionItemDirectionEnum::IN->value)
                    : TransitionItemDirectionEnum::IN->value,
                'affects_stock' => true,
            ];
        }

        return ['rows' => $rows, 'errors' => $errors];
    }

    /**
     * Subtotal financeiro: soma quantidade x preço das linhas que têm preço.
     * Componentes têm preço 0, então o combo vale exatamente o seu preço cadastrado.
     */
    public function subtotal(string $type, array $rows): string
    {
        if (strtoupper($type) === TransitionTypeEnum::ADJUSTMENT->value) {
            return '0.00';
        }

        $totalCents = 0;

        foreach ($rows as $row) {
            $totalCents += (int) $row['quantity'] * Money::toCents($row['unit_price']);
        }

        return Money::fromCents($totalCents);
    }

    /**
     * Grava as linhas. A atualização de estoque acontece no TransitionItemObserver.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    public function persist(Transition $transition, array $rows): void
    {
        $createdIds = [];

        foreach ($rows as $position => $row) {
            $item = $transition->items()->create([
                'parent_item_id' => $row['parent'] !== null ? $createdIds[$row['parent']] : null,
                'product_id' => $row['product_id'],
                'quantity' => $row['quantity'],
                'direction' => $row['direction'],
                'unit_price' => $row['unit_price'],
                'affects_stock' => $row['affects_stock'],
            ]);

            $createdIds[$position] = $item->id;
        }
    }

    /**
     * Variação líquida de estoque por produto que as linhas causariam (positivo soma, negativo subtrai).
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, int>
     */
    public function netStockEffects(string $type, array $rows): array
    {
        $net = [];

        foreach ($rows as $row) {
            if (! $row['affects_stock']) {
                continue;
            }

            $sign = TransitionTypeEnum::stockSign($type, $row['direction']);
            $net[$row['product_id']] = ($net[$row['product_id']] ?? 0) + $sign * $row['quantity'];
        }

        return $net;
    }

    /**
     * Variação líquida que uma movimentação JÁ GRAVADA aplicou ao estoque, por produto.
     * Usada na edição: o saldo disponível para a nova versão é o saldo atual menos esse efeito.
     *
     * @return array<int, int>
     */
    public function storedNetStockEffects(Transition $transition): array
    {
        $net = [];

        TransitionItem::query()
            ->where('transition_id', $transition->id)
            ->where('affects_stock', true)
            ->get()
            ->each(function (TransitionItem $item) use ($transition, &$net) {
                $sign = TransitionTypeEnum::stockSign($transition->type, $item->direction);
                $net[$item->product_id] = ($net[$item->product_id] ?? 0) + $sign * $item->quantity;
            });

        return $net;
    }

    /**
     * Estoque atual por produto (soma da tabela stocks, como no restante do sistema).
     *
     * @param  int[]  $productIds
     * @return array<int, int>
     */
    public function stockLevels(array $productIds): array
    {
        if (! $productIds) {
            return [];
        }

        return DB::table('stocks')
            ->whereIn('product_id', array_values(array_unique($productIds)))
            ->groupBy('product_id')
            ->selectRaw('product_id, SUM(quantity) as total')
            ->pluck('total', 'product_id')
            ->map(fn ($total) => (int) $total)
            ->all();
    }

    /**
     * Quantidade consumida por produto (positiva) pelas linhas de uma venda.
     *
     * @return array<int, int>
     */
    public function consumption(string $type, array $rows): array
    {
        $needs = [];

        foreach ($this->netStockEffects($type, $rows) as $productId => $change) {
            if ($change < 0) {
                $needs[$productId] = -$change;
            }
        }

        return $needs;
    }

    /**
     * Abre automaticamente os pacotes (caixinha/pack) necessários para cobrir as unidades avulsas
     * (lata/long neck) vendidas. Só vale para VENDA.
     *
     * A abertura é gravada como um Ajuste próprio (pacote sai, unidades entram), para que cada
     * operação continue registrada no seu tipo e o estoque seja atualizado pelo mesmo observer.
     *
     * ORDEM: na vida real a caixinha é aberta ANTES da venda (entram 12 latas, depois saem 4). Por isso,
     * na criação da venda este método deve ser chamado ANTES de gravar a venda, para o ajuste receber o
     * número menor e aparecer primeiro no histórico. Depois, linkOpening() informa o número da venda.
     * Na edição, o estoque já precisa estar sem o efeito da versão anterior da venda.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    public function openPacks(string $type, array $rows): ?Transition
    {
        if (strtoupper($type) !== TransitionTypeEnum::SALE->value) {
            return null;
        }

        $conversion = app(PackConversion::class);
        $map = $conversion->map();

        if (! $map) {
            return null;
        }

        $needs = $this->consumption($type, $rows);

        $involved = array_keys($needs);
        foreach (array_keys($needs) as $productId) {
            if (isset($map[$productId])) {
                $involved[] = $map[$productId]['pack_id'];
            }
        }

        $plan = $conversion->plan($needs, $this->stockLevels($involved));

        if (! $plan['openings']) {
            return null;
        }

        $adjustment = Transition::create([
            'type' => TransitionTypeEnum::ADJUSTMENT->value,
            'supplier_id' => null,
            'notes' => 'Abertura automática de embalagem',
            'subtotal' => 0,
        ]);

        foreach ($plan['openings'] as $unitId => $opening) {
            $adjustment->items()->create([
                'product_id' => $opening['pack_id'],
                'quantity' => $opening['packs'],
                'direction' => TransitionItemDirectionEnum::OUT->value,
                'unit_price' => 0,
                'affects_stock' => true,
            ]);

            $adjustment->items()->create([
                'product_id' => $unitId,
                'quantity' => $opening['packs'] * $opening['units_per_pack'],
                'direction' => TransitionItemDirectionEnum::IN->value,
                'unit_price' => 0,
                'affects_stock' => true,
            ]);
        }

        return $adjustment;
    }

    /**
     * Informa na observação do ajuste automático a qual venda ele pertence.
     */
    public function linkOpening(?Transition $adjustment, Transition $sale): void
    {
        if (! $adjustment) {
            return;
        }

        $adjustment->update(['notes' => "Abertura automática de embalagem (venda #{$sale->id})"]);
        app(TransitionAuditLogger::class)->recordCreated($adjustment);
    }

    /**
     * Atalho para quando a venda já existe (edição): abre os pacotes e já vincula o ajuste à venda.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    public function applyPackOpenings(Transition $sale, array $rows): ?Transition
    {
        $adjustment = $this->openPacks((string) $sale->type, $rows);
        $this->linkOpening($adjustment, $sale);

        return $adjustment;
    }
}
