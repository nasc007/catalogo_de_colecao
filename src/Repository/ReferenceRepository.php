<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;

final class ReferenceRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function categories(): array
    {
        return $this->pdo
            ->query('SELECT id, name, slug, created_at FROM categories ORDER BY name')
            ->fetchAll();
    }

    public function locations(): array
    {
        return $this->pdo
            ->query('SELECT id, name, description, created_at FROM locations ORDER BY name')
            ->fetchAll();
    }

    public function createCategory(string $name, string $slug): int
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO categories (name, slug) VALUES (:name, :slug)'
        );
        $statement->execute(['name' => $name, 'slug' => $slug]);

        return (int) $this->pdo->lastInsertId();
    }

    public function createLocation(string $name, ?string $description): int
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO locations (name, description) VALUES (:name, :description)'
        );
        $statement->execute(['name' => $name, 'description' => $description]);

        return (int) $this->pdo->lastInsertId();
    }

    public function category(int $id): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, name, slug, created_at FROM categories WHERE id = :id'
        );
        $statement->execute(['id' => $id]);
        $category = $statement->fetch();

        return $category === false ? null : $category;
    }

    public function location(int $id): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, name, description, created_at FROM locations WHERE id = :id'
        );
        $statement->execute(['id' => $id]);
        $location = $statement->fetch();

        return $location === false ? null : $location;
    }
}
