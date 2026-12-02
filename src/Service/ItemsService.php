<?php

declare(strict_types=1);

namespace App\Service;

use App\Exception\ApiException;
use App\Repository\ItemsRepository;
use DateTimeImmutable;
use PDOException;
use Psr\Http\Message\UploadedFileInterface;
use Throwable;

final class ItemsService
{
    private const CONDITIONS = ['new', 'excellent', 'good', 'fair', 'poor', 'damaged'];
    private const MAX_IMAGES_PER_ITEM = 5;

    public function __construct(
        private readonly ItemsRepository $items,
        private readonly ImageStorage $images
    ) {
    }

    public function search(int $userId, array $query): array
    {
        $filters = [];
        $search = $query['q'] ?? '';
        if (!is_string($search)) {
            throw new ApiException(422, 'O parâmetro q deve ser texto.', 'validation_error');
        }
        $search = trim($search);
        if ($search !== '') {
            $this->assertLength($search, 150, 'q');
            $filters['q'] = $search;
        }

        foreach (['category_id', 'location_id'] as $field) {
            if (isset($query[$field]) && $query[$field] !== '') {
                $filters[$field] = $this->positiveInteger($query[$field], $field);
            }
        }

        if (isset($query['condition_status']) && $query['condition_status'] !== '') {
            $condition = $query['condition_status'];
            if (!is_string($condition) || !in_array($condition, self::CONDITIONS, true)) {
                throw new ApiException(422, 'Condição inválida.', 'validation_error');
            }
            $filters['condition_status'] = $condition;
        }

        $page = isset($query['page']) ? $this->positiveInteger($query['page'], 'page') : 1;
        $perPage = isset($query['per_page'])
            ? $this->positiveInteger($query['per_page'], 'per_page')
            : 24;
        if ($perPage > 100) {
            throw new ApiException(422, 'per_page não pode ser maior que 100.', 'validation_error');
        }

        $result = $this->items->search($userId, $filters, $page, $perPage);
        $result['items'] = array_map(
            fn (array $item): array => $this->present($item),
            $result['items']
        );

        return $result;
    }

    public function get(int $userId, int $id): array
    {
        return $this->present($this->find($userId, $id));
    }

    public function create(int $userId, array $input): array
    {
        $item = $this->normalize($input);
        $this->assertReferences($userId, $item);

        try {
            $id = $this->items->create($userId, $item);
        } catch (PDOException $exception) {
            $this->rethrowIntegrityConflict($exception);
        }

        return $this->get($userId, $id);
    }

    public function update(int $userId, int $id, array $input, bool $partial): array
    {
        $current = $this->get($userId, $id);
        $itemFields = [
            'title',
            'sku',
            'subtitle_or_brand',
            'category_id',
            'location_id',
            'condition_status',
            'purchase_price',
            'purchase_date',
            'notes',
        ];
        $currentData = array_intersect_key($current, array_flip($itemFields));
        $merged = $partial ? array_replace($currentData, $input) : $input;
        $item = $this->normalize($merged);
        $this->assertReferences($userId, $item);

        try {
            $this->items->update($userId, $id, $item);
        } catch (PDOException $exception) {
            $this->rethrowIntegrityConflict($exception);
        }

        return $this->get($userId, $id);
    }

    public function delete(int $userId, int $id): void
    {
        $item = $this->find($userId, $id);
        $this->items->delete($userId, $id);
        foreach ($item['images'] as $image) {
            $this->removeStoredImage($image['image_path'], $userId, $id);
        }
    }

    /**
     * @param list<UploadedFileInterface> $uploads
     */
    public function uploadImages(int $userId, int $id, array $uploads): array
    {
        if ($uploads === []) {
            throw new ApiException(422, 'Selecione pelo menos uma foto.', 'invalid_image');
        }
        $item = $this->find($userId, $id);
        if (count($item['images']) + count($uploads) > self::MAX_IMAGES_PER_ITEM) {
            throw new ApiException(
                422,
                'Cada item pode ter no máximo 5 fotos.',
                'image_limit_reached'
            );
        }

        $newPaths = [];
        try {
            foreach ($uploads as $upload) {
                $newPaths[] = $this->images->store($upload, $userId, $id);
            }
            $added = $this->items->addImages($userId, $id, $newPaths);
        } catch (Throwable $exception) {
            foreach ($newPaths as $path) {
                $this->removeStoredImage($path, $userId, $id);
            }
            throw $exception;
        }

        if ($added !== true) {
            foreach ($newPaths as $path) {
                $this->removeStoredImage($path, $userId, $id);
            }
            if ($added === null) {
                throw new ApiException(404, 'Item não encontrado.', 'item_not_found');
            }
            throw new ApiException(
                422,
                'Cada item pode ter no máximo 5 fotos.',
                'image_limit_reached'
            );
        }

        return $this->get($userId, $id);
    }

    public function deleteImage(int $userId, int $itemId, int $imageId): array
    {
        $image = $this->items->deleteImage($userId, $itemId, $imageId);
        if ($image === null) {
            throw new ApiException(404, 'Imagem não encontrada.', 'image_not_found');
        }
        $this->removeStoredImage($image['image_path'], $userId, $itemId);

        return $this->get($userId, $itemId);
    }

    /**
     * @return array{path: string, mime_type: string}
     */
    public function image(
        int $userId,
        int $itemId,
        int $imageId,
        string $variant
    ): array
    {
        $image = $this->items->findImage($userId, $itemId, $imageId);
        if ($image === null) {
            throw new ApiException(404, 'Imagem não encontrada.', 'image_not_found');
        }

        $path = $this->images->resolve($image['image_path'], $userId, $itemId, $variant);
        if ($path === null) {
            throw new ApiException(404, 'Imagem não encontrada.', 'image_not_found');
        }

        return ['path' => $path, 'mime_type' => 'image/webp'];
    }

    private function find(int $userId, int $id): array
    {
        return $this->items->findById($userId, $id)
            ?? throw new ApiException(404, 'Item não encontrado.', 'item_not_found');
    }

    private function present(array $item): array
    {
        $item['images'] = array_map(
            static function (array $image) use ($item): array {
                $imageId = (int) $image['id'];
                $itemId = (int) $item['id'];
                $version = rawurlencode((string) $image['created_at']);
                $url = sprintf('/api/items/%d/images/%d?v=%s', $itemId, $imageId, $version);

                return [
                    'id' => $imageId,
                    'position' => (int) $image['position'],
                    'image_path' => $url . '&variant=thumbnail',
                    'image_full_path' => $url . '&variant=full',
                    'created_at' => $image['created_at'],
                ];
            },
            $item['images'] ?? []
        );

        return $item;
    }

    private function removeStoredImage(string $path, int $userId, int $itemId): void
    {
        try {
            $this->images->remove($path, $userId, $itemId);
        } catch (Throwable $exception) {
            error_log('Image cleanup failed: ' . $exception->getMessage());
        }
    }

    private function normalize(array $input): array
    {
        $allowed = [
            'title',
            'sku',
            'subtitle_or_brand',
            'category_id',
            'location_id',
            'condition_status',
            'purchase_price',
            'purchase_date',
            'notes',
        ];
        $unknown = array_diff(array_keys($input), $allowed);
        if ($unknown !== []) {
            throw new ApiException(
                422,
                'Campo(s) não permitido(s): ' . implode(', ', $unknown),
                'validation_error'
            );
        }

        $defaults = [
            'title' => null,
            'sku' => null,
            'subtitle_or_brand' => null,
            'category_id' => null,
            'location_id' => null,
            'condition_status' => 'good',
            'purchase_price' => null,
            'purchase_date' => null,
            'notes' => null,
        ];
        $data = array_replace($defaults, $input);

        if (!is_string($data['title']) || trim($data['title']) === '') {
            throw new ApiException(422, 'O campo title é obrigatório.', 'validation_error');
        }
        $data['title'] = trim($data['title']);
        $this->assertLength($data['title'], 200, 'title');

        foreach (['sku' => 80, 'subtitle_or_brand' => 160, 'notes' => 5000] as $field => $limit) {
            if ($data[$field] === null || $data[$field] === '') {
                $data[$field] = null;
                continue;
            }
            if (!is_string($data[$field])) {
                throw new ApiException(422, "O campo {$field} deve ser texto.", 'validation_error');
            }
            $data[$field] = trim($data[$field]);
            if ($data[$field] === '') {
                $data[$field] = null;
                continue;
            }
            $this->assertLength($data[$field], $limit, $field);
        }

        $data['category_id'] = $this->positiveInteger($data['category_id'], 'category_id');
        $data['location_id'] = $data['location_id'] === null || $data['location_id'] === ''
            ? null
            : $this->positiveInteger($data['location_id'], 'location_id');

        if (!is_string($data['condition_status'])
            || !in_array($data['condition_status'], self::CONDITIONS, true)) {
            throw new ApiException(422, 'Condição inválida.', 'validation_error');
        }

        $data['purchase_price'] = $this->purchasePrice($data['purchase_price']);
        $data['purchase_date'] = $this->purchaseDate($data['purchase_date']);

        return $data;
    }

    private function assertReferences(int $userId, array $item): void
    {
        if (!$this->items->categoryExists($userId, $item['category_id'])) {
            throw new ApiException(422, 'Categoria não encontrada.', 'invalid_category');
        }
        if ($item['location_id'] !== null
            && !$this->items->locationExists($userId, $item['location_id'])) {
            throw new ApiException(422, 'Local não encontrado.', 'invalid_location');
        }
    }

    private function positiveInteger(mixed $value, string $field): int
    {
        $integer = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($integer === false) {
            throw new ApiException(422, "O campo {$field} deve ser um inteiro positivo.", 'validation_error');
        }

        return $integer;
    }

    private function purchasePrice(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            throw new ApiException(422, 'purchase_price inválido.', 'validation_error');
        }

        $price = (string) $value;
        if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $price)) {
            throw new ApiException(
                422,
                'purchase_price deve ser positivo e ter no máximo duas casas decimais.',
                'validation_error'
            );
        }

        return $price;
    }

    private function purchaseDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value)
            || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)
            || DateTimeImmutable::createFromFormat('!Y-m-d', $value) === false
            || DateTimeImmutable::createFromFormat('!Y-m-d', $value)->format('Y-m-d') !== $value) {
            throw new ApiException(422, 'purchase_date deve estar no formato YYYY-MM-DD.', 'validation_error');
        }

        return $value;
    }

    private function assertLength(string $value, int $maximum, string $field): void
    {
        $length = preg_match_all('/./us', $value);
        if ($length === false || $length > $maximum) {
            throw new ApiException(
                422,
                "O campo {$field} excede o limite de {$maximum} caracteres ou contém texto inválido.",
                'validation_error'
            );
        }
    }

    private function rethrowIntegrityConflict(PDOException $exception): never
    {
        $driverCode = $exception->errorInfo[1] ?? null;
        if ($driverCode === 1062) {
            throw new ApiException(
                409,
                'O SKU informado já está cadastrado.',
                'duplicate_sku'
            );
        }
        if (in_array($driverCode, [1451, 1452], true)) {
            throw new ApiException(
                422,
                'Categoria ou local não encontrado.',
                'invalid_reference'
            );
        }

        throw $exception;
    }
}
