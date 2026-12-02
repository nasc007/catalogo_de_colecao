<?php

declare(strict_types=1);

namespace App;

use App\Controller\AuthController;
use App\Controller\ItemsController;
use App\Controller\ReferenceController;
use App\Database\ConnectionFactory;
use App\Exception\ApiException;
use App\Http\JsonResponse;
use App\Middleware\CorsMiddleware;
use App\Middleware\SessionMiddleware;
use App\Repository\AuthRepository;
use App\Repository\ItemsRepository;
use App\Repository\ReferenceRepository;
use App\Security\SessionManager;
use App\Service\AuthRateLimiter;
use App\Service\AuthService;
use App\Service\ImageStorage;
use App\Service\ItemsService;
use App\Service\ReferenceService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Exception\HttpException;
use Slim\Factory\AppFactory as SlimAppFactory;
use RuntimeException;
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
        $sessions = new SessionManager(self::secureCookie());
        $authController = static function () use ($getConnection, $sessions): AuthController {
            $applicationKey = self::env('APP_KEY');
            if (!preg_match('/^[a-f0-9]{64}$/D', $applicationKey)) {
                throw new RuntimeException(
                    'APP_KEY deve conter 64 caracteres hexadecimais aleatórios.'
                );
            }

            $googleClientId = self::env('GOOGLE_CLIENT_ID');

            return new AuthController(
                new AuthService(
                    new AuthRepository($getConnection()),
                    new AuthRateLimiter($getConnection(), $applicationKey),
                    $googleClientId === '' ? null : $googleClientId
                ),
                $sessions
            );
        };
        $imageStorage = new ImageStorage(dirname(__DIR__) . '/storage/uploads');
        $itemsController = static function () use ($getConnection, $imageStorage): ItemsController {
            return new ItemsController(
                new ItemsService(new ItemsRepository($getConnection()), $imageStorage)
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

        $app->get('/api/auth/csrf', static function (
            $request,
            ResponseInterface $response
        ) use ($authController): ResponseInterface {
            return $authController()->csrf($response);
        });
        $app->get('/api/auth/config', static function (
            $request,
            ResponseInterface $response
        ) use ($authController): ResponseInterface {
            return $authController()->config($response);
        });
        $app->get('/api/auth/me', static function (
            ServerRequestInterface $request,
            ResponseInterface $response
        ) use ($authController): ResponseInterface {
            return $authController()->me($request, $response);
        });
        $app->post('/api/auth/register', static function (
            ServerRequestInterface $request,
            ResponseInterface $response
        ) use ($authController): ResponseInterface {
            return $authController()->register($request, $response);
        });
        $app->post('/api/auth/login', static function (
            ServerRequestInterface $request,
            ResponseInterface $response
        ) use ($authController): ResponseInterface {
            return $authController()->login($request, $response);
        });
        $app->post('/api/auth/google', static function (
            ServerRequestInterface $request,
            ResponseInterface $response
        ) use ($authController): ResponseInterface {
            return $authController()->google($request, $response);
        });
        $app->post('/api/auth/logout', static function (
            $request,
            ResponseInterface $response
        ) use ($authController): ResponseInterface {
            return $authController()->logout($response);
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
            ServerRequestInterface $request,
            ResponseInterface $response,
            array $args
        ) use ($itemsController): ResponseInterface {
            return $itemsController()->show($request, $response, self::routeId($args['id']));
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
            ServerRequestInterface $request,
            ResponseInterface $response,
            array $args
        ) use ($itemsController): ResponseInterface {
            return $itemsController()->delete($request, $response, self::routeId($args['id']));
        });
        $app->get('/api/items/{id}/images/{imageId}', static function (
            ServerRequestInterface $request,
            ResponseInterface $response,
            array $args
        ) use ($itemsController): ResponseInterface {
            return $itemsController()->image(
                $request,
                $response,
                self::routeId($args['id']),
                self::routeId($args['imageId'])
            );
        });
        $app->post('/api/items/{id}/images', static function (
            ServerRequestInterface $request,
            ResponseInterface $response,
            array $args
        ) use ($itemsController): ResponseInterface {
            return $itemsController()->uploadImages($request, $response, self::routeId($args['id']));
        });
        $app->delete('/api/items/{id}/images/{imageId}', static function (
            ServerRequestInterface $request,
            ResponseInterface $response,
            array $args
        ) use ($itemsController): ResponseInterface {
            return $itemsController()->deleteImage(
                $request,
                $response,
                self::routeId($args['id']),
                self::routeId($args['imageId'])
            );
        });

        $app->get('/api/categories', static function (
            ServerRequestInterface $request,
            ResponseInterface $response
        ) use ($referenceController): ResponseInterface {
            return $referenceController()->categories($request, $response);
        });
        $app->post('/api/categories', static function (
            ServerRequestInterface $request,
            ResponseInterface $response
        ) use ($referenceController): ResponseInterface {
            return $referenceController()->createCategory($request, $response);
        });
        $app->get('/api/locations', static function (
            ServerRequestInterface $request,
            ResponseInterface $response
        ) use ($referenceController): ResponseInterface {
            return $referenceController()->locations($request, $response);
        });
        $app->post('/api/locations', static function (
            ServerRequestInterface $request,
            ResponseInterface $response
        ) use ($referenceController): ResponseInterface {
            return $referenceController()->createLocation($request, $response);
        });

        $app->addBodyParsingMiddleware();
        $app->addRoutingMiddleware();
        $app->add(new SessionMiddleware($sessions));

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

                $response = JsonResponse::withData(
                    $app->getResponseFactory()->createResponse(),
                    $payload,
                    $status
                );
                if (str_starts_with($request->getUri()->getPath(), '/api/')) {
                    $response = $response->withHeader('Cache-Control', 'no-store, private');
                }

                return $response;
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

    private static function env(string $key): string
    {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);

        return is_string($value) ? trim($value) : '';
    }

    private static function secureCookie(): bool
    {
        $configured = self::env('SESSION_COOKIE_SECURE');
        if ($configured !== '') {
            $secure = filter_var(
                $configured,
                FILTER_VALIDATE_BOOLEAN,
                FILTER_NULL_ON_FAILURE
            );
            if ($secure === null) {
                throw new RuntimeException(
                    'SESSION_COOKIE_SECURE deve ser true ou false.'
                );
            }
            if (strtolower(self::env('APP_ENV')) === 'production' && !$secure) {
                throw new RuntimeException(
                    'SESSION_COOKIE_SECURE deve ser true em produção.'
                );
            }

            return $secure;
        }

        return strtolower(self::env('APP_ENV')) === 'production';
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
