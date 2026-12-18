<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_connections', function (Blueprint $table): void {
            $table->id();
            $table->string('connection_key', 32)->unique();
            $table->text('chat_id')->nullable();
            $table->foreignId('linked_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('connected_at')->nullable();
            $table->timestamps();
        });

        Schema::create('telegram_link_tokens', function (Blueprint $table): void {
            $table->id();
            $table->char('token_hash', 64)->unique();
            $table->foreignId('requested_by_user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('expires_at')->index();
            $table->timestamp('used_at')->nullable();
            $table->text('pending_chat_id')->nullable();
            $table->timestamp('pending_at')->nullable();
            $table->timestamps();

            $table->index(['requested_by_user_id', 'pending_at']);
        });

        Schema::create('stock_low_stock_alert_states', function (Blueprint $table): void {
            $table->foreignId('stock_id')->primary()->constrained('stocks')->cascadeOnDelete();
            $table->boolean('is_low_stock')->default(false);
            $table->timestamps();
        });

        // Seed the state table from the stock rows that already exist so the first
        // post-deployment edit does not create a false "entered low stock" alert.
        $now = now();

        DB::table('stocks')
            ->select(['id', 'quantity', 'deleted_at'])
            ->orderBy('id')
            ->chunkById(500, function ($stocks) use ($now): void {
                $rows = $stocks->map(fn ($stock) => [
                    'stock_id' => $stock->id,
                    'is_low_stock' => $stock->deleted_at === null && (int) $stock->quantity <= 5,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all();

                if ($rows !== []) {
                    DB::table('stock_low_stock_alert_states')->insertOrIgnore($rows);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_low_stock_alert_states');
        Schema::dropIfExists('telegram_link_tokens');
        Schema::dropIfExists('telegram_connections');
    }
};
