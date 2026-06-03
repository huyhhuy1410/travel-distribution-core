<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wallet_id')->constrained('wallets')->onDelete('cascade')->comment('Wallet ID associated with transaction');
            $table->decimal('amount', 15, 2)->comment('Transaction amount (+ for credit, - for debit)');
            $table->string('type', 50)->comment('deposit, withdraw, payment, commission, refund');
            $table->foreignId('reference_id')->nullable()->constrained('orders')->onDelete('set null')->comment('Associated Order ID if applicable');
            $table->text('description')->nullable()->comment('Detailed transaction description');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
