<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;
use PDOStatement;
use Throwable;

final class ItemsRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    private function loadImages(int $userId, array &$items): void
    {
        if ($items === []) {
            return;
        }

        $parameters = ['user_id' => $userId];
        $placeholders = [];
        foreach ($items as $index => $item) {
            $name = 'item_' . $index;
            $placeholders[] = ':' . $name;
            $parameters[$name] = (int) $item['id'];
            $items[$index]['images'] = [];
        }

        $statement = $this->pdo->prepare(
            'SELECT id, item_id, position, image_path, created_at
             FROM item_images
             WHERE user_id = :user_id AND item_id IN (' . implode(', ', $placeholders) . ')
             ORDER BY item_id, position'
        );
        $statement->execute($parameters);
        $imagesByItem = [];
        foreach ($statement->fetchAll() as $image) {
            $imagesByItem[(int) $image['item_id']][] = $image;
        }
        foreach ($items as &$item) {
            $item['images'] = $imagesByItem[(int) $item['id']] ?? [];
        }
        unset($item);
    }

    private function findImageForUpdate(int $userId, int $itemId, int $imageId): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, position, image_path, created_at
             FROM item_images
             WHERE user_id = :user_id AND item_id = :item_id AND id = :image_id
             FOR UPDATE'
        );
        $statement->execute([
            'user_id' => $userId,
            'item_id' => $itemId,
            'image_id' => $imageId,
        ]);
        $image = $statement->fetch();

        return $image === false ? null : $image;
    }

    /**
     * @return array{items: list<array<string, mixed>>, pagination: array<string, int>, summary: array<string, int|string>}
     */
    public function search(int $userId, array $filters, int $page, int $perPage): array
    {
        [$where, $parameters] = $this->buildFilters($filters);
        $joins = ' FROM items i
            INNER JOIN categories c ON c.id = i.category_id AND c.user_id = i.user_id
            LEFT JOIN locations l ON l.id = i.location_id AND l.user_id = i.user_id';
        $where = $where === ''
            ? ' WHERE i.user_id = :user_id'
            : $where . ' AND i.user_id = :user_id';
        $parameters['user_id'] = $userId;

        $summaryStatement = $this->pdo->prepare(
            'SELECT COUNT(*) AS total, COALESCE(SUM(i.purchase_price), 0.00) AS total_value'
            . $joins . $where
        );
        $this->bindParameters($summaryStatement, $parameters);
        $summaryStatement->execute();
        $summary = $summaryStatement->fetch();

        $offset = ($page - 1) * $perPage;
        $itemsStatement = $this->pdo->prepare(
            'SELECT i.id, i.title, i.sku, i.subtitle_or_brand, i.category_id,
                    i.location_id, i.condition_status, i.purchase_price,
                    i.purchase_date, i.notes, i.created_at,
                    i.updated_at, c.name AS category_name, l.name AS location_name'
            . $joins . $where
            . ' ORDER BY i.created_at DESC, i.id DESC LIMIT :limit OFFSET :offset'
        );
        $this->bindParameters($itemsStatement, $parameters);
        $itemsStatement->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $itemsStatement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $itemsStatement->execute();

        $total = (int) $summary['total'];
        $items = $itemsStatement->fetchAll();
        $this->loadImages($userId, $items);

        return [
            'items' => $items,
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'pages' => $total === 0 ? 0 : (int) ceil($total / $perPage),
            ],
            'summary' => [
                'count' => $total,
                'total_value' => (string) $summary['total_value'],
            ],
        ];
    }

    public function findById(int $userId, int $id): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT i.id, i.title, i.sku, i.subtitle_or_brand, i.category_id,
                    i.location_id, i.condition_status, i.purchase_price,
                    i.purchase_date, i.notes, i.created_at,
                    i.updated_at, c.name AS category_name, l.name AS location_name
             FROM items i
             INNER JOIN categories c ON c.id = i.category_id AND c.user_id = i.user_id
             LEFT JOIN locations l ON l.id = i.location_id AND l.user_id = i.user_id
             WHERE i.user_id = :user_id AND i.id = :id'
        );
        $statement->execute(['user_id' => $userId, 'id' => $id]);
        $item = $statement->fetch();

        if ($item === false) {
            return null;
        }
        $items = [$item];
        $this->loadImages($userId, $items);

        return $items[0];
    }

    public function categoryExists(int $userId, int $id): bool
    {
        return $this->exists('categories', $userId, $id);
    }

    public function locationExists(int $userId, int $id): bool
    {
        return $this->exists('locations', $userId, $id);
    }

    public function create(int $userId, array $item): int
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO items (
                user_id, title, sku, subtitle_or_brand, category_id, location_id,
                condition_status, purchase_price, purchase_date, notes
            ) VALUES (
                :user_id, :title, :sku, :subtitle_or_brand, :category_id, :location_id,
                :condition_status, :purchase_price, :purchase_date, :notes
            )'
        );
        $statement->execute(['user_id' => $userId, ...$item]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $userId, int $id, array $item): void
    {
        $statement = $this->pdo->prepare(
            'UPDATE items SET
                title = :title,
                sku = :sku,
                subtitle_or_brand = :subtitle_or_brand,
                category_id = :category_id,
                location_id = :location_id,
                condition_status = :condition_status,
                purchase_price = :purchase_price,
                purchase_date = :purchase_date,
                notes = :notes
             WHERE id = :id AND user_id = :user_id'
        );
        $statement->execute([...$item, 'id' => $id, 'user_id' => $userId]);
    }

    /**
     * @param list<string> $imagePaths
     */
    public function addImages(int $userId, int $itemId, array $imagePaths): ?bool
    {
        if ($imagePaths === []) {
            return true;
        }

        $this->pdo->beginTransaction();
        try {
            $itemStatement = $this->pdo->prepare(
                'SELECT id FROM items WHERE user_id = :user_id AND id = :item_id FOR UPDATE'
            );
            $itemStatement->execute(['user_id' => $userId, 'item_id' => $itemId]);
            if ($itemStatement->fetchColumn() === false) {
                $this->pdo->rollBack();
                return null;
            }

            $positionsStatement = $this->pdo->prepare(
                'SELECT position FROM item_images
                 WHERE user_id = :user_id AND item_id = :item_id FOR UPDATE'
            );
            $positionsStatement->execute(['user_id' => $userId, 'item_id' => $itemId]);
            $positions = array_map('intval', $positionsStatement->fetchAll(PDO::FETCH_COLUMN));
            if (count($positions) + count($imagePaths) > 5) {
                $this->pdo->rollBack();
                return false;
            }

            $insert = $this->pdo->prepare(
                'INSERT INTO item_images (user_id, item_id, position, image_path)
                 VALUES (:user_id, :item_id, :position, :image_path)'
            );
            foreach ($imagePaths as $path) {
                $position = 1;
                while (in_array($position, $positions, true)) {
                    $position++;
                }
                $insert->execute([
                    'user_id' => $userId,
                    'item_id' => $itemId,
                    'position' => $position,
                    'image_path' => $path,
                ]);
                $positions[] = $position;
            }
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }

        return true;
    }

    public function findImage(int $userId, int $itemId, int $imageId): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, position, image_path, created_at
             FROM item_images
             WHERE user_id = :user_id AND item_id = :item_id AND id = :image_id'
        );
        $statement->execute([
            'user_id' => $userId,
            'item_id' => $itemId,
            'image_id' => $imageId,
        ]);
        $image = $statement->fetch();

        return $image === false ? null : $image;
    }

    public function deleteImage(int $userId, int $itemId, int $imageId): ?array
    {
        $this->pdo->beginTransaction();
        try {
            $image = $this->findImageForUpdate($userId, $itemId, $imageId);
            if ($image === null) {
                $this->pdo->rollBack();
                return null;
            }
            $delete = $this->pdo->prepare(
                'DELETE FROM item_images
                 WHERE user_id = :user_id AND item_id = :item_id AND id = :image_id'
            );
            $delete->execute([
                'user_id' => $userId,
                'item_id' => $itemId,
                'image_id' => $imageId,
            ]);
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }

        return $image;
    }

    public function delete(int $userId, int $id): void
    {
        $statement = $this->pdo->prepare(
            'DELETE FROM items WHERE id = :id AND user_id = :user_id'
        );
        $statement->execute(['id' => $id, 'user_id' => $userId]);
    }

    /**
     * @return array{0: string, 1: array<string, int|string>}
     */
    private function buildFilters(array $filters): array
    {
        $conditions = [];
        $parameters = [];

        if (isset($filters['q'])) {
            $escaped = strtr($filters['q'], ['!' => '!!', '%' => '!%', '_' => '!_']);
            $pattern = '%' . $escaped . '%';
            $conditions[] = '(i.title LIKE :q_title ESCAPE \'!\''
                . ' OR i.sku LIKE :q_sku ESCAPE \'!\''
                . ' OR i.subtitle_or_brand LIKE :q_brand ESCAPE \'!\''
                . ' OR i.notes LIKE :q_notes ESCAPE \'!\''
                . ' OR l.name LIKE :q_location ESCAPE \'!\')';
            $parameters += [
                'q_title' => $pattern,
                'q_sku' => $pattern,
                'q_brand' => $pattern,
                'q_notes' => $pattern,
                'q_location' => $pattern,
            ];
        }

        foreach ([
            'category_id' => 'i.category_id',
            'location_id' => 'i.location_id',
            'condition_status' => 'i.condition_status',
        ] as $filter => $column) {
            if (isset($filters[$filter])) {
                $conditions[] = $column . ' = :' . $filter;
                $parameters[$filter] = $filters[$filter];
            }
        }

        return [
            $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions),
            $parameters,
        ];
    }

    /**
     * @param array<string, int|string> $parameters
     */
    private function bindParameters(PDOStatement $statement, array $parameters): void
    {
        foreach ($parameters as $name => $value) {
            $statement->bindValue(
                ':' . $name,
                $value,
                is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR
            );
        }
    }

    private function exists(string $table, int $userId, int $id): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT 1 FROM ' . $table . ' WHERE user_id = :user_id AND id = :id LIMIT 1'
        );
        $statement->execute(['user_id' => $userId, 'id' => $id]);

        return $statement->fetchColumn() !== false;
    }
}
