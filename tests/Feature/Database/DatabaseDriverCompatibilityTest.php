<?php

namespace Tests\Feature\Database;

use App\Services\Dashboard\DashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseDriverCompatibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_aggregations_run_on_the_selected_database_driver(): void
    {
        $driver = DB::connection()->getDriverName();

        $this->assertContains($driver, ['sqlite', 'pgsql']);

        $dashboard = app(DashboardService::class)->build();

        $this->assertArrayHasKey('kpis', $dashboard);
        $this->assertCount(7, $dashboard['revenue']['weekly']['labels']);
        $this->assertCount(6, $dashboard['revenue']['monthly']['labels']);
        $this->assertSame(0, $dashboard['kpis']['low_stock_count']);
    }

    public function test_text_search_cast_is_supported_by_the_selected_database_driver(): void
    {
        DB::table('users')->insert([
            'name' => 'PostgreSQL Compatibility Check',
            'email' => 'database-compatibility@example.test',
            'password' => bcrypt('not-a-real-password'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $match = DB::table('users')
            ->whereRaw('LOWER(CAST(name AS TEXT)) LIKE LOWER(?)', ['%compatibility%'])
            ->exists();

        $this->assertTrue($match);
    }

    public function test_audit_log_user_sort_expression_supports_postgresql_json_fields(): void
    {
        DB::table('activity_log')->insert([
            'log_name' => 'auth',
            'description' => 'login',
            'subject_type' => null,
            'subject_id' => null,
            'causer_type' => null,
            'causer_id' => null,
            'event' => null,
            'properties' => json_encode(['user_name' => 'Compatibility User']),
            'batch_uuid' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $row = DB::table('activity_log')
            ->leftJoin('users', 'activity_log.causer_id', '=', 'users.id')
            ->select('activity_log.*')
            ->orderByRaw("COALESCE(users.name, activity_log.properties->>'user_name') ASC")
            ->first();

        $this->assertNotNull($row);
    }
}
