# Travel Distribution Core (Laravel 12 Backend API)

> **High-Reliability B2B Travel Ticket Distribution & Ledger Engine**  
> *A concurrency-safe Laravel 12 RESTful API featuring pessimistic database locking, double-entry wallet ledgering, and Redis-backed payment idempotency.*

[![PHP](https://img.shields.io/badge/PHP-8.3%2B-777BB4?style=flat-square&logo=php&logoColor=white)](https://php.net)
[![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20?style=flat-square&logo=laravel&logoColor=white)](https://laravel.com)
[![MySQL](https://img.shields.io/badge/MySQL-8.4-4479A1?style=flat-square&logo=mysql&logoColor=white)](https://mysql.com)
[![Redis](https://img.shields.io/badge/Redis-Cache%20%26%20Locks-DC382D?style=flat-square&logo=redis&logoColor=white)](https://redis.io)

---

## 📌 Origin & System Motivation

This project is an **independent technical rearchitecture** inspired by real-world B2B travel distribution workflows previously built in agency environments. In traditional travel ticketing platforms, concurrent partner purchases during high-demand campaigns frequently cause **race conditions, overbooking, double-spending, and commission miscalculations**.

**Travel Distribution Core** solves these critical transactional challenges by implementing:
1. **Pessimistic Database Locking (`SELECT ... FOR UPDATE`)**: Atomically locks ticket stock and wallet rows during checkout.
2. **Double-Entry Wallet & Commission Ledger**: Enforces financial balance integrity for multi-tier collaborators (F1/F2 referral tiers).
3. **Redis Payment Webhook Idempotency**: Prevents duplicate bank notifications from causing double payouts.
4. **Integration Boundary**: Designed to pair seamlessly with [`ticket-realtime-hub`](../ticket-realtime-hub/) for real-time WebSocket seat-map holds.

---

## 📐 System Architecture & Integration Flow

The sequence diagram below demonstrates the end-to-end transactional flow between **Travel Distribution Core** (Laravel 12), **Redis Cache/Locks**, and the companion **Ticket Real-time Hub** (Node.js/Socket.io):

```mermaid
sequenceDiagram
    autonumber
    actor Agent as Partner / Collaborator (F0)
    participant Laravel as Travel Distribution Core (Port 80)
    participant Redis as Redis Cache & Locks (Port 6379)
    participant Node as Ticket Real-time Hub (Port 3000)

    Note over Agent, Node: Phase 1: Real-time Temporary Seat Hold
    Agent ->> Node: POST /api/seats/reserve {ticketId, seatNumber, userId}
    Node ->> Redis: SET seat_lock:ticketId:seatNumber EX 300 NX
    alt Lock Acquired
        Redis -->> Node: Lock OK (5-min TTL)
        Node ->> Node: Update Seat status to "reserved" (PostgreSQL)
        Node -->> Agent: 200 OK (Seat Reserved)
        Node ->> Agent: Broadcast WebSocket: "seat_updated" (reserved)
    else Lock Failed
        Redis -->> Node: Lock Denied
        Node -->> Agent: 409 Conflict (Seat Already Held)
    end

    Note over Agent, Node: Phase 2: Atomic Checkout & Order Creation
    Agent ->> Laravel: POST /api/orders {ticket_id, quantity, seat_number}
    rect rgb(240, 248, 255)
        Note over Laravel: Database Transaction Start
        Laravel ->> Laravel: Pessimistic Lock: SELECT ... FOR UPDATE on tickets & wallets
        Laravel ->> Laravel: Verify Ticket Stock & Collaborator Balance
        Laravel ->> Laravel: Decrement stock & Deduct wallet balance
        Laravel ->> Laravel: Create Order (status: pending) & Ledger Entry
        Note over Laravel: Database Transaction Commit
    end
    Laravel -->> Agent: 201 Created (Order Pending Payment)

    Note over Agent, Node: Phase 3: Payment Webhook & Commission Distribution
    Agent ->> Laravel: POST /api/webhooks/payment {transaction_id, order_id, amount}
    Laravel ->> Redis: GET payment_processed:transactionId
    alt Webhook Already Processed (Idempotent)
        Redis -->> Laravel: Status: completed
        Laravel -->> Agent: 200 OK (Already Processed)
    else First-Time Webhook Notification
        Laravel ->> Redis: SET payment_processed:transactionId "processing" EX 60 NX
        rect rgb(240, 255, 240)
            Note over Laravel: Database Transaction Start
            Laravel ->> Laravel: Update Order status to "paid"
            Laravel ->> Laravel: Lock & Credit F1 Referrer Wallet (+5% Commission)
            Laravel ->> Laravel: Lock & Credit F2 Referrer Wallet (+2% Commission)
            Laravel ->> Laravel: Record Audit Ledger Entries for F1/F2
            Note over Laravel: Database Transaction Commit
        end
        Laravel ->> Redis: SET payment_processed:transactionId "completed" EX 86400
        Laravel ->> Node: POST /api/seats/confirm {ticketId, seatNumber}
        Node ->> Node: Update Seat status to "booked" (PostgreSQL)
        Node ->> Redis: DEL seat_lock:ticketId:seatNumber
        Node ->> Agent: Broadcast WebSocket: "seat_updated" (booked)
        Laravel -->> Agent: 200 OK (Order Paid & Commissions Distributed)
    end
```

---

## 🚀 Quick Start (3-Minute Local Setup)

### Prerequisites
* [Docker Desktop](https://www.docker.com/products/docker-desktop/) installed and running.

### 1-Command Setup (Docker / Laravel Sail)

```bash
# 1. Clone the repository and navigate into it
git clone https://github.com/huyhhuy1410/travel-distribution-core.git
cd travel-distribution-core

# 2. Copy the environment file
cp .env.example .env

# 3. Install composer dependencies & start containers
docker run --rm \
    -u "$(id -u):$(id -g)" \
    -v "$(pwd):/var/www/html" \
    -w /var/www/html \
    laravelsail/php84-composer:latest \
    composer install --ignore-platform-reqs

# 4. Spin up Docker services (Laravel, MySQL, Redis)
./vendor/bin/sail up -d

# 5. Generate app key, run database migrations, seed default data & sync tickets
./vendor/bin/sail artisan key:generate
./vendor/bin/sail artisan migrate:fresh --seed
./vendor/bin/sail artisan tickets:sync
```

✅ **Success Signal:** Visit `http://localhost/api/health` or run the cURL walkthrough below!

---

## 🛠️ Step-by-Step API Testing Walkthrough

Default seeded test accounts:
* **Collaborator (F0)**: `collaborator@example.com` / `password` (has F1 and F2 upline referrers).

### Step 1: Login & Obtain Bearer Token
```bash
curl -X POST http://localhost/api/login \
     -H "Content-Type: application/json" \
     -H "Accept: application/json" \
     -d '{"email": "collaborator@example.com", "password": "password"}'
```
*Save the returned `"token"` for authorization in subsequent requests.*

### Step 2: Create a Ticket Order (Pessimistic Lock Checkout)
```bash
curl -X POST http://localhost/api/orders \
     -H "Authorization: Bearer <YOUR_BEARER_TOKEN>" \
     -H "Content-Type: application/json" \
     -H "Accept: application/json" \
     -d '{"ticket_id": 1, "quantity": 2, "seat_number": "A05"}'
```
*Locks ticket stock and wallet balance atomically, returning Order ID `1` with status `pending`.*

### Step 3: Trigger Payment Webhook (Commission Distribution)
```bash
curl -X POST http://localhost/api/webhooks/payment \
     -H "Content-Type: application/json" \
     -H "Accept: application/json" \
     -d '{"transaction_id": "TX_BANK_9999", "order_id": 1, "amount": 3000000}'
```
*Executes atomic commission distribution (5% F1, 2% F2) and marks order as `paid`.*

### Step 4: Re-Trigger Webhook (Verify Payment Idempotency)
```bash
curl -X POST http://localhost/api/webhooks/payment \
     -H "Content-Type: application/json" \
     -H "Accept: application/json" \
     -d '{"transaction_id": "TX_BANK_9999", "order_id": 1, "amount": 3000000}'
```
*Returns `200 OK` with `Transaction has already been processed successfully (Idempotent)` — zero double payouts.*

---

## 🧪 Running Automated Test Suites

The repository contains automated **PHPUnit** test suites verifying pessimistic locking, wallet ledger balances, and payment idempotency.

```bash
./vendor/bin/sail test
```

---

## 📂 Repository Directory Layout

```text
travel-distribution-core/
├── app/
│   ├── Console/Commands/  # Artisan sync commands (tickets:sync)
│   ├── Http/Controllers/  # Auth, Order, & Payment Webhook controllers
│   ├── Models/            # User, Ticket, Order, Wallet, Transaction models
│   └── Services/          # Ledger engine, commission logic & Redis lock handlers
├── database/
│   ├── migrations/        # Tables for tickets, orders, wallets, & transactions
│   └── seeders/           # Default F0/F1/F2 test users & ticket inventory
├── routes/
│   └── api.php            # REST API endpoints & Sanctum auth routes
└── tests/
    └── Feature/           # PHPUnit feature tests for locks & idempotency
```

---

## 🛡️ Security & Reliability Architecture

* **Transaction Safety**: All multi-table balance and inventory updates are wrapped inside `DB::transaction()` blocks.
* **Idempotency Guard**: Distributed Redis locks prevent webhook race conditions from processing duplicate bank payloads.
* **Authentication**: Token-based security via **Laravel Sanctum**.
* **Financial Integrity**: All ledger amounts and commissions are recorded in integer currency units (VND) to eliminate floating-point precision loss.

---

## 🤝 Contributing

Contributions, bug reports, and feature proposals are welcome! Feel free to open an issue or submit a Pull Request.

---

## 📄 License & Provenance Notice

This repository is an **independent open-source project** created by Vo Quang Huy for technical demonstration purposes. It does not contain any proprietary source code, confidential business data, or credentials from third-party employers.
