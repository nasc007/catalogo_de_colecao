<?php

declare(strict_types=1);

namespace App\Database;

use PDO;
use RuntimeException;

final class ConnectionFactory
{
    public static function create(): PDO
    {
        $host = self::env('DB_HOST');
        $port = self::env('DB_PORT', '3306');
        $database = self::env('DB_DATABASE');
        $username = self::env('DB_USERNAME');
        $password = self::env('DB_PASSWORD');

        if ($database === '' || $username === '') {
            throw new RuntimeException('DB_DATABASE e DB_USERNAME devem estar configurados.');
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            $host,
            $port,
            $database
        );

        return new PDO($dsn, $username, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }

    private static function env(string $key, ?string $default = null): string
    {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? $default;

        return is_string($value) ? trim($value) : '';
    }
}
