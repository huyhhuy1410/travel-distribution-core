# Travel Distribution Core (Laravel 12 API)

A high-performance, concurrency-safe, and ledger-based travel ticket distribution backend. It serves as the core financial and stock engine, managing orders, transactions, multi-tier affiliate commissions, and integrating with a real-time Node.js/WebSockets reservation hub.

---

## System Architecture & Integration Flow

Below is the transactional sequence flow demonstrating the integration between **Travel Distribution Core** (Laravel 12) and **Ticket Real-time Hub** (Node.js/Prisma/Redis):

```mermaid
sequenceDiagram
    autonumber
    actor Customer as Collaborator/Agent
    participant Laravel as Travel Distribution Core (Port 80)
    participant Redis as Redis Cache & Locks (Port 6379/6380)
    participant Node as Ticket Real-time Hub (Port 3000)

    Note over Customer, Node: Step 1: Real-time Seat Hold (Locking Phase)
    Customer ->> Node: HTTP POST /api/seats/reserve (ticketId, seatNumber, userId)
    Node ->> Redis: SET seat_lock:ticketId:seatNumber EX 300 NX
    alt Lock Acquired
        Redis -->> Node: Lock OK (5-minute TTL)
        Node ->> Node: Update Seat status to "reserved" (Postgres)
        Node -->> Customer: JSON Response: Seat locked successfully
        Node ->> Customer: Broadcast WebSocket Event: "seat_updated" (reserved)
    else Lock Failed
        Redis -->> Node: Lock Denied
        Node -->> Customer: JSON Response: Seat already locked
    end

    Note over Customer, Node: Step 2: Transactional Ticket Checkout
    Customer ->> Laravel: HTTP POST /api/orders (ticket_id, quantity, seat_number)
    rect rgb(240, 240, 240)
        Note over Laravel: DB Transaction Start
        Laravel ->> Laravel: Pessimistic Lock: SELECT FOR UPDATE on tickets
        Laravel ->> Laravel: Validate Ticket Stock & Wallet Balance
        Laravel ->> Laravel: Decrement stock & Deduct wallet balance
        Laravel ->> Laravel: Create Order (status: pending, expires_at: 10m)
        Laravel ->> Laravel: Record Ledger Transaction (type: payment)
        Note over Laravel: DB Transaction Commit
    end
    Laravel -->> Customer: JSON Response: Order created (pending payment)

    Note over Customer, Node: Step 3: Payment Hook & Commission Distribution
    Customer ->> Laravel: HTTP POST /api/webhooks/payment (transaction_id, order_id, amount)
    Laravel ->> Redis: GET payment_processed:transactionId
    alt Idempotency Check: Transaction already processed
        Redis -->> Laravel: Status: completed
        Laravel -->> Customer: JSON: Status 200 (Success - Idempotent)
    else Transaction New
        Laravel ->> Redis: SET payment_processed:transactionId "processing" EX 60 NX
        rect rgb(240, 240, 240)
            Note over Laravel: DB Transaction Start
            Laravel ->> Laravel: Update Order status to "paid"
            Laravel ->> Laravel: Lock & credit F1 Referrer Wallet (+5% commission)
            Laravel ->> Laravel: Record F1 Commission & Wallet Ledger entries
            Laravel ->> Laravel: Lock & credit F2 Referrer Wallet (+2% commission)
            Laravel ->> Laravel: Record F2 Commission & Wallet Ledger entries
            Note over Laravel: DB Transaction Commit
        end
        Laravel ->> Redis: SET payment_processed:transactionId "completed" EX 86400
        Laravel ->> Node: HTTP POST /api/seats/confirm (ticketId, seatNumber)
        Node ->> Node: Update Seat status to "booked" (Postgres)
        Node ->> Redis: DEL seat_lock:ticketId:seatNumber
        Node ->> Customer: Broadcast WebSocket Event: "seat_updated" (booked)
        Laravel -->> Customer: JSON Response: Webhook processed successfully
    end
```

---

## Key Backend Engineering Features

1. **Pessimistic Locking (SELECT FOR UPDATE)**
   Prevents overbooking in race conditions. When checkout is called, a DB transaction locks the ticket row, ensuring stock and wallet balances are verified and deducted atomically.
2. **Double-Entry Wallet Ledger & Multi-Tier Affiliate Engine**
   Tracks wallet balances via a transaction log (`transactions`). All wallet adjustments (purchases, F1 direct 5% commissions, and F2 indirect 2% commissions) are recorded atomically to prevent data discrepancies.
3. **API Payment Idempotency & Distributed Lock**
   Payment webhooks are guarded against network retries or double processing. Uses Redis as a distributed lock during execution and stores transaction statuses with a 24-hour expiration key to guarantee idempotent execution.
4. **Partner API Cache-Aside (Redis)**
   Synchronizes ticket details from external partner systems through an Artisan Console Command (`php artisan tickets:sync`), caching the models in Redis to guarantee ultra-fast response times.

---

## Technology Stack

*   **Framework:** Laravel 12 (PHP 8.4+)
*   **Environment Orchestration:** Laravel Sail (Docker Compose)
*   **Primary Database:** MySQL 8.4
*   **Caching & Locking Layer:** Redis
*   **Authentication:** Laravel Sanctum (Token-based)

---

## Installation & Setup Guide

### Prerequisites
*   Docker & Docker Desktop installed.

### Start the Laravel Environment
1. Clone the project and navigate to the directory:
   ```bash
   cd travel-distribution-core
   ```
2. Copy the example environment file:
   ```bash
   cp .env.example .env
   ```
3. Run Composer install using a temporary container to download dependencies:
   ```bash
   docker run --rm \
       -u "$(id -u):$(id -g)" \
       -v "$(pwd):/var/www/html" \
       -w /var/www/html \
       laravelsail/php84-composer:latest \
       composer install --ignore-platform-reqs
   ```
4. Start the application services using Laravel Sail:
   ```bash
   ./vendor/bin/sail up -d
   ```
5. Generate the application encryption key:
   ```bash
   ./vendor/bin/sail artisan key:generate
   ```
6. Run database migrations and seed default users, wallets, and tickets:
   ```bash
   ./vendor/bin/sail artisan migrate:fresh --seed
   ```
7. Sync travel tickets from the simulated partner API (populates DB and seeds Redis Cache):
   ```bash
   ./vendor/bin/sail artisan tickets:sync
   ```

---

## Step-by-Step API Testing Walkthrough

The seeder initializes default test accounts. We will use the following default profiles for testing:
*   **Buyer Collaborator (F0):** Account with referrer **F1 Agent** (which in turn refers to **F2 Agent**). Both F1 and F2 agents have their wallets initialized.
*   **Access Token:** We will log in to obtain the bearer token for F0.

### Step 1: Login to Obtain Bearer Token
Execute the following request to log in as the Collaborator F0 (represented by email `collaborator@example.com` or one of the seeded accounts):
```bash
curl -X POST http://localhost/api/login \
     -H "Content-Type: application/json" \
     -H "Accept: application/json" \
     -d '{"email": "collaborator@example.com", "password": "password"}'
```
*Take note of the `"token"` value from the response.*

### Step 2: Place an Order (Checkout with Seat Reservation)
Simulate ordering 2 tickets and reserving seat `A05` (representing the seat selected on the real-time map):
```bash
curl -X POST http://localhost/api/orders \
     -H "Authorization: Bearer <YOUR_ACCESS_TOKEN>" \
     -H "Content-Type: application/json" \
     -H "Accept: application/json" \
     -d '{"ticket_id": 1, "quantity": 2, "seat_number": "A05"}'
```
*This locks the ticket stock and collaborator balance in a database transaction, returning an Order ID (e.g., `1`) with status `pending`.*

### Step 3: Trigger the Payment Webhook (Idempotency Test)
Simulate the bank payment notification completing the transaction. This distributes a 5% commission to the F1 agent, 2% to the F2 agent, updates the order status to `paid`, and triggers the real-time seat booking callback:
```bash
curl -X POST http://localhost/api/webhooks/payment \
     -H "Content-Type: application/json" \
     -H "Accept: application/json" \
     -d '{"transaction_id": "TX_BANK_9999", "order_id": 1, "amount": 3000000.00}'
```
*Expected response: Status `200` indicating paid status and commission distribution completed.*

### Step 4: Re-Trigger the Webhook (Idempotency Verification)
Execute the exact same webhook request:
```bash
curl -X POST http://localhost/api/webhooks/payment \
     -H "Content-Type: application/json" \
     -H "Accept: application/json" \
     -d '{"transaction_id": "TX_BANK_9999", "order_id": 1, "amount": 3000000.00}'
```
*Expected response: Status `200` returning `Transaction has already been processed successfully (Idempotent).` no double payouts occur.*

---

## Running Test Suites
To run the automated PHPUnit verification tests validating the database locks, commission ledger updates, and Redis webhooks:
```bash
./vendor/bin/sail test
```
