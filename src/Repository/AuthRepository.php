<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;

final class AuthRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function findByEmail(string $email): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, email, display_name, password_hash, google_sub
             FROM users WHERE email = :email'
        );
        $statement->execute(['email' => $email]);
        $user = $statement->fetch();

        return $user === false ? null : $user;
    }

    public function findByGoogleSub(string $googleSub): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, email, display_name, password_hash, google_sub
             FROM users WHERE google_sub = :google_sub'
        );
        $statement->execute(['google_sub' => $googleSub]);
        $user = $statement->fetch();

        return $user === false ? null : $user;
    }

    public function createPasswordUser(
        string $email,
        string $displayName,
        string $passwordHash
    ): int {
        $statement = $this->pdo->prepare(
            'INSERT INTO users (email, display_name, password_hash)
             VALUES (:email, :display_name, :password_hash)'
        );
        $statement->execute([
            'email' => $email,
            'display_name' => $displayName,
            'password_hash' => $passwordHash,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function createGoogleUser(
        string $email,
        string $displayName,
        string $googleSub
    ): int {
        $statement = $this->pdo->prepare(
            'INSERT INTO users (email, display_name, google_sub)
             VALUES (:email, :display_name, :google_sub)'
        );
        $statement->execute([
            'email' => $email,
            'display_name' => $displayName,
            'google_sub' => $googleSub,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function findPublicById(int $id): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, email, display_name, created_at FROM users WHERE id = :id'
        );
        $statement->execute(['id' => $id]);
        $user = $statement->fetch();

        return $user === false ? null : $user;
    }
}
