<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use App\Models\User;
use App\Models\Ticket;
use App\Models\Order;
use App\Models\Wallet;
use App\Models\Commission;
use App\Models\Transaction;
use Illuminate\Support\Facades\Redis;

class OrderFlowTest extends TestCase
{
    // Automatically resets the database schema before each test run
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        
        // Clear Redis cache before running tests to prevent idempotency collision
        Redis::flushall();
    }

    /**
     * Test checkout flow: Checkout Order -> Payment Webhook Callback -> 2-Tier Commission Distribution -> Idempotent Redis Handling
     */
    public function test_complete_order_checkout_webhook_and_idempotency_flow(): void
    {
        // 1. Initialize Mock Data
        
        // Create F2 Agent (Top Tier)
        $f2Agent = User::factory()->create([
            'name' => 'F2 Agent',
            'role' => 'agent',
        ]);
        
        // Create F1 Agent (Direct Referrer of Collaborator)
        $f1Agent = User::factory()->create([
            'name' => 'F1 Agent',
            'role' => 'agent',
            'referrer_id' => $f2Agent->id,
        ]);
        
        // Create Collaborator (Buyer under F1)
        $collaborator = User::factory()->create([
            'name' => 'Buyer Collaborator',
            'role' => 'collaborator',
            'referrer_id' => $f1Agent->id,
        ]);

        // Pre-fund Collaborator wallet
        $collaborator->wallet->update(['balance' => 5000000.00]);

        // Create Travel Ticket Stock
        $ticket = Ticket::create([
            'title' => 'Tour Phu Quoc 3D2N',
            'description' => 'Phu Quoc tour at collaborator pricing',
            'original_price' => 1000000.00,
            'agent_price' => 1200000.00,
            'collaborator_price' => 1500000.00,
            'stock' => 10,
        ]);

        // --- STEP 1: CHECKOUT / CREATE ORDER ---
        
        // Simulate Authenticated request from Collaborator
        $orderResponse = $this->actingAs($collaborator)
            ->postJson('/api/orders', [
                'ticket_id' => $ticket->id,
                'quantity' => 2,
            ]);

        $orderResponse->assertStatus(201);
        $orderResponse->assertJsonStructure([
            'message',
            'order' => ['id', 'status', 'total_amount', 'expires_at']
        ]);

        $orderId = $orderResponse->json('order.id');
        $totalAmount = $orderResponse->json('order.total_amount');

        // Assert checkout state
        $this->assertEquals(3000000.00, $totalAmount);
        $this->assertDatabaseHas('tickets', ['id' => $ticket->id, 'stock' => 8]);
        $this->assertDatabaseHas('wallets', ['user_id' => $collaborator->id, 'balance' => 2000000.00]);
        $this->assertDatabaseHas('orders', ['id' => $orderId, 'status' => 'pending']);

        // --- STEP 2: PAYMENT WEBHOOK CALLBACK ---
        
        $webhookResponse = $this->postJson('/api/webhooks/payment', [
            'transaction_id' => 'TX_BANK_TEST_8888',
            'order_id' => $orderId,
            'amount' => 3000000.00,
        ]);

        $webhookResponse->assertStatus(200);
        $webhookResponse->assertJson([
            'status' => 'success',
            'message' => "Order #{$orderId} paid and commission distributed successfully."
        ]);

        // Verify order status and commission distribution
        $this->assertDatabaseHas('orders', ['id' => $orderId, 'status' => 'paid']);
        
        // F1 Commission: 5% of 3,000,000 VND = 150,000 VND
        $this->assertDatabaseHas('wallets', ['user_id' => $f1Agent->id, 'balance' => 150000.00]);
        $this->assertDatabaseHas('commissions', [
            'order_id' => $orderId,
            'user_id' => $f1Agent->id,
            'amount' => 150000.00,
            'level' => 1
        ]);

        // F2 Commission: 2% of 3,000,000 VND = 60,000 VND
        $this->assertDatabaseHas('wallets', ['user_id' => $f2Agent->id, 'balance' => 60000.00]);
        $this->assertDatabaseHas('commissions', [
            'order_id' => $orderId,
            'user_id' => $f2Agent->id,
            'amount' => 60000.00,
            'level' => 2
        ]);

        // --- STEP 3: IDEMPOTENCY VERIFICATION (DUPLICATE WEBHOOK HANDLING) ---
        
        $duplicateWebhookResponse = $this->postJson('/api/webhooks/payment', [
            'transaction_id' => 'TX_BANK_TEST_8888',
            'order_id' => $orderId,
            'amount' => 3000000.00,
        ]);

        $duplicateWebhookResponse->assertStatus(200);
        $duplicateWebhookResponse->assertJson([
            'status' => 'success',
            'message' => 'Transaction has already been processed successfully (Idempotent).'
        ]);

        // Verify F1 and F2 wallet balances are unchanged (no double payout)
        $this->assertDatabaseHas('wallets', ['user_id' => $f1Agent->id, 'balance' => 150000.00]);
        $this->assertDatabaseHas('wallets', ['user_id' => $f2Agent->id, 'balance' => 60000.00]);
    }
}
