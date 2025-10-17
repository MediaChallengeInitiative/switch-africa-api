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
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_id')->unique();
            $table->string('external_transaction_id')->nullable();
            $table->enum('type', ['subscription', 'donation', 'premium_content', 'advertisement', 'merchandise']);
            $table->enum('method', ['mobile_money', 'card', 'bank_transfer', 'crypto']);
            $table->enum('provider', [
                'mtn_momo',
                'airtel_money',
                'orange_money',
                'vodacom_mpesa',
                'tigo_pesa',
                'ecocash',
                'mpesa',
                'stripe',
                'paypal',
                'flutterwave',
                'paystack'
            ]);
            $table->enum('status', ['pending', 'processing', 'completed', 'failed', 'cancelled', 'refunded'])->default('pending');
            $table->decimal('amount', 15, 2);
            $table->string('currency', 3)->default('USD');
            $table->decimal('fee', 15, 2)->nullable();
            $table->text('description')->nullable();
            $table->json('metadata')->nullable();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('phone_number', 20)->nullable();
            $table->string('reference')->nullable();
            $table->text('failure_reason')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamps();

            // Performance indexes
            $table->index(['user_id', 'status']);
            $table->index(['status', 'created_at']);
            $table->index(['type', 'status']);
            $table->index(['method', 'status']);
            $table->index(['provider', 'status']);
            $table->index(['currency', 'status']);
            $table->index(['phone_number']);
            $table->index(['external_transaction_id']);
            $table->index(['completed_at']);
            $table->index(['created_at']);

            // Composite indexes for reporting
            $table->index(['provider', 'currency', 'completed_at']);
            $table->index(['amount', 'currency', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};