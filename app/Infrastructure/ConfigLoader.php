<?php

declare(strict_types=1);

namespace App\Infrastructure;

final class ConfigLoader
{
    public static function load(array $env): array
    {
        $root = dirname(__DIR__, 2);
        $config = require $root . '/config/config.php';

        $appEnv = self::stringValue($env, 'APP_ENV');
        if ($appEnv === 'docker') {
            $dockerConfig = require $root . '/config/config.docker.php';
            $config = array_replace_recursive($config, $dockerConfig);
        }

        if (($connection = self::stringValue($env, 'STORAGE_DB_CONNECTION')) !== null && $connection !== '') {
            $config['ConnectionStrings']['StorageDatabase'] = $connection;
        }
        if (($user = self::stringValue($env, 'STORAGE_DB_USER')) !== null && $user !== '') {
            $config['database']['user'] = $user;
        }
        if (($password = self::stringValue($env, 'STORAGE_DB_PASSWORD')) !== null && $password !== '') {
            $config['database']['password'] = $password;
        }

        foreach ($env as $name => $value) {
            $prefix = 'StorageGateway__';
            if (!is_string($name) || strncasecmp($name, $prefix, strlen($prefix)) !== 0) {
                continue;
            }

            $parts = explode('__', substr($name, strlen($prefix)));
            $cursor = &$config['StorageGateway'];
            $bindValue = self::parseValue($parts, $value);
            if ($bindValue === null) {
                unset($cursor);
                continue;
            }

            if ($parts === ['SharedCdnDomain'] || $parts === ['InternalToken']) {
                $bindValue = trim((string) $value) === '' ? null : trim((string) $value);
            }

            foreach ($parts as $index => $part) {
                if ($index === count($parts) - 1) {
                    $cursor[$part] = $bindValue;
                } else {
                    if (!isset($cursor[$part]) || !is_array($cursor[$part])) {
                        $cursor[$part] = [];
                    }
                    $cursor = &$cursor[$part];
                }
            }
            unset($cursor);
        }

        $storageDatabase = $config['ConnectionStrings']['StorageDatabase']
            ?? $config['database']['dsn']
            ?? 'mysql:host=mysql;port=3306;dbname=storage_gateway;charset=utf8mb4';
        $config['database']['dsn'] = (string) $storageDatabase;

        return $config;
    }

    private static function stringValue(array $env, string $name): ?string
    {
        if (!array_key_exists($name, $env) || !is_string($env[$name])) {
            return null;
        }

        return $env[$name];
    }

    private static function parseValue(array $parts, mixed $value): mixed
    {
        $key = implode('__', $parts);

        if ($key === 'ImagesCdnEnabledDefault' || $key === 'S3__UsePathStyle') {
            $parsed = filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
            return $parsed;
        }

        if (in_array($key, ['PresignedUrlTtlSeconds', 'MaxUploadBytes'], true)
            || str_ends_with($key, '__width')
            || str_ends_with($key, '__height')) {
            return (int) $value;
        }

        return is_string($value) ? $value : (string) $value;
    }
}
