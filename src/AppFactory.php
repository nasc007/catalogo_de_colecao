<?php

declare(strict_types=1);

namespace App;

use App\Controller\ItemsController;
use App\Controller\ReferenceController;
use App\Database\ConnectionFactory;
use App\Exception\ApiException;
use App\Http\JsonResponse;
use App\Middleware\CorsMiddleware;
use App\Repository\ItemsRepository;
use App\Repository\ReferenceRepository;
use App\Service\ItemsService;
use App\Service\ReferenceService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Exception\HttpException;
use Slim\Factory\AppFactory as SlimAppFactory;
use Throwable;

final class AppFactory
{
    public static function create(): \Slim\App
    {
        $app = SlimAppFactory::create();
        $connection = null;
        $getConnection = static function () use (&$connection): \PDO {
            if (!$connection instanceof \PDO) {
                $connection = ConnectionFactory::create();
            }

            return $connection;
        };
        $itemsController = static function () use ($getConnection): ItemsController {
            return new ItemsController(
                new ItemsService(new ItemsRepository($getConnection()))
            );
        };
        $referenceController = static function () use ($getConnection): ReferenceController {
            return new ReferenceController(
                new ReferenceService(new ReferenceRepository($getConnection()))
            );
        };

        $app->get('/', static function ($request, ResponseInterface $response): ResponseInterface {
            $html = file_get_contents(dirname(__DIR__) . '/public/index.html');
            if ($html === false) {
                throw new \RuntimeException('Não foi possível carregar a interface do catálogo.');
            }

            $response->getBody()->write($html);

            return $response->withHeader('Content-Type', 'text/html; charset=utf-8');
        });

        $app->get('/api/health', static function ($request, ResponseInterface $response) {
            return JsonResponse::withData($response, ['status' => 'ok']);
        });

        $app->get('/api/items', static function (
            ServerRequestInterface $request,
            ResponseInterface $response
        ) use ($itemsController): ResponseInterface {
            return $itemsController()->index($request, $response);
        });
        $app->post('/api/items', static function (
            ServerRequestInterface $request,
            ResponseInterface $response
        ) use ($itemsController): ResponseInterface {
            return $itemsController()->create($request, $response);
        });
        $app->get('/api/items/{id}', static function (
            $request,
            ResponseInterface $response,
            array $args
        ) use ($itemsController): ResponseInterface {
            return $itemsController()->show($response, self::routeId($args['id']));
        });
        $app->put('/api/items/{id}', static function (
            ServerRequestInterface $request,
            ResponseInterface $response,
            array $args
        ) use ($itemsController): ResponseInterface {
            return $itemsController()->update(
                $request,
                $response,
                self::routeId($args['id']),
                false
            );
        });
        $app->patch('/api/items/{id}', static function (
            ServerRequestInterface $request,
            ResponseInterface $response,
            array $args
        ) use ($itemsController): ResponseInterface {
            return $itemsController()->update(
                $request,
                $response,
                self::routeId($args['id']),
                true
            );
        });
        $app->delete('/api/items/{id}', static function (
            $request,
            ResponseInterface $response,
            array $args
        ) use ($itemsController): ResponseInterface {
            return $itemsController()->delete($response, self::routeId($args['id']));
        });

        $app->get('/api/categories', static function (
            $request,
            ResponseInterface $response
        ) use ($referenceController): ResponseInterface {
            return $referenceController()->categories($response);
        });
        $app->post('/api/categories', static function (
            ServerRequestInterface $request,
            ResponseInterface $response
        ) use ($referenceController): ResponseInterface {
            return $referenceController()->createCategory($request, $response);
        });
        $app->get('/api/locations', static function (
            $request,
            ResponseInterface $response
        ) use ($referenceController): ResponseInterface {
            return $referenceController()->locations($response);
        });
        $app->post('/api/locations', static function (
            ServerRequestInterface $request,
            ResponseInterface $response
        ) use ($referenceController): ResponseInterface {
            return $referenceController()->createLocation($request, $response);
        });

        $app->addBodyParsingMiddleware();
        $app->addRoutingMiddleware();

        $debugValue = $_ENV['APP_DEBUG']
            ?? $_SERVER['APP_DEBUG']
            ?? getenv('APP_DEBUG')
            ?: 'false';
        $errorMiddleware = $app->addErrorMiddleware(
            filter_var($debugValue, FILTER_VALIDATE_BOOLEAN),
            true,
            true
        );
        $errorMiddleware->setDefaultErrorHandler(
            static function (
                ServerRequestInterface $request,
                Throwable $exception,
                bool $displayErrorDetails
            ) use ($app): ResponseInterface {
                if ($exception instanceof ApiException) {
                    $status = $exception->getStatusCode();
                    $errorCode = $exception->getErrorCode();
                    $message = $exception->getMessage();
                } elseif ($exception instanceof HttpException) {
                    $status = $exception->getCode();
                    $errorCode = $status === 404 ? 'not_found' : 'http_error';
                    $message = $exception->getMessage();
                } else {
                    $status = 500;
                    $errorCode = 'internal_server_error';
                    $message = 'Ocorreu um erro interno.';
                    error_log((string) $exception);
                }

                $payload = ['error' => ['code' => $errorCode, 'message' => $message]];
                if ($displayErrorDetails && $status === 500) {
                    $payload['error']['details'] = $exception->getMessage();
                }

                return JsonResponse::withData(
                    $app->getResponseFactory()->createResponse(),
                    $payload,
                    $status
                );
            }
        );

        $originsValue = $_ENV['CORS_ALLOWED_ORIGINS']
            ?? $_SERVER['CORS_ALLOWED_ORIGINS']
            ?? getenv('CORS_ALLOWED_ORIGINS')
            ?: 'http://localhost,http://127.0.0.1';
        $allowedOrigins = array_values(array_filter(array_map(
            'trim',
            explode(',', $originsValue)
        )));
        $app->add(new CorsMiddleware($app->getResponseFactory(), $allowedOrigins));

        return $app;
    }

    private static function routeId(string $value): int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            throw new ApiException(404, 'Item não encontrado.', 'item_not_found');
        }

        return $id;
    }
}
