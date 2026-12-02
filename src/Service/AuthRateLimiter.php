<?php

declare(strict_types=1);

namespace App\Service;

use App\Exception\ApiException;
use PDO;

final class AuthRateLimiter
{
    private const MAX_ATTEMPTS = 10;
    private static bool $cleanedExpiredBuckets = false;

    public function __construct(
        private readonly PDO $pdo,
        private readonly string $applicationKey
    ) {
    }

    public function assertAllowed(string $action, string $ip, string $identifier): void
    {
        if (!self::$cleanedExpiredBuckets) {
            $this->pdo->exec(
                'DELETE FROM auth_rate_limits
                 WHERE window_started_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 DAY)'
            );
            self::$cleanedExpiredBuckets = true;
        }

        $keys = [
            hash_hmac('sha256', $action . '|ip|' . $ip, $this->applicationKey),
            hash_hmac('sha256', $action . '|identity|' . $identifier, $this->applicationKey),
        ];
        $increment = $this->pdo->prepare(
            'INSERT INTO auth_rate_limits (bucket_key, window_started_at, attempts)
             VALUES (:bucket_key, UTC_TIMESTAMP(), 1)
             ON DUPLICATE KEY UPDATE
                attempts = IF(
                    window_started_at <= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 15 MINUTE),
                    1,
                    attempts + 1
                ),
                window_started_at = IF(
                    window_started_at <= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 15 MINUTE),
                    UTC_TIMESTAMP(),
                    window_started_at
                )'
        );
        $read = $this->pdo->prepare(
            'SELECT attempts FROM auth_rate_limits WHERE bucket_key = :bucket_key'
        );

        foreach ($keys as $key) {
            $increment->execute(['bucket_key' => $key]);
            $read->execute(['bucket_key' => $key]);
            if ((int) $read->fetchColumn() > self::MAX_ATTEMPTS) {
                throw new ApiException(
                    429,
                    'Muitas tentativas. Aguarde 15 minutos e tente novamente.',
                    'rate_limit_exceeded'
                );
            }
        }
    }
}
