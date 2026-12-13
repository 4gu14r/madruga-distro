<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Janela de reserva do pedido
    |--------------------------------------------------------------------------
    |
    | O estoque fica reservado enquanto o pedido aguarda o fluxo de pagamento
    | no terminal. Reservas expiradas deixam de reduzir a disponibilidade.
    |
    */
    'order_reservation_minutes' => (int) env('SMARTAPP_ORDER_RESERVATION_MINUTES', 10),
];
