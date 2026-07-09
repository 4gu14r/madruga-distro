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
}