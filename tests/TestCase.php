<?php

namespace Tests;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Garante que os testes NUNCA rodem no banco real.
     *
     * Em alguns ambientes (ex.: Docker) as variáveis APP_ENV/DB_* vêm de fora e valem mais que o
     * phpunit.xml. Aí os testes usariam o MySQL de desenvolvimento, e o RefreshDatabase apagaria
     * todas as tabelas. Por isso estas variáveis são fixadas ANTES de a aplicação iniciar.
     */
    public function createApplication(): Application
    {
        foreach ([
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => ':memory:',
            'DB_URL' => '',
        ] as $key => $value) {
            putenv("{$key}={$value}");
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }

        $app = parent::createApplication();

        // Cinto e suspensório: se mesmo assim não for SQLite, aborta antes de qualquer migration.
        if ($app['config']->get('database.default') !== 'sqlite') {
            throw new RuntimeException(
                'Os testes só podem rodar com SQLite. Conexão atual: ' . $app['config']->get('database.default')
            );
        }

        return $app;
    }
}
