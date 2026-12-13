<?php

namespace App\Services\Transition;

use App\Enums\TransitionItemDirectionEnum;
use App\Enums\TransitionTypeEnum;
use App\Models\Product;
use App\Models\Transition;
use App\Models\TransitionItem;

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
                    'unit_price' => (float) $product->sale_price,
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
                        'unit_price' => 0.0,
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
                'unit_price' => $isAdjustment ? 0.0 : (float) ($item['unit_price'] ?? 0),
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
    public function subtotal(string $type, array $rows): float
    {
        if (strtoupper($type) === TransitionTypeEnum::ADJUSTMENT->value) {
            return 0.0;
        }

        $total = 0.0;

        foreach ($rows as $row) {
            $total += $row['quantity'] * $row['unit_price'];
        }

        return round($total, 2);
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
}
