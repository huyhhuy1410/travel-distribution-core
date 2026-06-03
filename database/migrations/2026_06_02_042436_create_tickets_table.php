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
        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->string('title', 255)->comment('Travel ticket/tour title');
            $table->text('description')->nullable()->comment('Detailed description of the tour/ticket');
            $table->decimal('original_price', 15, 2)->comment('Original supplier price');
            $table->decimal('agent_price', 15, 2)->comment('Selling price for Agents');
            $table->decimal('collaborator_price', 15, 2)->comment('Selling price for Collaborators');
            $table->integer('stock')->default(0)->comment('Remaining ticket stock quantity');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tickets');
    }
};
