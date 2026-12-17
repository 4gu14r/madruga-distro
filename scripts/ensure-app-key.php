<?php

declare(strict_types=1);

use Dotenv\Dotenv;

$root = dirname(__DIR__);

require $root.'/vendor/autoload.php';

Dotenv::createImmutable($root)->safeLoad();

$key = $_ENV['APP_KEY'] ?? $_SERVER['APP_KEY'] ?? getenv('APP_KEY') ?: '';

if (is_string($key) && trim($key) !== '') {
    exit(0);
}

$command = escapeshellarg(PHP_BINARY).' '.escapeshellarg($root.'/artisan').' key:generate --force';

passthru($command, $exitCode);

exit($exitCode);
