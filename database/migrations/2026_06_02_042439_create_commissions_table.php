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
        Schema::create('commissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->onDelete('cascade')->comment('Order ID that generated the commission');
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade')->comment('Recipient user ID of the commission (F1 or F2)');
            $table->decimal('amount', 15, 2)->comment('Allocated commission amount');
            $table->integer('level')->comment('Commission tier level (1 = Direct F1, 2 = Indirect F2)');
            $table->timestamps();
            
            // Multi-column unique constraint to prevent duplicate commission distribution per tier level
            $table->unique(['order_id', 'user_id', 'level'], 'unique_order_commission');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('commissions');
    }
};
