<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Observação geral da movimentação (obrigatória no tipo ADJUSTMENT).
     */
    public function up(): void
    {
        Schema::table('transitions', function (Blueprint $table) {
            $table->text('notes')->nullable()->after('supplier_id');
        });
    }

    public function down(): void
    {
        Schema::table('transitions', function (Blueprint $table) {
            $table->dropColumn('notes');
        });
    }
};
