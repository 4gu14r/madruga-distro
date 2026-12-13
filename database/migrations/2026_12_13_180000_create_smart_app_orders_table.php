<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('smart_app_orders', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->string('payment_description', 80)->unique();
            $table->foreignId('personal_access_token_id')
                ->nullable()
                ->constrained('personal_access_tokens')
                ->nullOnDelete();
            $table->string('idempotency_key', 100);
            $table->string('status', 40)->default('awaiting_payment')->index();
            $table->decimal('amount', 10, 2);
            $table->json('items');
            $table->timestamp('expires_at')->index();
            $table->foreignId('transition_id')
                ->nullable()
                ->constrained('transitions')
                ->nullOnDelete();
            $table->string('payment_id')->nullable()->unique();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['personal_access_token_id', 'idempotency_key'],
                'smart_app_orders_token_idempotency_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('smart_app_orders');
    }
};
