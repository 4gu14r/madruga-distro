<?php

namespace App\Services\SmartApp;

use App\Enums\TransitionTypeEnum;
use App\Models\Product;
use App\Models\ProductComponent;
use App\Models\SmartAppOrder;
use App\Models\Stock;
use App\Services\Stock\PackConversion;
use App\Services\Transition\TransitionItemBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;

class SmartAppOrderService
{
    public function create(int $tokenId, string $idempotencyKey, array $items): array
    {
        return DB::transaction(function () use ($tokenId, $idempotencyKey, $items): array {
            // Serializa criações feitas pelo mesmo terminal, inclusive quando a chave ainda não existe.
            $token = DB::table('personal_access_tokens')
                ->where('id', $tokenId)
                ->lockForUpdate()
                ->first();

            if (! $token) {
                throw ValidationException::withMessages([
                    'token' => 'O token do terminal não está mais ativo.',
                ]);
            }

            $existing = SmartAppOrder::query()
                ->where('personal_access_token_id', $tokenId)
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if ($existing->status === 'awaiting_payment' && $existing->expires_at->isPast()) {
                    $existing->update(['status' => 'expired']);
                    $existing->refresh();
                }

                return ['order' => $existing, 'created' => false];
            }

            $productIds = collect($items)
                ->pluck('product_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values();

            // Mantém preço, categoria e composição estáveis durante a criação do pedido.
            Product::query()
                ->whereIn('id', $productIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id']);

            ProductComponent::query()
                ->whereIn('product_id', $productIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id']);

            $products = Product::query()
                ->with(['category:id,name', 'components.component'])
                ->whereIn('id', $productIds)
                ->get()
                ->keyBy('id');

            if ($products->count() !== $productIds->count()) {
                throw ValidationException::withMessages([
                    'items' => 'Um ou mais produtos não existem ou não estão mais disponíveis.',
                ]);
            }

            // O preço informado pelo terminal é descartado. O preço comercial vem do banco.
            $trustedItems = collect($items)->map(function (array $item) use ($products): array {
                $product = $products->get((int) $item['product_id']);

                return [
                    'product_id' => (int) $product->id,
                    'quantity' => (int) $item['quantity'],
                    'unit_price' => (string) $product->getRawOriginal('sale_price'),
                ];
            })->all();

            $builder = app(TransitionItemBuilder::class);
            $built = $builder->build(TransitionTypeEnum::SALE->value, $trustedItems);

            if ($built['errors']) {
                throw ValidationException::withMessages($built['errors']);
            }

            $rows = $built['rows'];

            if ($rows === []) {
                throw ValidationException::withMessages([
                    'items' => 'Não foi possível montar os itens desta venda.',
                ]);
            }

            $amount = number_format(
                $builder->subtotal(TransitionTypeEnum::SALE->value, $rows),
                2,
                '.',
                ''
            );

            $needs = $builder->consumption(TransitionTypeEnum::SALE->value, $rows);
            $reservations = $this->reserveStock($needs);

            $publicId = (string) Str::uuid();
            $order = SmartAppOrder::query()->create([
                'public_id' => $publicId,
                'payment_description' => 'MADRUGA-'.$publicId,
                'personal_access_token_id' => $tokenId,
                'idempotency_key' => $idempotencyKey,
                'status' => 'awaiting_payment',
                'amount' => $amount,
                'items' => $rows,
                'expires_at' => now()->addMinutes((int) config('smartapp.order_reservation_minutes', 10)),
            ]);

            $now = now();
            $reservationRows = [];

            foreach ($reservations as $productId => $quantity) {
                if ($quantity <= 0) {
                    continue;
                }

                $reservationRows[] = [
                    'smart_app_order_id' => $order->id,
                    'product_id' => $productId,
                    'quantity' => $quantity,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if ($reservationRows !== []) {
                DB::table('smart_app_stock_reservations')->insert($reservationRows);
            }

            return ['order' => $order, 'created' => true];
        }, 3);
    }

    /**
     * Reserva estoque físico e, quando aplicável, os pacotes que serão abertos
     * para completar a quantidade de unidades avulsas.
     *
     * @param array<int, int> $needs product_id => quantidade consumida
     * @return array<int, int> product_id => quantidade reservada
     */
    private function reserveStock(array $needs): array
    {
        if ($needs === []) {
            throw ValidationException::withMessages([
                'items' => 'A venda não possui itens que movimentem estoque.',
            ]);
        }

        $conversion = app(PackConversion::class);
        $map = $conversion->map();

        $involved = array_map('intval', array_keys($needs));

        foreach (array_keys($needs) as $productId) {
            if (isset($map[$productId])) {
                $involved[] = (int) $map[$productId]['pack_id'];
            }
        }

        $involved = array_values(array_unique($involved));
        sort($involved);

        // O bloqueio na linha do produto funciona como ponto de serialização mesmo quando
        // ainda não existe uma linha de estoque para aquele produto.
        Product::query()
            ->whereIn('id', $involved)
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id']);

        $stocks = Stock::query()
            ->whereIn('product_id', $involved)
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['product_id', 'quantity']);

        $physical = $stocks
            ->groupBy('product_id')
            ->map(fn ($rows) => (int) $rows->sum('quantity'))
            ->all();

        $reserved = DB::table('smart_app_stock_reservations as reservations')
            ->join('smart_app_orders as orders', 'orders.id', '=', 'reservations.smart_app_order_id')
            ->whereIn('reservations.product_id', $involved)
            ->where('orders.status', 'awaiting_payment')
            ->where('orders.expires_at', '>', now())
            ->groupBy('reservations.product_id')
            ->selectRaw('reservations.product_id, SUM(reservations.quantity) as reserved_quantity')
            ->pluck('reserved_quantity', 'reservations.product_id')
            ->map(fn ($quantity) => (int) $quantity)
            ->all();

        $available = [];
        foreach ($involved as $productId) {
            $available[$productId] = max(
                0,
                ($physical[$productId] ?? 0) - ($reserved[$productId] ?? 0)
            );
        }

        $plan = $conversion->plan($needs, $available);

        if ($plan['unmet'] !== []) {
            $productId = $plan['unmet'][0];

            throw ValidationException::withMessages([
                'items' => "Estoque insuficiente para o produto {$productId}.",
            ]);
        }

        $reservations = [];

        foreach ($needs as $productId => $quantity) {
            if (! isset($map[$productId])) {
                if ($quantity > ($available[$productId] ?? 0)) {
                    throw ValidationException::withMessages([
                        'items' => "Estoque insuficiente para o produto {$productId}.",
                    ]);
                }

                $reservations[$productId] = ($reservations[$productId] ?? 0) + $quantity;
                continue;
            }

            $looseQuantity = min($quantity, $available[$productId] ?? 0);

            if ($looseQuantity > 0) {
                $reservations[$productId] = ($reservations[$productId] ?? 0) + $looseQuantity;
            }

            $opening = $plan['openings'][$productId] ?? null;

            if ($opening) {
                $packId = (int) $opening['pack_id'];
                $reservations[$packId] = ($reservations[$packId] ?? 0) + (int) $opening['packs'];
            }
        }

        return $reservations;
    }
}
