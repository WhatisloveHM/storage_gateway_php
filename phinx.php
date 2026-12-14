<?php

declare(strict_types=1);

$name = getenv('STORAGE_DB_NAME') ?: 'storage_gateway';
$user = getenv('STORAGE_DB_USER') ?: 'storage';
$password = getenv('STORAGE_DB_PASSWORD') ?: 'storage';

$connection = getenv('STORAGE_DB_CONNECTION') ?: '';
if ($connection !== '' && str_starts_with($connection, 'mysql:')) {
    foreach (explode(';', substr($connection, 6)) as $part) {
        if (!str_contains($part, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $part, 2);
        match ($key) {
            'dbname' => $name = $value,
            default => null,
        };
    }
}

$utcSession = [
    'mysql_attr_init_command' => "SET time_zone = '+00:00'",
];

return [
    'paths' => [
        'migrations' => 'app/Infrastructure/Persistence/migrations',
        'seeds' => 'app/Infrastructure/Persistence/seeds',
    ],
    'environments' => [
        'default_migration_table' => 'phinxlog',
        'default_environment' => 'development',
        'development' => [
            'adapter' => 'mysql',
            'host' => '127.0.0.1',
            'port' => 3307,
            'name' => $name,
            'user' => $user,
            'pass' => $password,
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            ...$utcSession,
        ],
        'docker' => [
            'adapter' => 'mysql',
            'host' => 'mysql',
            'port' => 3306,
            'name' => $name,
            'user' => $user,
            'pass' => $password,
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            ...$utcSession,
        ],
    ],
];
