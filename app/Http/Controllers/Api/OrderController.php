<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\OrderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Exception;

class OrderController extends Controller
{
    //
    public function store(Request $request, OrderService $orderService)
    {
        try {
            $validator =  Validator::make($request->all(), [
                'ticket_id' => 'required|exists:tickets,id',
                'quantity' => 'required|integer|min:1',
                'seat_number' => 'nullable|string|max:50',
            ]);
            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors(),
                ], 422);
            }
            $order = $orderService->checkout(
                $request->user(),
                $request->ticket_id,
                $request->quantity,
                $request->seat_number
            );
            return response()->json([
                'message' => 'Order created successfully',
                'order' => $order,
            ], 201);
        } catch (Exception $e) {
            // Exception handling: Cast error code and ensure a valid HTTP status range (400-599)
            $statusCode = (int) $e->getCode();
            if ($statusCode < 400 || $statusCode > 599) {
                $statusCode = 400; // Default to 400 Bad Request
            }

            return response()->json([
                'message' => $e->getMessage(),
                'code' => $e->getCode()
            ], $statusCode);
        }
    }
}
