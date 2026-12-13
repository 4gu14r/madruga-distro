<?php

namespace App\Enums;

/**
 * Sentido de um item de movimentação. Só é relevante no tipo ADJUSTMENT;
 * nos demais tipos o sentido é definido pelo próprio tipo (compra soma, venda subtrai...).
 */
enum TransitionItemDirectionEnum: string
{
    case IN = 'IN';
    case OUT = 'OUT';
}
