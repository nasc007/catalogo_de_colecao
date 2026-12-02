<?php

declare(strict_types=1);

namespace App\Controller;

use App\Exception\ApiException;
use App\Http\JsonResponse;
use App\Service\ReferenceService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class ReferenceController
{
    public function __construct(private readonly ReferenceService $references)
    {
    }

    public function categories(
        ServerRequestInterface $request,
        ResponseInterface $response
    ): ResponseInterface {
        return JsonResponse::withData(
            $response,
            ['data' => $this->references->categories($this->userId($request))]
        );
    }

    public function locations(
        ServerRequestInterface $request,
        ResponseInterface $response
    ): ResponseInterface {
        return JsonResponse::withData(
            $response,
            ['data' => $this->references->locations($this->userId($request))]
        );
    }

    public function createCategory(
        ServerRequestInterface $request,
        ResponseInterface $response
    ): ResponseInterface {
        return JsonResponse::withData(
            $response,
            ['data' => $this->references->createCategory(
                $this->userId($request),
                $this->body($request)
            )],
            201
        );
    }

    public function createLocation(
        ServerRequestInterface $request,
        ResponseInterface $response
    ): ResponseInterface {
        return JsonResponse::withData(
            $response,
            ['data' => $this->references->createLocation(
                $this->userId($request),
                $this->body($request)
            )],
            201
        );
    }

    private function body(ServerRequestInterface $request): array
    {
        $body = $request->getParsedBody();
        if (!is_array($body)) {
            throw new ApiException(400, 'O corpo deve ser um objeto JSON.', 'invalid_json_body');
        }

        return $body;
    }

    private function userId(ServerRequestInterface $request): int
    {
        $userId = $request->getAttribute('authenticated_user_id');
        if (!is_int($userId) || $userId < 1) {
            throw new ApiException(401, 'Autenticação necessária.', 'unauthenticated');
        }

        return $userId;
    }
}
