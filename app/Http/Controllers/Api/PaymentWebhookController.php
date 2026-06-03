<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;
use Exception;

class PaymentWebhookController extends Controller
{
    /**
     * Handle payment webhook with Idempotency and Distributed Locking using Redis
     */
    public function handle(Request $request, OrderService $orderService)
    {
        // Validate incoming webhook payload
        $validator = Validator::make($request->all(), [
            'transaction_id' => 'required|string',
            'order_id' => 'required|integer|exists:orders,id',
            'amount' => 'required|numeric|min:0',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Invalid webhook payload',
                'errors' => $validator->errors()
            ], 422);
        }

        $transactionId = $request->transaction_id;
        $orderId = $request->order_id;
        $amount = $request->amount;

        $redisKey = "payment_processed:{$transactionId}";

        // Check Idempotency key in Redis to avoid duplicate processing
        $status = Redis::get($redisKey);

        if ($status === 'completed') {
            Log::info("Webhook [{$transactionId}] was already processed previously.");
            return response()->json([
                'status' => 'success',
                'message' => 'Transaction has already been processed successfully (Idempotent).'
            ], 200);
        }

        if ($status === 'processing') {
            Log::warning("Webhook [{$transactionId}] is currently being processed.");
            return response()->json([
                'status' => 'error',
                'message' => 'Transaction is already being processed.'
            ], 409);
        }

        // Set Redis Distributed Lock using NX and EX flags (expires in 60s)
        $isLocked = Redis::set($redisKey, 'processing', 'EX', 60, 'NX');

        if (!$isLocked) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unable to acquire transaction lock.'
            ], 409);
        }

        try {
            $order = Order::find($orderId);

            // Verify paid amount matches order total amount
            if (abs($order->total_amount - $amount) > 0.01) {
                throw new Exception("Paid amount does not match the order total amount.", 400);
            }

            // Finalize order status and distribute multi-tier commission
            $orderService->completeOrder($order);

            // Update transaction status to completed with 24-hour expiration
            Redis::set($redisKey, 'completed', 'EX', 86400);

            Log::info("Webhook processed successfully for Order #{$orderId} with Txn [{$transactionId}].");

            return response()->json([
                'status' => 'success',
                'message' => "Order #{$orderId} paid and commission distributed successfully."
            ], 200);

        } catch (Exception $e) {
            // Release Redis processing lock on failure to allow retries
            Redis::del($redisKey);

            Log::error("Webhook failed for Order #{$orderId} with Txn [{$transactionId}]. Error: " . $e->getMessage());

            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage()
            ], 400);
        }
    }
}
