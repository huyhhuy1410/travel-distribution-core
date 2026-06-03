<?php

namespace App\Services;

use App\Models\User;
use App\Models\Ticket;
use App\Models\Order;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Exception;

class OrderService
{
    /**
     * Process checkout reservation (utilizes Database Transactions & Pessimistic Locking)
     *
     * @param User $user Checkout user
     * @param int $ticketId Target ticket ID
     * @param int $quantity Quantity requested
     * @param string|null $seatNumber Selected seat number if applicable (e.g., A05)
     * @return Order
     * @throws Exception
     */
    public function checkout(User $user, int $ticketId, int $quantity, ?string $seatNumber = null)
    {
        // Check if the ticket exists
        $ticket = Ticket::find($ticketId);
        if (!$ticket) {
            throw new Exception("The selected travel ticket does not exist.", 404);
        }

        // Validate current stock availability
        if ($ticket->stock < $quantity) {
            throw new Exception("Insufficient ticket stock (Available: {$ticket->stock}).", 400);
        }

        // Determine price based on user role
        $unitPrice = $ticket->collaborator_price;
        if ($user->role === 'agent') {
            $unitPrice = $ticket->agent_price;
        } elseif ($user->role === 'admin') {
            $unitPrice = $ticket->original_price;
        }

        $totalAmount = $unitPrice * $quantity;

        // Verify wallet balance
        $wallet = $user->wallet;
        if (!$wallet || $wallet->balance < $totalAmount) {
            throw new Exception("Insufficient wallet balance to complete this order.", 400);
        }

        // Execute transactional DB lock (Pessimistic Locking)
        return DB::transaction(function () use ($user, $ticket, $quantity, $totalAmount, $wallet, $seatNumber) {
            
            // Acquire write lock to prevent race conditions (Overbooking Prevention)
            $lockedTicket = Ticket::where('id', $ticket->id)->lockForUpdate()->first();
            
            if ($lockedTicket->stock < $quantity) {
                throw new Exception("Ticket stock is no longer available due to a concurrent order.", 400);
            }

            // Decrement stock
            $lockedTicket->decrement('stock', $quantity);

            // Acquire write lock on user wallet and deduct balance
            $lockedWallet = $user->wallet()->lockForUpdate()->first();
            $lockedWallet->decrement('balance', $totalAmount);

            // Create order with pending status
            $order = Order::create([
                'user_id' => $user->id,
                'ticket_id' => $ticket->id,
                'quantity' => $quantity,
                'total_amount' => $totalAmount,
                'status' => 'pending',
                'expires_at' => now()->addMinutes(10),
                'seat_number' => $seatNumber,
            ]);

            // Record transaction ledger entry
            Transaction::create([
                'wallet_id' => $lockedWallet->id,
                'amount' => -$totalAmount,
                'type' => 'payment',
                'reference_id' => $order->id,
                'description' => "Payment for {$quantity} tickets: {$ticket->title} (Order #{$order->id})",
            ]);

            return $order;
        });
    }

    /**
     * Finalize the order and distribute commission down 2 tiers (F1 & F2)
     *
     * @param Order $order
     * @return void
     * @throws Exception
     */
    public function completeOrder(Order $order)
    {
        if ($order->status !== 'pending') {
            throw new Exception("This order is not in a pending state.", 400);
        }

        DB::transaction(function () use ($order) {
            // Update order status to paid
            $order->update(['status' => 'paid']);

            $buyer = $order->user;
            if (!$buyer) return;

            // Distribute F1 commission (5%)
            $f1Referrer = $buyer->referrer;
            if ($f1Referrer) {
                $f1Amount = $order->total_amount * 0.05;
                $this->creditCommission($f1Referrer, $order, $f1Amount, 1);

                // Distribute F2 commission (2%)
                $f2Referrer = $f1Referrer->referrer;
                if ($f2Referrer) {
                    $f2Amount = $order->total_amount * 0.02;
                    $this->creditCommission($f2Referrer, $order, $f2Amount, 2);
                }
            }
        });

        // Trigger webhook callback to Node.js Real-time Hub to finalize seat booking status
        if ($order->seat_number) {
            try {
                $hubUrl = env('REALTIME_HUB_URL', 'http://host.docker.internal:3000');
                $response = Http::post("{$hubUrl}/api/seats/confirm", [
                    'ticketId' => $order->ticket_id,
                    'seatNumber' => $order->seat_number
                ]);

                if ($response->successful()) {
                    Log::info("Real-time Hub synchronization: Seat {$order->seat_number} set to booked.");
                } else {
                    Log::error("Real-time Hub callback failed: " . $response->body());
                }
            } catch (Exception $e) {
                Log::error("Connection error to Real-time Hub during seat confirmation: " . $e->getMessage());
            }
        }
    }

    /**
     * Credit commission to wallet, write ledger and commission history
     *
     * @param User $referrer
     * @param Order $order
     * @param float $amount
     * @param int $level
     * @return void
     */
    private function creditCommission(User $referrer, Order $order, float $amount, int $level)
    {
        // Acquire wallet lock to prevent balance discrepancy
        $wallet = $referrer->wallet()->lockForUpdate()->first();
        if (!$wallet) return;

        // Increment wallet balance
        $wallet->increment('balance', $amount);

        // Save commission history record
        \App\Models\Commission::create([
            'order_id' => $order->id,
            'user_id' => $referrer->id,
            'amount' => $amount,
            'level' => $level,
        ]);

        // Record transaction ledger entry
        Transaction::create([
            'wallet_id' => $wallet->id,
            'amount' => $amount,
            'type' => 'commission',
            'reference_id' => $order->id,
            'description' => "F{$level} commission from order #{$order->id} placed by collaborator {$order->user->name}",
        ]);
    }
}
