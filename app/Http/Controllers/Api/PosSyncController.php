<?php

namespace App\Http\Controllers\Api;

use App\Enums\PaymentMethod;
use App\Exceptions\InsufficientStockException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pos\SyncTransactionsRequest;
use App\Models\Transaction;
use App\Services\TransactionService;
use Illuminate\Http\JsonResponse;
use InvalidArgumentException;

class PosSyncController extends Controller
{
    public function sync(SyncTransactionsRequest $request, TransactionService $transactionService): JsonResponse
    {
        $user = $request->user();
        $activeShift = $user->activeShift()->first();
        $data = $request->validated();

        $synced = [];
        $failed = [];

        foreach ($data['transactions'] as $txPayload) {
            $clientUuid = trim($txPayload['client_uuid']);

            $existing = Transaction::query()->where('client_uuid', $clientUuid)->first();

            if ($existing) {
                $synced[] = [
                    'client_uuid' => $clientUuid,
                    'invoice_number' => $existing->invoice_number,
                    'total_amount' => (float) $existing->total_amount,
                    'duplicate' => true,
                ];

                continue;
            }

            try {
                $transaction = $transactionService->createSale([
                    'client_uuid' => $clientUuid,
                    'shift_id' => $activeShift?->id,
                    'customer_id' => $txPayload['customer_id'] ?? null,
                    'payment_method' => PaymentMethod::from($txPayload['payment_method']),
                    'discount_amount' => (float) ($txPayload['discount_amount'] ?? 0),
                    'paid_amount' => isset($txPayload['paid_amount']) ? (float) $txPayload['paid_amount'] : null,
                    'notes' => $txPayload['notes'] ?? null,
                    'transacted_at' => $txPayload['transacted_at'] ?? null,
                    'items' => $txPayload['items'],
                ], $user);

                $synced[] = [
                    'client_uuid' => $clientUuid,
                    'invoice_number' => $transaction->invoice_number,
                    'total_amount' => (float) $transaction->total_amount,
                    'duplicate' => false,
                ];
            } catch (InsufficientStockException|InvalidArgumentException $exception) {
                $failed[] = [
                    'client_uuid' => $clientUuid,
                    'error' => $exception->getMessage(),
                ];
            }
        }

        return response()->json([
            'synced' => $synced,
            'failed' => $failed,
            'synced_count' => count($synced),
            'failed_count' => count($failed),
        ]);
    }
}
