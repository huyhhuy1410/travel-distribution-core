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
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->onDelete('set null')->comment('ID of the user who booked');
            $table->foreignId('ticket_id')->constrained('tickets')->onDelete('restrict')->comment('ID of the booked ticket');
            $table->integer('quantity')->comment('Quantity purchased');
            $table->decimal('total_amount', 15, 2)->comment('Total order value');
            $table->string('status', 50)->default('pending')->comment('pending, paid, cancelled, refunded');
            $table->timestamp('expires_at')->nullable()->comment('Temporary reservation expiry (default 10 minutes)');
            $table->string('seat_number', 50)->nullable()->comment('Reserved seat number (e.g., A05)');
            $table->timestamps();
            
            // Add optimal indexes for cron jobs to scan expired reservations
            $table->index('status');
            $table->index('expires_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
