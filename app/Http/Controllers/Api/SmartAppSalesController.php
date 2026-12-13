<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SmartAppOrder;
use App\Services\SmartApp\SmartAppOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;
use Illuminate\Support\Facades\Validator;

class SmartAppSalesController extends Controller
{
    public function store(Request $request, SmartAppOrderService $orders): JsonResponse
    {
        $token = $request->user()?->currentAccessToken();

        abort_unless($token instanceof PersonalAccessToken, 401, 'Autenticação por token do terminal obrigatória.');

        $idempotencyKey = trim((string) $request->header('Idempotency-Key'));

        if ($idempotencyKey === '' || mb_strlen($idempotencyKey) > 100) {
            throw ValidationException::withMessages([
                'Idempotency-Key' => 'Envie uma chave Idempotency-Key com até 100 caracteres.',
            ]);
        }

        $items = Validator::make($request->all(), [
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.product_id' => ['required', 'integer', 'min:1'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:500'],
        ])->validate()['items'];

        $result = $orders->create((int) $token->getKey(), $idempotencyKey, $items);
        /** @var SmartAppOrder $order */
        $order = $result['order'];

        return response()->json([
            'data' => [
                'public_id' => $order->public_id,
                'status' => $order->status,
                'amount' => $order->amount,
                'expires_at' => $order->expires_at?->toIso8601String(),
                'payment' => [
                    'description' => $order->payment_description,
                    'external_reference' => $order->public_id,
                ],
            ],
        ], $result['created'] ? 201 : 200);
    }
}
