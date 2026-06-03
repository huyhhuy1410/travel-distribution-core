<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\PaymentWebhookController;

// 1. Public Routes: Auth login and Payment Webhook callbacks
Route::post('/login', [AuthController::class, 'login']);
Route::post('/webhooks/payment', [PaymentWebhookController::class, 'handle']);

// Fetch travel ticket details (including current stock values)
Route::get('/tickets/{id}', function ($id) {
    $ticket = \App\Models\Ticket::find($id);
    if (!$ticket) {
        return response()->json(['error' => 'Ticket not found'], 404);
    }
    return response()->json($ticket);
});

// 2. Protected Routes (Sanctum Authentication required)
Route::middleware('auth:sanctum')->group(function () {
    
    // Order placement (ticket checkout)
    Route::post('/orders', [OrderController::class, 'store']);
    
});

// 3. Third-party payment provider webhook callback fallback
Route::post('/payments/webhook', [PaymentWebhookController::class, 'handle']);