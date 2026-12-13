<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * - direction: sentido do item em movimentações do tipo ADJUSTMENT (IN = entrada, OUT = saída).
     *   Itens já existentes ficam como IN, que é como o observer sempre os tratou.
     * - parent_item_id: liga o item de um componente à linha do combo que o gerou.
     * - affects_stock: false na linha do combo (que só carrega o preço comercial);
     *   a baixa de estoque é feita pelas linhas dos componentes.
     */
    public function up(): void
    {
        Schema::table('transition_items', function (Blueprint $table) {
            $table->string('direction', 3)->default('IN')->after('quantity');
            $table->unsignedBigInteger('parent_item_id')->nullable()->after('transition_id');
            $table->boolean('affects_stock')->default(true)->after('unit_price');

            $table->index('parent_item_id');
        });
    }

    public function down(): void
    {
        Schema::table('transition_items', function (Blueprint $table) {
            $table->dropIndex(['parent_item_id']);
            $table->dropColumn(['direction', 'parent_item_id', 'affects_stock']);
        });
    }
};
