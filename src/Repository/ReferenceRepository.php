<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;

final class ReferenceRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function categories(int $userId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, name, slug, created_at
             FROM categories WHERE user_id = :user_id ORDER BY name'
        );
        $statement->execute(['user_id' => $userId]);

        return $statement->fetchAll();
    }

    public function locations(int $userId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, name, description, created_at
             FROM locations WHERE user_id = :user_id ORDER BY name'
        );
        $statement->execute(['user_id' => $userId]);

        return $statement->fetchAll();
    }

    public function createCategory(int $userId, string $name, string $slug): int
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO categories (user_id, name, slug)
             VALUES (:user_id, :name, :slug)'
        );
        $statement->execute(['user_id' => $userId, 'name' => $name, 'slug' => $slug]);

        return (int) $this->pdo->lastInsertId();
    }

    public function createLocation(int $userId, string $name, ?string $description): int
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO locations (user_id, name, description)
             VALUES (:user_id, :name, :description)'
        );
        $statement->execute([
            'user_id' => $userId,
            'name' => $name,
            'description' => $description,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function category(int $userId, int $id): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, name, slug, created_at
             FROM categories WHERE user_id = :user_id AND id = :id'
        );
        $statement->execute(['user_id' => $userId, 'id' => $id]);
        $category = $statement->fetch();

        return $category === false ? null : $category;
    }

    public function location(int $userId, int $id): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, name, description, created_at
             FROM locations WHERE user_id = :user_id AND id = :id'
        );
        $statement->execute(['user_id' => $userId, 'id' => $id]);
        $location = $statement->fetch();

        return $location === false ? null : $location;
    }
}
