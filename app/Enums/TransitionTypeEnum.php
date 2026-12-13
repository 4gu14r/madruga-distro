<?php

namespace App\Enums;

enum TransitionTypeEnum: string
{
    case PURCHASE = 'PURCHASE';
    case SALE = 'SALE';
    case RETURN = 'RETURN';
    case TRANSFER = 'TRANSFER';
    case ADJUSTMENT = 'ADJUSTMENT';

    public static function options(): array
    {
        return array_map(fn($case) => [
            'value' => $case->value,
            'label' => "transition.enums.{$case->value}"
        ], self::cases());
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
