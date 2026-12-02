<?php

declare(strict_types=1);

use App\AppFactory;
use Dotenv\Dotenv;

if (PHP_SAPI === 'cli-server') {
    $requestPath = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
    $publicRoot = realpath(__DIR__);
    $staticPath = realpath(__DIR__ . $requestPath);
    if (
        $requestPath !== '/'
        && $publicRoot !== false
        && $staticPath !== false
        && is_file($staticPath)
        && str_starts_with($staticPath, $publicRoot . DIRECTORY_SEPARATOR)
    ) {
        return false;
    }
}

require dirname(__DIR__) . '/vendor/autoload.php';

Dotenv::createImmutable(dirname(__DIR__))->safeLoad();

$app = AppFactory::create();
$app->run();
