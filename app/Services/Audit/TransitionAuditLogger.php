<?php

namespace App\Services\Audit;

use App\Enums\TransitionItemDirectionEnum;
use App\Enums\TransitionTypeEnum;
use App\Models\Transition;
use App\Models\TransitionItem;
use Illuminate\Support\Facades\Auth;
use Spatie\Activitylog\Models\Activity;

class TransitionAuditLogger
{
    public function snapshot(Transition $transition): array
    {
        $transition->load('supplier');

        $type = strtoupper((string) $transition->type);
        $items = TransitionItem::query()
            ->where('transition_id', $transition->getKey())
            ->with(['product' => fn ($query) => $query->withTrashed()])
            ->orderBy('id')
            ->get();

        $childrenByParent = $items->whereNotNull('parent_item_id')->groupBy('parent_item_id');

        $formatItem = function (TransitionItem $item) use ($type): array {
            $storedDirection = strtoupper((string) ($item->direction ?: TransitionItemDirectionEnum::IN->value));

            $displayDirection = match ($type) {
                TransitionTypeEnum::PURCHASE->value => TransitionItemDirectionEnum::IN->value,
                TransitionTypeEnum::SALE->value => TransitionItemDirectionEnum::OUT->value,
                TransitionTypeEnum::ADJUSTMENT->value => $storedDirection,
                default => null,
            };

            $stockEffect = TransitionTypeEnum::stockSign($type, $storedDirection);

            return [
                'id' => (int) $item->getKey(),
                'parent_item_id' => $item->parent_item_id ? (int) $item->parent_item_id : null,
                'product_id' => (int) $item->product_id,
                'product_name' => $item->product?->name,
                'quantity' => (int) $item->quantity,
                'direction' => $displayDirection,
                'unit_price' => (string) $item->unit_price,
                'affects_stock' => (bool) $item->affects_stock && $stockEffect !== 0,
            ];
        };

        $rootItems = $items->whereNull('parent_item_id')->values();

        return [
            'id' => (int) $transition->getKey(),
            'type' => $type,
            'supplier_name' => $transition->supplier?->name,
            'notes' => $transition->notes,
            'subtotal' => (string) $transition->subtotal,
            'items' => $rootItems->map(function (TransitionItem $item) use ($formatItem, $childrenByParent) {
                $row = $formatItem($item);
                $row['components'] = ($childrenByParent->get($item->getKey()) ?? collect())
                    ->map($formatItem)
                    ->values()
                    ->all();

                return $row;
            })->all(),
        ];
    }

    public function recordCreated(Transition $transition): void
    {
        $this->record($transition, 'created', ['movement' => $this->snapshot($transition)]);
    }

    public function recordUpdated(Transition $transition, array $beforeSnapshot): void
    {
        $this->record($transition, 'updated', [
            'movement_before' => $beforeSnapshot,
            'movement_after' => $this->snapshot($transition),
        ]);
    }

    public function recordDeleted(Transition $transition, array $beforeSnapshot): void
    {
        $this->record($transition, 'deleted', ['movement' => $beforeSnapshot]);
    }

    private function record(Transition $transition, string $event, array $properties): void
    {
        $actor = Auth::user();

        Activity::create([
            'log_name' => 'transition',
            'description' => $event,
            'event' => $event,
            'subject_type' => Transition::class,
            'subject_id' => $transition->getKey(),
            'causer_type' => $actor?->getMorphClass(),
            'causer_id' => $actor?->getKey(),
            'properties' => $properties,
            'attribute_changes' => [],
        ]);
    }
}
