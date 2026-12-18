<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AuditLogSortingTest extends TestCase
{
    use RefreshDatabase;

    private User $viewer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->viewer = User::factory()->create([
            'email_verified_at' => now(),
        ]);
    }

    public function test_id_sort_orders_the_complete_result_set_before_pagination(): void
    {
        $ids = [];

        foreach (range(1, 12) as $index) {
            $ids[] = $this->createActivity(
                logName: 'default',
                description: 'created',
                properties: ['user_name' => "User {$index}"],
                createdAt: now()->subMinutes(13 - $index),
            );
        }

        $this->actingAs($this->viewer)
            ->get(route('admin.audit-logs.index', [
                'sort' => 'id',
                'direction' => 'asc',
                'page' => 1,
                'perPage' => 10,
            ]))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/AuditLogs/Index')
                ->where('logs.total', 12)
                ->where('logs.current_page', 1)
                ->has('logs.data', 10)
                ->where('logs.data.0.id', $ids[0])
                ->where('logs.data.9.id', $ids[9]));

        $this->actingAs($this->viewer)
            ->get(route('admin.audit-logs.index', [
                'sort' => 'id',
                'direction' => 'asc',
                'page' => 2,
                'perPage' => 10,
            ]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('logs.current_page', 2)
                ->has('logs.data', 2)
                ->where('logs.data.0.id', $ids[10])
                ->where('logs.data.1.id', $ids[11]));

        $this->actingAs($this->viewer)
            ->get(route('admin.audit-logs.index', [
                'sort' => 'id',
                'direction' => 'desc',
                'page' => 1,
                'perPage' => 10,
            ]))
            ->assertInertia(fn (Assert $page) => $page
                ->has('logs.data', 10)
                ->where('logs.data.0.id', $ids[11])
                ->where('logs.data.9.id', $ids[2]));
    }

    public function test_user_sort_matches_the_displayed_name_and_preserves_fallbacks(): void
    {
        $names = [
            'Zoe',
            'Maria',
            'Carlos',
            'Ana',
            'Beatriz',
            'Yuri',
            'Joao',
            'Bruno',
            'Pedro',
            'Camila',
            'Diana',
            'Felipe',
        ];

        foreach ($names as $index => $name) {
            $this->createActivity(
                logName: 'default',
                description: 'updated',
                properties: ['user_name' => $name],
                createdAt: now()->subMinutes(12 - $index),
            );
        }

        $relationFallback = User::factory()->create(['name' => 'Aaron Relation']);

        $this->createActivity(
            logName: 'default',
            description: 'created',
            properties: [],
            causerId: $relationFallback->id,
            createdAt: now()->subSecond(),
        );

        $this->createActivity(
            logName: 'default',
            description: 'deleted',
            properties: [],
            createdAt: now(),
        );

        $this->actingAs($this->viewer)
            ->get(route('admin.audit-logs.index', [
                'sort' => 'user',
                'direction' => 'asc',
                'page' => 1,
                'perPage' => 20,
            ]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('logs.total', 14)
                ->has('logs.data', 14)
                ->where('logs.data.0.user', 'Aaron Relation')
                ->where('logs.data.1.user', 'Ana')
                ->where('logs.data.11.user', 'system')
                ->where('logs.data.12.user', 'Yuri')
                ->where('logs.data.13.user', 'Zoe'));
    }

    public function test_action_and_date_sorts_use_displayed_values_and_stable_tie_breaking(): void
    {
        $actions = [
            'updated',
            'auth',
            'deleted',
            'created',
            'updated',
            'auth',
            'deleted',
            'created',
            'updated',
            'auth',
            'deleted',
            'created',
        ];

        $ids = [];

        foreach ($actions as $index => $action) {
            $ids[] = $this->createActivity(
                logName: $action === 'auth' ? 'auth' : 'default',
                description: $action === 'auth' ? 'login' : $action,
                properties: ['user_name' => "User {$index}"],
                createdAt: now()->subMinutes(12 - $index),
            );
        }

        $this->actingAs($this->viewer)
            ->get(route('admin.audit-logs.index', [
                'sort' => 'action',
                'direction' => 'asc',
                'page' => 1,
                'perPage' => 20,
            ]))
            ->assertInertia(fn (Assert $page) => $page
                ->has('logs.data', 12)
                ->where('logs.data.0.action', 'auth')
                ->where('logs.data.0.id', $ids[9])
                ->where('logs.data.1.id', $ids[5])
                ->where('logs.data.2.id', $ids[1])
                ->where('logs.data.3.action', 'created'));

        $this->actingAs($this->viewer)
            ->get(route('admin.audit-logs.index', [
                'sort' => 'created_at',
                'direction' => 'asc',
                'page' => 1,
                'perPage' => 20,
            ]))
            ->assertInertia(fn (Assert $page) => $page
                ->has('logs.data', 12)
                ->where('logs.data.0.id', $ids[0])
                ->where('logs.data.11.id', $ids[11]));
    }

    private function createActivity(
        string $logName,
        string $description,
        array $properties,
        ?int $causerId = null,
        ?Carbon $createdAt = null,
    ): int {
        $timestamp = ($createdAt ?? now())->toDateTimeString();

        return DB::table('activity_log')->insertGetId([
            'log_name' => $logName,
            'description' => $description,
            'causer_type' => $causerId === null ? null : User::class,
            'causer_id' => $causerId,
            'properties' => json_encode($properties, JSON_THROW_ON_ERROR),
            'attribute_changes' => json_encode([], JSON_THROW_ON_ERROR),
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
    }
}
