<?php

namespace Tests;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Keep ordinary test runs on an in-memory SQLite database.
     * PostgreSQL tests are allowed only when explicitly requested and when
     * the target database name ends with "_test".
     */
    public function createApplication(): Application
    {
        $testDriver = getenv('TEST_DATABASE_DRIVER') ?: 'sqlite';

        if ($testDriver === 'pgsql') {
            $database = getenv('DB_DATABASE') ?: '';
            $host = getenv('DB_HOST') ?: '';

            if (!str_ends_with($database, '_test') || !in_array($host, ['127.0.0.1', 'localhost'], true)) {
                throw new RuntimeException(
                    'PostgreSQL tests require a local database whose name ends with "_test".'
                );
            }

            $environment = [
                'APP_ENV' => 'testing',
                'DB_CONNECTION' => 'pgsql',
                'DB_URL' => '',
            ];
        } elseif ($testDriver === 'sqlite') {
            $environment = [
                'APP_ENV' => 'testing',
                'DB_CONNECTION' => 'sqlite',
                'DB_DATABASE' => ':memory:',
                'DB_URL' => '',
            ];
        } else {
            throw new RuntimeException("Unsupported test database driver: {$testDriver}");
        }

        foreach ($environment as $key => $value) {
            putenv("{$key}={$value}");
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }

        $app = parent::createApplication();

        if ($app['config']->get('database.default') !== $testDriver) {
            throw new RuntimeException(
                "The test database driver must be {$testDriver}; current driver is "
                .$app['config']->get('database.default')
            );
        }

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }
}
