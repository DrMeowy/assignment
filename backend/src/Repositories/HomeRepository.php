<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class HomeRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string, mixed>|null */
    public function getSiteConfig(string $key): ?array
    {
        $stmt = $this->pdo->prepare('SELECT value_json FROM site_config WHERE config_key = ? LIMIT 1');
        $stmt->execute([$key]);
        $raw = $stmt->fetchColumn();
        if ($raw === false) {
            return null;
        }
        $decoded = json_decode((string) $raw, true);
        return is_array($decoded) ? $decoded : null;
    }

    /** @return list<array<string, mixed>> */
    public function getActiveBlocks(): array
    {
        $now = gmdate('Y-m-d\TH:i:s\Z');
        $stmt = $this->pdo->prepare(
            "SELECT *
             FROM home_blocks
             WHERE is_active = 1
               AND (starts_at IS NULL OR starts_at <= :now1)
               AND (ends_at IS NULL OR ends_at >= :now2)
             ORDER BY sort_order ASC, id ASC"
        );
        $stmt->execute([':now1' => $now, ':now2' => $now]);
        return $stmt->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public function getBlockByKey(string $blockKey): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM home_blocks WHERE block_key = ? AND is_active = 1 LIMIT 1');
        $stmt->execute([$blockKey]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** @return list<array<string, mixed>> */
    public function getBlockItems(int $blockId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM home_block_items WHERE block_id = ? AND is_active = 1 ORDER BY sort_order ASC, id ASC'
        );
        $stmt->execute([$blockId]);
        return $stmt->fetchAll();
    }
}
