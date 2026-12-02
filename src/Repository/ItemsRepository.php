<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;
use PDOStatement;

final class ItemsRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return array{items: list<array<string, mixed>>, pagination: array<string, int>, summary: array<string, int|string>}
     */
    public function search(array $filters, int $page, int $perPage): array
    {
        [$where, $parameters] = $this->buildFilters($filters);
        $joins = ' FROM items i
            INNER JOIN categories c ON c.id = i.category_id
            LEFT JOIN locations l ON l.id = i.location_id';

        $summaryStatement = $this->pdo->prepare(
            'SELECT COUNT(*) AS total, COALESCE(SUM(i.purchase_price), 0.00) AS total_value'
            . $joins . $where
        );
        $this->bindParameters($summaryStatement, $parameters);
        $summaryStatement->execute();
        $summary = $summaryStatement->fetch();

        $offset = ($page - 1) * $perPage;
        $itemsStatement = $this->pdo->prepare(
            'SELECT i.*, c.name AS category_name, l.name AS location_name'
            . $joins . $where
            . ' ORDER BY i.created_at DESC, i.id DESC LIMIT :limit OFFSET :offset'
        );
        $this->bindParameters($itemsStatement, $parameters);
        $itemsStatement->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $itemsStatement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $itemsStatement->execute();

        $total = (int) $summary['total'];

        return [
            'items' => $itemsStatement->fetchAll(),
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

    public function findById(int $id): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT i.*, c.name AS category_name, l.name AS location_name
             FROM items i
             INNER JOIN categories c ON c.id = i.category_id
             LEFT JOIN locations l ON l.id = i.location_id
             WHERE i.id = :id'
        );
        $statement->execute(['id' => $id]);
        $item = $statement->fetch();

        return $item === false ? null : $item;
    }

    public function categoryExists(int $id): bool
    {
        return $this->exists('categories', $id);
    }

    public function locationExists(int $id): bool
    {
        return $this->exists('locations', $id);
    }

    public function create(array $item): int
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO items (
                title, sku, subtitle_or_brand, category_id, location_id,
                condition_status, purchase_price, purchase_date, notes
            ) VALUES (
                :title, :sku, :subtitle_or_brand, :category_id, :location_id,
                :condition_status, :purchase_price, :purchase_date, :notes
            )'
        );
        $statement->execute($item);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, array $item): void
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
             WHERE id = :id'
        );
        $statement->execute([...$item, 'id' => $id]);
    }

    public function delete(int $id): void
    {
        $statement = $this->pdo->prepare('DELETE FROM items WHERE id = :id');
        $statement->execute(['id' => $id]);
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

    private function exists(string $table, int $id): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT 1 FROM ' . $table . ' WHERE id = :id LIMIT 1'
        );
        $statement->execute(['id' => $id]);

        return $statement->fetchColumn() !== false;
    }
}
