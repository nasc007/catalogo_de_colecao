<?php

declare(strict_types=1);

namespace App\Controller;

use App\Exception\ApiException;
use App\Http\JsonResponse;
use App\Service\ItemsService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class ItemsController
{
    public function __construct(private readonly ItemsService $items)
    {
    }

    public function index(
        ServerRequestInterface $request,
        ResponseInterface $response
    ): ResponseInterface {
        return JsonResponse::withData(
            $response,
            $this->items->search($this->userId($request), $request->getQueryParams())
        );
    }

    public function show(
        ServerRequestInterface $request,
        ResponseInterface $response,
        int $id
    ): ResponseInterface {
        return JsonResponse::withData(
            $response,
            ['data' => $this->items->get($this->userId($request), $id)]
        );
    }

    public function create(
        ServerRequestInterface $request,
        ResponseInterface $response
    ): ResponseInterface {
        $item = $this->items->create($this->userId($request), $this->body($request));

        return JsonResponse::withData(
            $response->withHeader('Location', '/api/items/' . $item['id']),
            ['data' => $item],
            201
        );
    }

    public function update(
        ServerRequestInterface $request,
        ResponseInterface $response,
        int $id,
        bool $partial
    ): ResponseInterface {
        return JsonResponse::withData(
            $response,
            ['data' => $this->items->update(
                $this->userId($request),
                $id,
                $this->body($request),
                $partial
            )]
        );
    }

    public function delete(
        ServerRequestInterface $request,
        ResponseInterface $response,
        int $id
    ): ResponseInterface {
        $this->items->delete($this->userId($request), $id);

        return $response->withStatus(204);
    }

    private function body(ServerRequestInterface $request): array
    {
        $body = $request->getParsedBody();
        if (!is_array($body)) {
            throw new ApiException(
                400,
                'O corpo deve ser um objeto JSON.',
                'invalid_json_body'
            );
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
