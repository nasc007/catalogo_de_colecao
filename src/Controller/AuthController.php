<?php

declare(strict_types=1);

namespace App\Controller;

use App\Exception\ApiException;
use App\Http\JsonResponse;
use App\Security\SessionManager;
use App\Service\AuthService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class AuthController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly SessionManager $sessions
    ) {
    }

    public function csrf(ResponseInterface $response): ResponseInterface
    {
        return JsonResponse::withData($response, [
            'data' => ['csrf_token' => $this->sessions->csrfToken()],
        ]);
    }

    public function config(ResponseInterface $response): ResponseInterface
    {
        $clientId = $this->auth->googleClientId();
        return JsonResponse::withData($response, [
            'data' => [
                'google_client_id' => $clientId,
                'google_nonce' => $clientId === null ? null : $this->sessions->createGoogleNonce(),
            ],
        ]);
    }

    public function me(
        ServerRequestInterface $request,
        ResponseInterface $response
    ): ResponseInterface {
        return JsonResponse::withData($response, [
            'data' => ['user' => $this->auth->user($this->userId($request))],
        ]);
    }

    public function register(
        ServerRequestInterface $request,
        ResponseInterface $response
    ): ResponseInterface {
        $user = $this->auth->register($this->body($request), $this->clientIp($request));
        $token = $this->sessions->authenticate((int) $user['id']);

        return JsonResponse::withData($response, [
            'data' => ['user' => $user, 'csrf_token' => $token],
        ], 201);
    }

    public function login(
        ServerRequestInterface $request,
        ResponseInterface $response
    ): ResponseInterface {
        $user = $this->auth->login($this->body($request), $this->clientIp($request));
        $token = $this->sessions->authenticate((int) $user['id']);

        return JsonResponse::withData($response, [
            'data' => ['user' => $user, 'csrf_token' => $token],
        ]);
    }

    public function google(
        ServerRequestInterface $request,
        ResponseInterface $response
    ): ResponseInterface {
        $input = $this->body($request);
        $nonce = $input['google_nonce'] ?? null;
        if (!is_string($nonce)
            || !preg_match('/^[a-f0-9]{64}$/D', $nonce)
            || !$this->sessions->hasGoogleNonce($nonce)) {
            throw new ApiException(401, 'Não foi possível validar a conta Google.', 'invalid_google_token');
        }
        unset($input['google_nonce']);
        $user = $this->auth->googleLogin($input, $this->clientIp($request), $nonce);
        $this->sessions->consumeGoogleNonce($nonce);
        $token = $this->sessions->authenticate((int) $user['id']);

        return JsonResponse::withData($response, [
            'data' => ['user' => $user, 'csrf_token' => $token],
        ]);
    }

    public function logout(ResponseInterface $response): ResponseInterface
    {
        $this->sessions->destroy();

        return $response->withStatus(204);
    }

    private function userId(ServerRequestInterface $request): int
    {
        $userId = $request->getAttribute('authenticated_user_id');
        if (!is_int($userId) || $userId < 1) {
            throw new ApiException(401, 'Autenticação necessária.', 'unauthenticated');
        }

        return $userId;
    }

    private function body(ServerRequestInterface $request): array
    {
        $body = $request->getParsedBody();
        if (!is_array($body)) {
            throw new ApiException(400, 'O corpo deve ser um objeto JSON.', 'invalid_json_body');
        }

        return $body;
    }

    private function clientIp(ServerRequestInterface $request): string
    {
        $ip = $request->getServerParams()['REMOTE_ADDR'] ?? '';

        return is_string($ip) && $ip !== '' ? $ip : 'unknown';
    }
}
