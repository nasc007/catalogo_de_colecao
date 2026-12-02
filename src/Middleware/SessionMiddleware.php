<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Exception\ApiException;
use App\Security\SessionManager;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class SessionMiddleware implements MiddlewareInterface
{
    private const PUBLIC_API_PATHS = [
        '/api/health',
        '/api/auth/csrf',
        '/api/auth/config',
        '/api/auth/register',
        '/api/auth/login',
        '/api/auth/google',
    ];

    public function __construct(private readonly SessionManager $sessions)
    {
    }

    public function process(
        ServerRequestInterface $request,
        RequestHandlerInterface $handler
    ): ResponseInterface {
        $this->sessions->start();
        $path = $request->getUri()->getPath();
        $isApi = str_starts_with($path, '/api/');

        if ($isApi && !in_array($path, self::PUBLIC_API_PATHS, true)
            && $this->sessions->userId() === null) {
            throw new ApiException(401, 'Autenticação necessária.', 'unauthenticated');
        }

        if ($isApi
            && $request->getMethod() !== 'GET'
            && $request->getMethod() !== 'HEAD'
            && $request->getMethod() !== 'OPTIONS'
            && $path !== '/api/health') {
            $providedToken = $request->getHeaderLine('X-CSRF-Token');
            if (strlen($providedToken) !== 64
                || !preg_match('/^[a-f0-9]{64}$/D', $providedToken)
                || !hash_equals($this->sessions->csrfToken(), $providedToken)) {
                throw new ApiException(403, 'Token de segurança inválido.', 'csrf_token_invalid');
            }
        }

        $response = $handler->handle(
            $request
                ->withAttribute('authenticated_user_id', $this->sessions->userId())
                ->withAttribute('csrf_token', $this->sessions->csrfToken())
        );
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        return $isApi
            ? $response->withHeader('Cache-Control', 'no-store, private')
            : $response;
    }
}
