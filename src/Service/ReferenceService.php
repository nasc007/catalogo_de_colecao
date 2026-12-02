<?php

declare(strict_types=1);

namespace App\Service;

use App\Exception\ApiException;
use App\Repository\ReferenceRepository;
use PDOException;

final class ReferenceService
{
    public function __construct(private readonly ReferenceRepository $references)
    {
    }

    public function categories(int $userId): array
    {
        return $this->references->categories($userId);
    }

    public function locations(int $userId): array
    {
        return $this->references->locations($userId);
    }

    public function createCategory(int $userId, array $input): array
    {
        $this->assertFields($input, ['name']);
        $name = $this->text($input['name'] ?? null, 'name', 120, true);
        $transliterated = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name);
        if ($transliterated === false) {
            throw new ApiException(422, 'Não foi possível gerar o identificador da categoria.', 'validation_error');
        }
        $slug = strtolower(trim((string) preg_replace('/[^a-zA-Z0-9]+/', '-', $transliterated), '-'));
        if ($slug === '') {
            throw new ApiException(422, 'O nome da categoria precisa conter letras ou números.', 'validation_error');
        }

        try {
            $id = $this->references->createCategory($userId, $name, $slug);
        } catch (PDOException $exception) {
            if (($exception->errorInfo[1] ?? null) === 1062) {
                throw new ApiException(409, 'Já existe uma categoria com esse nome.', 'duplicate_category');
            }
            throw $exception;
        }

        return $this->references->category($userId, $id)
            ?? throw new \RuntimeException('A categoria criada não foi encontrada.');
    }

    public function createLocation(int $userId, array $input): array
    {
        $this->assertFields($input, ['name', 'description']);
        $name = $this->text($input['name'] ?? null, 'name', 120, true);
        $description = $this->text($input['description'] ?? null, 'description', 500, false);

        try {
            $id = $this->references->createLocation($userId, $name, $description);
        } catch (PDOException $exception) {
            if (($exception->errorInfo[1] ?? null) === 1062) {
                throw new ApiException(409, 'Já existe um local com esse nome.', 'duplicate_location');
            }
            throw $exception;
        }

        return $this->references->location($userId, $id)
            ?? throw new \RuntimeException('O local criado não foi encontrado.');
    }

    private function assertFields(array $input, array $allowed): void
    {
        $unknown = array_diff(array_keys($input), $allowed);
        if ($unknown !== []) {
            throw new ApiException(
                422,
                'Campo(s) não permitido(s): ' . implode(', ', $unknown),
                'validation_error'
            );
        }
    }

    private function text(mixed $value, string $field, int $maximum, bool $required): ?string
    {
        if ($value === null) {
            if ($required) {
                throw new ApiException(422, "O campo {$field} é obrigatório.", 'validation_error');
            }
            return null;
        }
        if (!is_string($value)) {
            throw new ApiException(422, "O campo {$field} deve ser texto.", 'validation_error');
        }

        $value = trim($value);
        if ($value === '') {
            if ($required) {
                throw new ApiException(422, "O campo {$field} é obrigatório.", 'validation_error');
            }
            return null;
        }
        $length = preg_match_all('/./us', $value);
        if ($length === false || $length > $maximum) {
            throw new ApiException(
                422,
                "O campo {$field} deve ter até {$maximum} caracteres.",
                'validation_error'
            );
        }

        return $value;
    }
}
