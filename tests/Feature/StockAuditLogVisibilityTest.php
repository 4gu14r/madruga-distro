<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StockAuditLogVisibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_stock_creation_and_update_events_are_hidden_but_deletions_remain_visible(): void
    {
        $viewer = User::factory()->create([
            'email_verified_at' => now(),
        ]);

        $createdId = $this->createStockActivity('created');
        $updatedId = $this->createStockActivity('updated');
        $deletedId = $this->createStockActivity('deleted');

        $this->actingAs($viewer)
            ->get(route('admin.audit-logs.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/AuditLogs/Index')
                ->where('logs.total', 1)
                ->has('logs.data', 1)
                ->where('logs.data.0.id', $deletedId));

        $this->actingAs($viewer)
            ->get(route('admin.audit-logs.show', $createdId))
            ->assertNotFound();

        $this->actingAs($viewer)
            ->get(route('admin.audit-logs.show', $updatedId))
            ->assertNotFound();

        $this->actingAs($viewer)
            ->get(route('admin.audit-logs.show', $deletedId))
            ->assertOk();
    }

    private function createStockActivity(string $description): int
    {
        $timestamp = now()->toDateTimeString();

        return DB::table('activity_log')->insertGetId([
            'log_name' => 'stock',
            'description' => $description,
            'subject_type' => \App\Models\Stock::class,
            'subject_id' => 42,
            'properties' => json_encode([], JSON_THROW_ON_ERROR),
            'attribute_changes' => json_encode([], JSON_THROW_ON_ERROR),
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
    }
}
