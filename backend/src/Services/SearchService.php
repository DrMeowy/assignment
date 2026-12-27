<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\ProductRepository;
use PDO;

final class SearchService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly ProductRepository $productRepo,
    ) {
    }

    /**
     * Hybrid 3-stage fuzzy search:
     *  1) FTS5 unicode61 BM25 (exact, prefix, alias, tag, publisher)
     *  2) FTS5 trigram substring match (queries >= 3 chars)
     *  3) PHP Levenshtein + token similarity fallback for typo tolerance
     *
     * @return array{query: string, did_you_mean: ?string, total: int, items: list<array<string, mixed>>}
     */
    public function search(string $rawQuery, int $limit = 20, ?int $userId = null, bool $logSearch = true): array
    {
        $query = trim($rawQuery);
        $normalized = $this->normalize($query);
        if ($normalized === '') {
            return ['query' => '', 'did_you_mean' => null, 'total' => 0, 'items' => []];
        }

        $scores = [];
        $matchSource = [];

        // Stage 1: FTS5 prefix / token query
        $tokens = array_filter(explode(' ', $normalized), static fn (string $t): bool => $t !== '');
        if ($tokens !== []) {
            $ftsQuery = implode(' AND ', array_map(static fn (string $t): string => '"' . str_replace('"', '', $t) . '"*', $tokens));
            try {
                $stmt = $this->pdo->prepare(
                    'SELECT product_id, bm25(products_fts, 0.0, 10.0, 8.0, 4.0, 3.0, 2.0, 1.0) AS rank_score
                     FROM products_fts
                     WHERE products_fts MATCH :q
                     ORDER BY rank_score ASC
                     LIMIT 40'
                );
                $stmt->execute([':q' => $ftsQuery]);
                foreach ($stmt->fetchAll() as $row) {
                    $pid = (int) $row['product_id'];
                    // SQLite FTS5 bm25() returns negative values; more negative = stronger match
                    $bm25Strength = abs((float) $row['rank_score']);
                    $score = 72.0 + min(26.0, $bm25Strength * 2.5);
                    $scores[$pid] = max($scores[$pid] ?? 0.0, $score);
                    $matchSource[$pid] = 'fts';
                }
            } catch (\Throwable) {
                // Fall through safely to trigram / Levenshtein
            }
        }

        // Stage 2: FTS5 trigram substring match
        if (mb_strlen($normalized) >= 3 && count($scores) < $limit) {
            $triQuery = '"' . str_replace('"', '', $normalized) . '"';
            try {
                $stmt = $this->pdo->prepare(
                    'SELECT product_id FROM products_trigram WHERE products_trigram MATCH :q LIMIT 40'
                );
                $stmt->execute([':q' => $triQuery]);
                foreach ($stmt->fetchAll() as $row) {
                    $pid = (int) $row['product_id'];
                    if (!isset($scores[$pid])) {
                        $scores[$pid] = 68.0;
                        $matchSource[$pid] = 'trigram';
                    }
                }
            } catch (\Throwable) {
                // Safe fallback
            }
        }

        // Stage 3: Typo-tolerant Levenshtein / token similarity scoring & exact-title boost
        $didYouMean = null;
        $candidates = $this->productRepo->fetchSearchCandidates();
        $bestFuzzyScore = 0.0;
        $bestFuzzyTitle = null;

        foreach ($candidates as $cand) {
            $pid = $cand['id'];
            $titleNorm = $this->normalize($cand['title']);
            $aliasNorm = $this->normalize($cand['aliases']);

            // Exact / prefix / shorter base-title boost so "elden" prefers "Elden Ring" over DLC subtitles
            if (isset($scores[$pid])) {
                if ($titleNorm === $normalized) {
                    $scores[$pid] += 30.0;
                } elseif (str_starts_with($titleNorm, $normalized)) {
                    $scores[$pid] += 15.0;
                }
                if (str_contains($titleNorm, $normalized)) {
                    // Prefer concise direct title matches over long DLC titles
                    $scores[$pid] += max(0.0, 6.0 - (mb_strlen($titleNorm) / 18.0));
                }
                continue;
            }

            if (count($scores) < $limit) {
                $sim = $this->fuzzySimilarity($normalized, $titleNorm, $aliasNorm);

                if ($sim >= 0.48) {
                    $pts = round($sim * 70.0, 2);
                    $scores[$pid] = $pts;
                    $matchSource[$pid] = 'fuzzy';
                    if ($sim > $bestFuzzyScore) {
                        $bestFuzzyScore = $sim;
                        $bestFuzzyTitle = $cand['title'];
                    }
                }
            }
        }

        if ($bestFuzzyTitle !== null && $bestFuzzyScore >= 0.52) {
            $bestNorm = $this->normalize($bestFuzzyTitle);
            if (!str_contains($bestNorm, $normalized) && !str_contains($normalized, $bestNorm)) {
                $didYouMean = $bestFuzzyTitle;
            }
        }

        // Sort by score descending, slice to limit
        arsort($scores);
        $orderedIds = array_slice(array_keys($scores), 0, $limit);
        $cards = $this->productRepo->findCardSummariesByIds($orderedIds);

        foreach ($cards as &$card) {
            $pid = (int) $card['id'];
            $card['search_score'] = round($scores[$pid] ?? 0.0, 1);
            $card['match_type'] = $matchSource[$pid] ?? 'fuzzy';
        }
        unset($card);

        if ($logSearch && mb_strlen($normalized) >= 2) {
            $this->logQuery($query, $normalized, count($cards), $userId);
        }

        return [
            'query' => $query,
            'did_you_mean' => $didYouMean,
            'total' => count($scores),
            'items' => $cards,
        ];
    }

    /** @return array{query: string, did_you_mean: ?string, products: list<array<string, mixed>>, platforms: list<array<string, mixed>>, genres: list<array<string, mixed>>, trending: list<string>} */
    public function suggest(string $rawQuery): array
    {
        $query = trim($rawQuery);
        if ($query === '') {
            return [
                'query' => '',
                'did_you_mean' => null,
                'products' => [],
                'platforms' => [],
                'genres' => [],
                'trending' => $this->getTrendingQueries(6),
            ];
        }

        $res = $this->search($query, 6, null, false);
        $like = '%' . $this->normalize($query) . '%';

        $platStmt = $this->pdo->prepare('SELECT slug, name, color_hex FROM platforms WHERE LOWER(name) LIKE ? OR LOWER(slug) LIKE ? LIMIT 3');
        $platStmt->execute([$like, $like]);

        $genStmt = $this->pdo->prepare('SELECT slug, name FROM genres WHERE LOWER(name) LIKE ? OR LOWER(slug) LIKE ? LIMIT 3');
        $genStmt->execute([$like, $like]);

        return [
            'query' => $query,
            'did_you_mean' => $res['did_you_mean'],
            'products' => $res['items'],
            'platforms' => $platStmt->fetchAll(),
            'genres' => $genStmt->fetchAll(),
            'trending' => [],
        ];
    }

    /** @return list<string> */
    public function getTrendingQueries(int $limit = 8): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT normalized_query, COUNT(*) AS cnt
             FROM search_logs
             WHERE results_count > 0
             GROUP BY normalized_query
             ORDER BY cnt DESC, MAX(created_at) DESC
             LIMIT :lim'
        );
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return array_map(static fn (array $r): string => (string) $r['normalized_query'], $stmt->fetchAll());
    }

    /** @return list<int> */
    public function matchProductIds(string $rawQuery, int $limit = 100): array
    {
        $res = $this->search($rawQuery, $limit, null, false);
        return array_map(static fn (array $item): int => (int) $item['id'], $res['items']);
    }

    private function normalize(string $input): string
    {
        $lower = mb_strtolower($input);
        $clean = preg_replace('/[^a-z0-9\s]+/u', ' ', $lower) ?? $lower;
        $collapsed = preg_replace('/\s+/', ' ', trim($clean)) ?? trim($clean);
        return $collapsed;
    }

    private function fuzzySimilarity(string $query, string $title, string $aliases): float
    {
        if ($query === '' || $title === '') {
            return 0.0;
        }
        if (str_contains($title, $query)) {
            return 0.96;
        }

        // Check full-string similarity
        $best = $this->pairSimilarity($query, $title);

        // Check aliases individually
        foreach (explode(' ', $aliases) as $alias) {
            if ($alias !== '') {
                $best = max($best, $this->pairSimilarity($query, $alias) * 0.95);
            }
        }

        // Check token-by-token best match so "eldn rign" matches "elden ring" and "forz 5" matches "forza horizon 5"
        $qTokens = array_values(array_filter(explode(' ', $query), static fn (string $t): bool => $t !== ''));
        $tTokens = array_values(array_filter(explode(' ', $title), static fn (string $t): bool => $t !== ''));
        $tokenSum = 0.0;
        $countedTokens = 0;
        foreach ($qTokens as $qt) {
            if (strlen($qt) < 2 && !ctype_digit($qt)) {
                continue;
            }
            $tBest = 0.0;
            foreach ($tTokens as $tt) {
                if (ctype_digit($qt) && $tt === $qt) {
                    $tBest = 1.0;
                    break;
                }
                if (str_starts_with($tt, $qt)) {
                    $tBest = max($tBest, 0.92);
                } else {
                    $tBest = max($tBest, $this->pairSimilarity($qt, $tt));
                }
            }
            $tokenSum += $tBest;
            $countedTokens++;
        }
        if ($countedTokens > 0) {
            $tokenAvg = $tokenSum / $countedTokens;
            $best = max($best, $tokenAvg);
        }

        return $best;
    }

    private function pairSimilarity(string $a, string $b): float
    {
        $maxLen = max(strlen($a), strlen($b));
        if ($maxLen === 0) {
            return 0.0;
        }
        if ($maxLen <= 255) {
            $dist = levenshtein($a, $b);
            $levScore = 1.0 - ($dist / $maxLen);
        } else {
            $levScore = 0.0;
        }
        similar_text($a, $b, $pct);
        return max($levScore, $pct / 100.0);
    }

    private function logQuery(string $query, string $normalized, int $count, ?int $userId): void
    {
        try {
            $this->pdo->prepare(
                'INSERT INTO search_logs (query, normalized_query, results_count, user_id, created_at) VALUES (?, ?, ?, ?, ?)'
            )->execute([$query, $normalized, $count, $userId, gmdate('Y-m-d\TH:i:s\Z')]);
        } catch (\Throwable) {
            // Non-critical telemetry
        }
    }
}
