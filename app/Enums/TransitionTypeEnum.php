<?php

namespace App\Enums;

enum TransitionTypeEnum: string
{
    case PURCHASE = 'PURCHASE';
    case SALE = 'SALE';
    case RETURN = 'RETURN';
    case TRANSFER = 'TRANSFER';
    case ADJUSTMENT = 'ADJUSTMENT';

    /**
     * Movement types currently available for new records.
     *
     * Historical TRANSFER and RETURN records remain valid and readable.
     */
    public static function selectableValues(): array
    {
        return [
            self::PURCHASE->value,
            self::SALE->value,
            self::ADJUSTMENT->value,
        ];
    }

    /**
     * Build UI options, optionally retaining the historical type of the record being edited.
     */
    public static function options(?string $includeHistoricalType = null): array
    {
        $values = self::selectableValues();
        $historicalType = $includeHistoricalType ? self::tryFrom($includeHistoricalType) : null;

        if ($historicalType && ! in_array($historicalType->value, $values, true)) {
            $values[] = $historicalType->value;
        }

        return array_map(fn (string $value) => [
            'value' => $value,
            'label' => "transition.enums.{$value}",
        ], $values);
    }

    /**
     * Efeito de um item no estoque: 1 soma, -1 subtrai, 0 não altera.
     *
     * Em ajustes (ADJUSTMENT) o sentido vem do próprio item (IN/OUT);
     * nos demais tipos é definido pelo tipo da movimentação.
     */
    public static function stockSign(?string $type, ?string $direction = null): int
    {
        $direction = strtoupper(trim((string) $direction)) === TransitionItemDirectionEnum::OUT->value
            ? TransitionItemDirectionEnum::OUT
            : TransitionItemDirectionEnum::IN;

        return match (strtoupper(trim((string) $type))) {
            self::PURCHASE->value, self::RETURN->value => 1,
            self::SALE->value => -1,
            self::ADJUSTMENT->value => $direction === TransitionItemDirectionEnum::OUT ? -1 : 1,
            default => 0,
        };
    }
}
