<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add product-level package conversions and preserve known catalog quantities.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->foreignId('pack_product_id')
                ->nullable()
                ->after('category_id')
                ->constrained('products')
                ->nullOnDelete();

            $table->unsignedInteger('units_per_pack')->nullable()->after('pack_product_id');
            $table->unique('pack_product_id');
        });

        // These are the conversion quantities already established by the previous catalog rules.
        // Unknown package sizes are deliberately left unconfigured instead of being guessed.
        $knownConversions = [
            ['Pack Heineken 330ml', 'Heineken Long Neck 330ml', 6],
            ['Caixinha Heineken Lata 269ml', 'Heineken Lata 269ml', 8],
            ['Caixinha Budweiser 269ml (8 latas)', 'Budweiser lata 269ml', 8],
            ['Caixinha Original lata 269ml', 'Original lata 269ml', 15],
            ['Caixinha Antarctica lata 269ml', 'Antarctica lata 269ml', 15],
            ['Caixinha Brahma Chopp 269ml', 'Brahma Chopp lata 269ml', 15],
            ['Caixinha Amstel lata 269ml', 'Amstel lata 269ml', 12],
            ['Caixinha Amstel lata 350ml', 'Amstel lata 350ml', 12],
        ];

        foreach ($knownConversions as [$packName, $unitName, $quantity]) {
            $packId = DB::table('products')
                ->where('name', $packName)
                ->whereNull('deleted_at')
                ->value('id');

            $unitId = DB::table('products')
                ->where('name', $unitName)
                ->whereNull('deleted_at')
                ->value('id');

            if (! $packId || ! $unitId) {
                continue;
            }

            DB::table('products')
                ->where('id', $unitId)
                ->whereNull('pack_product_id')
                ->update([
                    'pack_product_id' => $packId,
                    'units_per_pack' => $quantity,
                ]);
        }
    }

    /**
     * Reverse the package conversion columns.
     */
    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropUnique('products_pack_product_id_unique');
            $table->dropConstrainedForeignId('pack_product_id');
            $table->dropColumn('units_per_pack');
        });
    }
};
