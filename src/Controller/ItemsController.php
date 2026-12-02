<?php

declare(strict_types=1);

namespace App\Controller;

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
            $this->items->search($request->getQueryParams())
        );
    }

    public function show(ResponseInterface $response, int $id): ResponseInterface
    {
        return JsonResponse::withData($response, ['data' => $this->items->get($id)]);
    }

    public function create(
        ServerRequestInterface $request,
        ResponseInterface $response
    ): ResponseInterface {
        $item = $this->items->create($this->body($request));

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
            ['data' => $this->items->update($id, $this->body($request), $partial)]
        );
    }

    public function delete(ResponseInterface $response, int $id): ResponseInterface
    {
        $this->items->delete($id);

        return $response->withStatus(204);
    }

    private function body(ServerRequestInterface $request): array
    {
        $body = $request->getParsedBody();
        if (!is_array($body)) {
            throw new \App\Exception\ApiException(
                400,
                'O corpo deve ser um objeto JSON.',
                'invalid_json_body'
            );
        }

        return $body;
    }
}
