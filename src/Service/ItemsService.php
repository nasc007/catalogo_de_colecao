<?php

declare(strict_types=1);

namespace App\Service;

use App\Exception\ApiException;
use App\Repository\ItemsRepository;
use DateTimeImmutable;
use PDOException;

final class ItemsService
{
    private const CONDITIONS = ['new', 'excellent', 'good', 'fair', 'poor', 'damaged'];

    public function __construct(private readonly ItemsRepository $items)
    {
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

        return $this->items->search($userId, $filters, $page, $perPage);
    }

    public function get(int $userId, int $id): array
    {
        return $this->items->findById($userId, $id)
            ?? throw new ApiException(404, 'Item não encontrado.', 'item_not_found');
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
        $this->get($userId, $id);
        $this->items->delete($userId, $id);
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
