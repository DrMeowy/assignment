<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class UserRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string, mixed>|null */
    public function findByEmail(string $email): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([strtolower(trim($email))]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** @return array<string, mixed>|null */
    public function findPublicById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, email, display_name, role, avatar_url, created_at FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function create(string $email, string $passwordHash, string $displayName): int
    {
        $now = gmdate('Y-m-d\TH:i:s\Z');
        $stmt = $this->pdo->prepare(
            "INSERT INTO users (email, password_hash, display_name, role, created_at, updated_at)
             VALUES (?, ?, ?, 'buyer', ?, ?)"
        );
        $stmt->execute([strtolower(trim($email)), $passwordHash, trim($displayName), $now, $now]);
        return (int) $this->pdo->lastInsertId();
    }

    public function countWishlist(int $userId): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM wishlists WHERE user_id = ?');
        $stmt->execute([$userId]);
        return (int) $stmt->fetchColumn();
    }

    /** @return list<int> */
    public function getWishlistProductIds(int $userId): array
    {
        $stmt = $this->pdo->prepare('SELECT product_id FROM wishlists WHERE user_id = ? ORDER BY created_at DESC');
        $stmt->execute([$userId]);
        return array_map(static fn (array $r): int => (int) $r['product_id'], $stmt->fetchAll());
    }

    public function addWishlist(int $userId, int $productId): void
    {
        $stmt = $this->pdo->prepare('INSERT OR IGNORE INTO wishlists (user_id, product_id, created_at) VALUES (?, ?, ?)');
        $stmt->execute([$userId, $productId, gmdate('Y-m-d\TH:i:s\Z')]);
    }

    public function removeWishlist(int $userId, int $productId): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM wishlists WHERE user_id = ? AND product_id = ?');
        $stmt->execute([$userId, $productId]);
    }
}
