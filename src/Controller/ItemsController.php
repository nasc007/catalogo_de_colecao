<?php

declare(strict_types=1);

namespace App\Controller;

use App\Exception\ApiException;
use App\Http\JsonResponse;
use App\Service\ItemsService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;
use RuntimeException;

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

    public function image(
        ServerRequestInterface $request,
        ResponseInterface $response,
        int $itemId,
        int $imageId
    ): ResponseInterface {
        $variant = $request->getQueryParams()['variant'] ?? 'full';
        if (!is_string($variant)) {
            throw new ApiException(422, 'Variante de imagem inválida.', 'validation_error');
        }
        $image = $this->items->image($this->userId($request), $itemId, $imageId, $variant);
        $contents = file_get_contents($image['path']);
        if ($contents === false) {
            throw new RuntimeException('Não foi possível ler a imagem armazenada.');
        }

        $response->getBody()->write($contents);

        return $response
            ->withHeader('Content-Type', $image['mime_type'])
            ->withHeader('Content-Length', (string) strlen($contents))
            ->withHeader('Cache-Control', 'private, no-store')
            ->withHeader('X-Content-Type-Options', 'nosniff');
    }

    public function uploadImages(
        ServerRequestInterface $request,
        ResponseInterface $response,
        int $id
    ): ResponseInterface {
        $uploads = $request->getUploadedFiles()['images'] ?? [];
        if ($uploads instanceof UploadedFileInterface) {
            $uploads = [$uploads];
        }
        if (!is_array($uploads) || $uploads === []) {
            throw new ApiException(422, 'Selecione pelo menos uma foto.', 'invalid_image');
        }
        foreach ($uploads as $upload) {
            if (!$upload instanceof UploadedFileInterface) {
                throw new ApiException(422, 'Selecione fotos válidas.', 'invalid_image');
            }
        }

        return JsonResponse::withData($response, [
            'data' => $this->items->uploadImages($this->userId($request), $id, $uploads),
        ]);
    }

    public function deleteImage(
        ServerRequestInterface $request,
        ResponseInterface $response,
        int $itemId,
        int $imageId
    ): ResponseInterface {
        return JsonResponse::withData($response, [
            'data' => $this->items->deleteImage(
                $this->userId($request),
                $itemId,
                $imageId
            ),
        ]);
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
