<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained('payments')->restrictOnDelete();
            $table->string('paymob_intention_id')->nullable()->index();
            $table->string('paymob_order_id')->nullable()->index();
            $table->string('paymob_transaction_id')->nullable()->index();
            $table->integer('amount_minor_units');
            $table->string('currency')->default('EGP');
            $table->string('status')->default('initiating'); // initiating, pending, authorized, captured, failed, canceled, voided, expired
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('callback_received_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_attempts');
    }
};
