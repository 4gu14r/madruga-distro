<?php

declare(strict_types=1);

use Aguiar\LaravelAiDemoData\Models\DemoDataRun;
use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

/**
 * Run an Artisan command and fail with its console output when it returns an error.
 *
 * @param array<string, bool|int|string> $arguments
 */
function runIntegrationCommand(string $command, array $arguments = []): void
{
    fwrite(STDOUT, "\n>>> php artisan {$command}\n");

    $exitCode = Artisan::call($command, $arguments);
    $output = Artisan::output();

    if ($output !== '') {
        fwrite(STDOUT, $output);
    }

    if ($exitCode !== 0) {
        throw new RuntimeException("Artisan command '{$command}' failed with exit code {$exitCode}.");
    }
}

/**
 * @param array<class-string, int> $expected
 */
function assertModelCounts(array $expected, string $phase): void
{
    foreach ($expected as $modelClass => $count) {
        $actual = $modelClass::query()->count();

        if ($actual !== $count) {
            throw new RuntimeException(
                "{$phase}: expected {$count} {$modelClass} row(s), found {$actual}.",
            );
        }
    }
}

function runIntegration(): void
{
    if (! app()->environment('testing')) {
        throw new RuntimeException('Refusing to run the integration test outside APP_ENV=testing.');
    }

    $connectionName = (string) config('database.default');
    $connection = (array) config("database.connections.{$connectionName}", []);

    if (
        $connectionName !== 'pgsql'
        || ($connection['database'] ?? null) !== 'madruga_test'
        || ($connection['search_path'] ?? null) !== 'app'
        || ($connection['host'] ?? null) !== '127.0.0.1'
    ) {
        throw new RuntimeException(
            'Refusing to run: this test requires the isolated PostgreSQL database madruga_test on 127.0.0.1 with search_path=app.',
        );
    }

    DB::connection()->getPdo();

    $expectedCounts = [
        Category::class => 1,
        Supplier::class => 1,
        Product::class => 3,
    ];

    // Create the application and package tables before querying any model table.
    runIntegrationCommand('migrate', ['--force' => true]);

    assertModelCounts([
        Category::class => 0,
        Supplier::class => 0,
        Product::class => 0,
    ], 'Precondition');

    runIntegrationCommand('demo-data:install', ['--provider' => 'faker']);

    $discoveryProfile = 'storage/app/laravel-ai-demo-data-discovery-profile.php';
    runIntegrationCommand('demo-data:discover', ['--output' => $discoveryProfile]);

    $discoveryPath = base_path($discoveryProfile);
    if (! is_file($discoveryPath)) {
        throw new RuntimeException('Model discovery did not create its review profile.');
    }

    $discovered = require $discoveryPath;
    $discoveredModels = $discovered['models'] ?? [];

    foreach (array_keys($expectedCounts) as $modelClass) {
        if (! array_key_exists($modelClass, $discoveredModels)) {
            throw new RuntimeException("Model discovery did not include {$modelClass}.");
        }
    }

    $profilePath = 'scripts/ci/laravel-ai-demo-data-profile.php';
    runIntegrationCommand('demo-data:validate-profile', ['--profile' => $profilePath]);

    runIntegrationCommand('demo-data:generate', [
        '--profile' => $profilePath,
        '--dry-run' => true,
    ]);

    assertModelCounts([
        Category::class => 0,
        Supplier::class => 0,
        Product::class => 0,
    ], 'Dry-run');

    if (DB::table('demo_data_runs')->count() !== 0) {
        throw new RuntimeException('Dry-run unexpectedly created a tracked generation run.');
    }

    runIntegrationCommand('demo-data:generate', ['--profile' => $profilePath]);

    assertModelCounts($expectedCounts, 'Generation');

    if (Product::query()->whereDoesntHave('category')->exists()) {
        throw new RuntimeException('At least one generated Product does not reference a valid Category.');
    }

    $run = DemoDataRun::query()
        ->where('profile_name', 'madruga-ai-demo-data-ci')
        ->where('provider', 'faker')
        ->where('status', 'completed')
        ->latest('id')
        ->first();

    if (! $run) {
        throw new RuntimeException('The completed demo-data run was not recorded.');
    }

    $recordedCounts = $run->metadata['model_counts'] ?? [];
    foreach ($expectedCounts as $modelClass => $expectedCount) {
        if ((int) ($recordedCounts[$modelClass] ?? -1) !== $expectedCount) {
            throw new RuntimeException("Run history has an incorrect count for {$modelClass}.");
        }
    }

    runIntegrationCommand('demo-data:runs');
    runIntegrationCommand('demo-data:clear', ['--run' => (string) $run->getKey()]);

    assertModelCounts([
        Category::class => 0,
        Supplier::class => 0,
        Product::class => 0,
    ], 'Cleanup');

    $cleanedRun = $run->fresh();
    if ($cleanedRun?->status !== 'cleaned' || $cleanedRun->cleaned_at === null) {
        throw new RuntimeException('The demo-data run was not marked as cleaned.');
    }

    fwrite(STDOUT, "\nLaravel AI Demo Data integration passed: discovery, Faker dry-run, persistence, relationships, run tracking, and safe cleanup.\n");
}

try {
    runIntegration();
} catch (Throwable $exception) {
    fwrite(STDERR, "\nLaravel AI Demo Data integration failed:\n{$exception}\n");
    exit(1);
}
