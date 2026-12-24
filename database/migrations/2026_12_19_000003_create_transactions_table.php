<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->string('token')->unique();
            $table->foreignId('seller_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('buyer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            // Agreement snapshot: copied from the product at creation time,
            // so the agreed price/terms never change if the product is edited later.
            $table->string('title');
            $table->text('description');
            $table->decimal('amount', 10, 2);
            $table->date('expected_delivery_date');
            $table->text('conditions')->nullable();
            $table->enum('status', [
                'pending_agreement', // waiting for buyer to accept / reject
                'rejected',
                'awaiting_payment',
                'paid',              // demo payment held
                'shipped',
                'disputed',
                'completed',         // OTP confirmed, demo payment released
                'cancelled',
            ])->default('pending_agreement');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
