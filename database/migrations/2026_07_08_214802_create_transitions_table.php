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
        Schema::create('transitions', function (Blueprint $table) {
            $table->id();
$table->enum('type', ['PURCHASE', 'SALE', 'RETURN', 'TRANSFER', 'ADJUSTMENT'])->default('PURCHASE');
$table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
$table->decimal('subtotal', 10, 2);
$table->softDeletes();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transitions');
    }
};
