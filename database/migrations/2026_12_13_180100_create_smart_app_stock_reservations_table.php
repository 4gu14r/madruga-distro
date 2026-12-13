<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('smart_app_stock_reservations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('smart_app_order_id')
                ->constrained('smart_app_orders')
                ->cascadeOnDelete();
            $table->foreignId('product_id')
                ->constrained('products')
                ->cascadeOnDelete();
            $table->unsignedInteger('quantity');
            $table->timestamps();

            $table->unique(
                ['smart_app_order_id', 'product_id'],
                'smart_app_stock_reservation_order_product_unique'
            );
            $table->index('product_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('smart_app_stock_reservations');
    }
};
