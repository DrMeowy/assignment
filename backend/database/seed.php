<?php

declare(strict_types=1);

use App\Core\Crypto;

/**
 * Generates crisp, stylized SVG artwork locally so the marketplace renders offline
 * with zero broken external image links.
 */
function generateCoverSvg(string $path, string $title, string $subtitle, string $accent1, string $accent2, string $badge = ''): void
{
    $dir = dirname($path);
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }

    $safeTitle = htmlspecialchars($title, ENT_QUOTES | ENT_XML1, 'UTF-8');
    $safeSub = htmlspecialchars(strtoupper($subtitle), ENT_QUOTES | ENT_XML1, 'UTF-8');
    $safeBadge = htmlspecialchars(strtoupper($badge), ENT_QUOTES | ENT_XML1, 'UTF-8');

    $words = explode(' ', $title);
    $lines = [];
    $current = '';
    foreach ($words as $w) {
        if (strlen($current . ' ' . $w) > 15 && $current !== '') {
            $lines[] = $current;
            $current = $w;
        } else {
            $current = $current === '' ? $w : $current . ' ' . $w;
        }
    }
    if ($current !== '') {
        $lines[] = $current;
    }
    $lines = array_slice($lines, 0, 3);

    $titleSvg = '';
    $startY = 390 - (count($lines) - 1) * 28;
    foreach ($lines as $idx => $line) {
        $y = $startY + $idx * 34;
        $safeLine = htmlspecialchars($line, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $titleSvg .= "<text x=\"24\" y=\"{$y}\" font-family=\"'Plus Jakarta Sans','Segoe UI',system-ui,sans-serif\" font-size=\"27\" font-weight=\"800\" fill=\"#FFFFFF\" letter-spacing=\"-0.5\">{$safeLine}</text>\n";
    }

    $seed = abs(crc32($title));
    $cx1 = 60 + ($seed % 240);
    $cy1 = 90 + ($seed % 140);
    $cx2 = 80 + (($seed >> 4) % 220);
    $cy2 = 220 + (($seed >> 6) % 120);
    $r1 = 110 + ($seed % 70);
    $r2 = 80 + (($seed >> 3) % 60);

    $badgeSvg = '';
    if ($safeBadge !== '') {
        $bw = max(68, strlen($badge) * 8 + 20);
        $badgeSvg = <<<SVG
        <rect x="20" y="20" width="{$bw}" height="26" rx="6" fill="rgba(16,8,38,0.72)" stroke="{$accent2}" stroke-opacity="0.65" stroke-width="1"/>
        <text x="30" y="37" font-family="'Plus Jakarta Sans','Segoe UI',system-ui,sans-serif" font-size="11" font-weight="700" fill="#FFFFFF" letter-spacing="0.8">{$safeBadge}</text>
SVG;
    }

    $svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 360 480" width="360" height="480">
  <defs>
    <linearGradient id="bg" x1="0%" y1="0%" x2="100%" y2="100%">
      <stop offset="0%" stop-color="{$accent1}"/>
      <stop offset="100%" stop-color="{$accent2}"/>
    </linearGradient>
    <linearGradient id="fade" x1="0%" y1="25%" x2="0%" y2="100%">
      <stop offset="0%" stop-color="rgba(13,6,34,0)"/>
      <stop offset="68%" stop-color="rgba(13,6,34,0.78)"/>
      <stop offset="100%" stop-color="rgba(10,4,28,0.97)"/>
    </linearGradient>
    <radialGradient id="glow1" cx="50%" cy="50%" r="50%">
      <stop offset="0%" stop-color="#FFFFFF" stop-opacity="0.28"/>
      <stop offset="100%" stop-color="#FFFFFF" stop-opacity="0"/>
    </radialGradient>
    <pattern id="grid" width="32" height="32" patternUnits="userSpaceOnUse">
      <path d="M 32 0 L 0 0 0 32" fill="none" stroke="rgba(255,255,255,0.06)" stroke-width="1"/>
    </pattern>
  </defs>
  <rect width="360" height="480" fill="url(#bg)"/>
  <rect width="360" height="480" fill="url(#grid)"/>
  <circle cx="{$cx1}" cy="{$cy1}" r="{$r1}" fill="url(#glow1)"/>
  <circle cx="{$cx2}" cy="{$cy2}" r="{$r2}" fill="{$accent1}" opacity="0.35"/>
  <polygon points="0,310 175,185 360,260 360,480 0,480" fill="rgba(255,255,255,0.06)"/>
  <polygon points="360,120 220,255 360,340" fill="rgba(0,0,0,0.16)"/>
  <rect x="24" y="132" width="66" height="6" rx="3" fill="#FFD500" opacity="0.85"/>
  <rect width="360" height="480" fill="url(#fade)"/>
  {$badgeSvg}
  <text x="24" y="438" font-family="'Plus Jakarta Sans','Segoe UI',system-ui,sans-serif" font-size="11" font-weight="700" fill="#FAD318" letter-spacing="1.4">{$safeSub}</text>
  {$titleSvg}
</svg>
SVG;

    file_put_contents($path, $svg);
}

function generateWideSvg(string $path, string $eyebrow, string $title, string $accent1, string $accent2): void
{
    $dir = dirname($path);
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }

    $safeEyebrow = htmlspecialchars(strtoupper($eyebrow), ENT_QUOTES | ENT_XML1, 'UTF-8');
    $safeTitle = htmlspecialchars($title, ENT_QUOTES | ENT_XML1, 'UTF-8');
    $seed = abs(crc32($title));
    $rx = 760 + ($seed % 260);
    $ry = 140 + ($seed % 180);

    $svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1200 460" width="1200" height="460">
  <defs>
    <linearGradient id="bgw" x1="0%" y1="0%" x2="100%" y2="100%">
      <stop offset="0%" stop-color="{$accent1}"/>
      <stop offset="55%" stop-color="{$accent2}"/>
      <stop offset="100%" stop-color="#140533"/>
    </linearGradient>
    <radialGradient id="spot" cx="76%" cy="42%" r="48%">
      <stop offset="0%" stop-color="#FFFFFF" stop-opacity="0.26"/>
      <stop offset="100%" stop-color="#FFFFFF" stop-opacity="0"/>
    </radialGradient>
    <pattern id="diag" width="28" height="28" patternUnits="userSpaceOnUse" patternTransform="rotate(28)">
      <line x1="0" y1="0" x2="0" y2="28" stroke="rgba(255,255,255,0.05)" stroke-width="2"/>
    </pattern>
  </defs>
  <rect width="1200" height="460" fill="url(#bgw)"/>
  <rect width="1200" height="460" fill="url(#diag)"/>
  <rect width="1200" height="460" fill="url(#spot)"/>
  <circle cx="{$rx}" cy="{$ry}" r="220" fill="none" stroke="rgba(255,255,255,0.14)" stroke-width="2"/>
  <circle cx="{$rx}" cy="{$ry}" r="140" fill="rgba(255,213,0,0.08)" stroke="rgba(255,213,0,0.28)" stroke-width="1.5"/>
  <polygon points="820,460 1060,90 1200,190 1200,460" fill="rgba(16,4,42,0.34)"/>
  <polygon points="620,460 910,200 1120,460" fill="rgba(255,255,255,0.04)"/>
  <rect x="0" y="0" width="1200" height="460" fill="rgba(12,4,32,0.18)"/>
  <text x="64" y="138" font-family="'Plus Jakarta Sans','Segoe UI',system-ui,sans-serif" font-size="14" font-weight="800" fill="#FAD318" letter-spacing="2.2" opacity="0.22">{$safeEyebrow}</text>
  <text x="64" y="210" font-family="'Plus Jakarta Sans','Segoe UI',system-ui,sans-serif" font-size="52" font-weight="900" fill="#FFFFFF" opacity="0.09" letter-spacing="-1.5">{$safeTitle}</text>
</svg>
SVG;

    file_put_contents($path, $svg);
}

function generateDigitalKey(string $prefix = 'ENEB'): string
{
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $seg = static function (int $len) use ($chars): string {
        $out = '';
        $max = strlen($chars) - 1;
        for ($i = 0; $i < $len; $i++) {
            $out .= $chars[random_int(0, $max)];
        }
        return $out;
    };
    return "{$prefix}-{$seg(4)}-{$seg(4)}-{$seg(4)}";
}

function rebuildSearchIndexes(PDO $pdo): void
{
    $pdo->exec('DELETE FROM products_fts;');
    $pdo->exec('DELETE FROM products_trigram;');

    $rows = $pdo->query(
        "SELECT
            p.id,
            p.title,
            p.description,
            COALESCE(pub.name, '') AS publisher,
            COALESCE(dev.name, '') AS developer,
            COALESCE((SELECT GROUP_CONCAT(alias, ' ') FROM product_search_aliases a WHERE a.product_id = p.id), '') AS aliases,
            COALESCE((SELECT GROUP_CONCAT(t.name, ' ') FROM product_tags pt JOIN tags t ON t.id = pt.tag_id WHERE pt.product_id = p.id), '') AS tags,
            COALESCE((SELECT GROUP_CONCAT(g.name, ' ') FROM product_genres pg JOIN genres g ON g.id = pg.genre_id WHERE pg.product_id = p.id), '') AS genres
         FROM products p
         LEFT JOIN publishers pub ON pub.id = p.publisher_id
         LEFT JOIN developers dev ON dev.id = p.developer_id
         WHERE p.is_active = 1"
    )->fetchAll();

    $insFts = $pdo->prepare(
        'INSERT INTO products_fts (product_id, title, aliases, tags, publisher, developer, description)
         VALUES (:id, :title, :aliases, :tags, :pub, :dev, :desc)'
    );
    $insTri = $pdo->prepare(
        'INSERT INTO products_trigram (product_id, search_text) VALUES (:id, :txt)'
    );

    foreach ($rows as $row) {
        $tagsCombined = trim($row['tags'] . ' ' . $row['genres']);
        $insFts->execute([
            ':id' => $row['id'],
            ':title' => $row['title'],
            ':aliases' => $row['aliases'],
            ':tags' => $tagsCombined,
            ':pub' => $row['publisher'],
            ':dev' => $row['developer'],
            ':desc' => $row['description'],
        ]);
        $searchText = mb_strtolower(trim(implode(' ', [
            $row['title'],
            $row['aliases'],
            $tagsCombined,
            $row['publisher'],
            $row['developer'],
        ])));
        $insTri->execute([
            ':id' => $row['id'],
            ':txt' => $searchText,
        ]);
    }
}

function seedMarketplace(PDO $pdo, array $config): void
{
    $existingUsers = (int) $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
    if ($existingUsers > 0) {
        echo "Database already seeded ({$existingUsers} products). Skipping seed.\n";
        rebuildSearchIndexes($pdo);
        return;
    }

    $crypto = new Crypto((string) $config['vault_secret']);
    $assetsDir = (string) $config['assets_dir'];
    $now = gmdate('Y-m-d\TH:i:s\Z');

    $pdo->beginTransaction();

    try {
        // 1. Currencies
        $currencies = [
            ['EUR', 'Euro', '€', 1.0, 2, 1],
            ['USD', 'US Dollar', '$', 1.09, 2, 0],
            ['GBP', 'British Pound', '£', 0.85, 2, 0],
        ];
        $stmt = $pdo->prepare('INSERT INTO currencies (code, name, symbol, rate_from_eur, decimal_places, is_default) VALUES (?, ?, ?, ?, ?, ?)');
        foreach ($currencies as $c) {
            $stmt->execute($c);
        }

        // 2. Demo Users
        $stmtUser = $pdo->prepare(
            'INSERT INTO users (email, password_hash, display_name, role, avatar_url, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $demoPass = password_hash('DemoPass123!', PASSWORD_BCRYPT);
        $stmtUser->execute(['demo@eneb.local', $demoPass, 'Alex Gamer', 'buyer', null, $now, $now]);
        $demoUserId = (int) $pdo->lastInsertId();

        $stmtUser->execute(['admin@eneb.local', password_hash('AdminPass123!', PASSWORD_BCRYPT), 'Marketplace Admin', 'admin', null, $now, $now]);

        // 3. Sellers
        $sellersData = [
            ['keyvault-pro', 'KeyVault Pro', 'Top-rated EU wholesaler specializing in instant Steam & Xbox keys.', 1, '2021-03-14T10:00:00Z', 48920, 4.94, 6214, 'Instant (< 1 min)'],
            ['pixeldrop-store', 'PixelDrop Store', 'Authorized digital distributor with 24/7 automated key delivery.', 1, '2020-11-02T10:00:00Z', 31450, 4.86, 4120, 'Instant (< 1 min)'],
            ['nordickeys', 'NordicKeys', 'Competitive regional & global pricing with rock-solid support.', 1, '2022-05-19T10:00:00Z', 18740, 4.79, 2108, 'Instant (< 2 min)'],
            ['hyperloot', 'HyperLoot Digital', 'Verified indie and AAA key partner across PC and console platforms.', 1, '2019-08-25T10:00:00Z', 64210, 4.91, 8932, 'Instant (< 1 min)'],
            ['gamersbay', 'GamersBay EU', 'Fast fulfillment for DLCs, expansions, and prepaid gift cards.', 1, '2023-01-10T10:00:00Z', 9640, 4.68, 945, 'Under 5 min'],
            ['arcadenexus', 'ArcadeNexus', 'Independent marketplace seller offering flash discounts daily.', 0, '2024-02-04T10:00:00Z', 4120, 4.55, 389, 'Instant (< 3 min)'],
        ];
        $stmtSeller = $pdo->prepare(
            'INSERT INTO sellers (slug, name, description, is_verified, joined_at, total_sales, avg_rating, rating_count, response_time_label)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $sellerIds = [];
        foreach ($sellersData as $s) {
            $stmtSeller->execute($s);
            $sellerIds[$s[0]] = (int) $pdo->lastInsertId();
        }

        // 4. Platforms
        $platformsData = [
            ['steam', 'Steam', 'steam', '#1B2838', 1],
            ['xbox', 'Xbox Live', 'xbox', '#107C10', 2],
            ['playstation', 'PlayStation', 'playstation', '#00439C', 3],
            ['nintendo', 'Nintendo eShop', 'nintendo', '#E60012', 4],
            ['epic', 'Epic Games', 'epic', '#2A2A2A', 5],
            ['gog', 'GOG.com', 'gog', '#7B2CBF', 6],
            ['battlenet', 'Battle.net', 'battlenet', '#009AE4', 7],
            ['ea-app', 'EA App', 'ea', '#FF4747', 8],
        ];
        $stmtPlat = $pdo->prepare('INSERT INTO platforms (slug, name, icon_key, color_hex, sort_order) VALUES (?, ?, ?, ?, ?)');
        $platformIds = [];
        foreach ($platformsData as $p) {
            $stmtPlat->execute($p);
            $platformIds[$p[0]] = (int) $pdo->lastInsertId();
        }

        // 5. Product Types
        $typesData = [
            ['game', 'Game Key', 1],
            ['dlc', 'DLC & Expansion', 2],
            ['gift-card', 'Gift Card', 3],
            ['subscription', 'Subscription', 4],
            ['software', 'Software', 5],
        ];
        $stmtType = $pdo->prepare('INSERT INTO product_types (slug, name, sort_order) VALUES (?, ?, ?)');
        $typeIds = [];
        foreach ($typesData as $t) {
            $stmtType->execute($t);
            $typeIds[$t[0]] = (int) $pdo->lastInsertId();
        }

        // 6. Regions
        $regionsData = [
            ['GLOBAL', 'Global', 1, 'GL', 1],
            ['EU', 'Europe', 0, 'EU', 2],
            ['NA', 'North America', 0, 'US', 3],
            ['UK', 'United Kingdom', 0, 'GB', 4],
            ['ASIA', 'Asia', 0, 'JP', 5],
            ['LATAM', 'Latin America', 0, 'BR', 6],
        ];
        $stmtReg = $pdo->prepare('INSERT INTO regions (code, name, is_global, flag_code, sort_order) VALUES (?, ?, ?, ?, ?)');
        $regionIds = [];
        foreach ($regionsData as $r) {
            $stmtReg->execute($r);
            $regionIds[$r[0]] = (int) $pdo->lastInsertId();
        }

        // 7. Genres
        $genresData = [
            ['action', 'Action', 1],
            ['rpg', 'RPG', 2],
            ['open-world', 'Open World', 3],
            ['adventure', 'Adventure', 4],
            ['shooter', 'Shooter', 5],
            ['strategy', 'Strategy', 6],
            ['simulation', 'Simulation', 7],
            ['sports', 'Sports & Racing', 8],
            ['indie', 'Indie', 9],
            ['horror', 'Horror', 10],
            ['sci-fi', 'Sci-Fi', 11],
            ['co-op', 'Co-op', 12],
        ];
        $stmtGenre = $pdo->prepare('INSERT INTO genres (slug, name, sort_order) VALUES (?, ?, ?)');
        $genreIds = [];
        foreach ($genresData as $g) {
            $stmtGenre->execute($g);
            $genreIds[$g[0]] = (int) $pdo->lastInsertId();
        }

        // 8. Publishers & Developers
        $pubNames = [
            'bandai-namco' => 'Bandai Namco',
            'cd-projekt' => 'CD Projekt',
            'larian' => 'Larian Studios',
            'rockstar' => 'Rockstar Games',
            'sony' => 'PlayStation PC',
            'capcom' => 'Capcom',
            'sega' => 'SEGA',
            'ea' => 'Electronic Arts',
            'valve' => 'Valve',
            'microsoft' => 'Xbox Game Studios',
            'team-cherry' => 'Team Cherry',
            'supergiant' => 'Supergiant Games',
            're-logic' => 'Re-Logic',
            'coffee-stain' => 'Coffee Stain',
            'nintendo' => 'Nintendo',
            'blizzard' => 'Blizzard Entertainment',
            'paradox' => 'Paradox Interactive',
        ];
        $pubIds = [];
        $stmtPub = $pdo->prepare('INSERT INTO publishers (slug, name) VALUES (?, ?)');
        $stmtDev = $pdo->prepare('INSERT INTO developers (slug, name) VALUES (?, ?)');
        $devIds = [];
        foreach ($pubNames as $slug => $name) {
            $stmtPub->execute([$slug, $name]);
            $pubIds[$slug] = (int) $pdo->lastInsertId();
            $stmtDev->execute([$slug, $name]);
            $devIds[$slug] = (int) $pdo->lastInsertId();
        }

        // 9. Tags
        $tagNames = [
            'singleplayer' => 'Singleplayer',
            'multiplayer' => 'Multiplayer',
            'controller-support' => 'Controller Support',
            'souls-like' => 'Souls-like',
            'story-rich' => 'Story Rich',
            'award-winner' => 'Award Winner',
            'best-seller' => 'Best Seller',
            'pre-order' => 'Pre-Order',
            'budget' => 'Under €10',
            'instant-card' => 'Digital Code',
            'steam-deck' => 'Steam Deck Verified',
        ];
        $tagIds = [];
        $stmtTag = $pdo->prepare('INSERT INTO tags (slug, name) VALUES (?, ?)');
        foreach ($tagNames as $slug => $name) {
            $stmtTag->execute([$slug, $name]);
            $tagIds[$slug] = (int) $pdo->lastInsertId();
        }

        // 10. Products (24 rich marketplace listings)
        $products = [
            [
                'slug' => 'elden-ring',
                'title' => 'Elden Ring',
                'subtitle' => 'Rise, Tarnished',
                'short' => 'An expansive fantasy action-RPG forged by Hidetaka Miyazaki and George R. R. Martin.',
                'desc' => 'Journey through the Lands Between, a breathtaking open world brimming with danger, ancient ruins, and colossal bosses. Master diverse builds, spells, and ashes of war as you seek to become Elden Lord.',
                'type' => 'game', 'pub' => 'bandai-namco', 'dev' => 'bandai-namco', 'release' => '2022-02-25', 'meta' => 96, 'age' => 'PEGI 16', 'msrp' => 5999,
                'featured' => 1, 'pop' => 99.5, 'sales' => 14820,
                'colors' => ['#2B1B0F', '#B6862D'], 'badge' => 'GOTY',
                'genres' => ['rpg', 'action', 'open-world'], 'tags' => ['singleplayer', 'souls-like', 'award-winner', 'best-seller', 'controller-support'],
                'aliases' => ['ER', 'Elden', 'Eldenring', 'FromSoftware'],
                'editions' => ['standard' => 'Standard Edition', 'deluxe' => 'Deluxe Edition'],
                'platforms' => ['steam', 'xbox', 'playstation'],
                'base_price' => 3149,
            ],
            [
                'slug' => 'cyberpunk-2077',
                'title' => 'Cyberpunk 2077',
                'subtitle' => 'Welcome to Night City',
                'short' => 'Open-world sci-fi RPG set in the neon-drenched metropolis of Night City.',
                'desc' => 'Play as V, a mercenary outlaw chasing a one-of-a-kind cybernetic implant that is the key to immortality. Customize your cyberware, skillset, and playstyle to carve out your legend across six sprawling districts.',
                'type' => 'game', 'pub' => 'cd-projekt', 'dev' => 'cd-projekt', 'release' => '2020-12-10', 'meta' => 86, 'age' => 'PEGI 18', 'msrp' => 5999,
                'featured' => 1, 'pop' => 97.2, 'sales' => 13200,
                'colors' => ['#11162B', '#E5B80B'], 'badge' => 'HOT',
                'genres' => ['rpg', 'open-world', 'sci-fi', 'shooter'], 'tags' => ['singleplayer', 'story-rich', 'best-seller', 'steam-deck'],
                'aliases' => ['CP2077', 'CP77', 'Cyber Punk', 'Night City'],
                'editions' => ['standard' => 'Standard Edition', 'ultimate' => 'Ultimate Edition'],
                'platforms' => ['steam', 'gog', 'epic', 'xbox'],
                'base_price' => 2299,
            ],
            [
                'slug' => 'baldurs-gate-3',
                'title' => "Baldur's Gate 3",
                'subtitle' => 'Gather Your Party',
                'short' => 'Next-generation party RPG set in the Dungeons & Dragons universe.',
                'desc' => 'Return to the Forgotten Realms in a sweeping tale of fellowship and betrayal, sacrifice and survival. Every choice reshapes companions, factions, and tactical turn-based combat encounters.',
                'type' => 'game', 'pub' => 'larian', 'dev' => 'larian', 'release' => '2023-08-03', 'meta' => 96, 'age' => 'PEGI 18', 'msrp' => 5999,
                'featured' => 1, 'pop' => 98.8, 'sales' => 15940,
                'colors' => ['#2B0E2E', '#9C27B0'], 'badge' => 'TOP RATED',
                'genres' => ['rpg', 'strategy', 'co-op', 'adventure'], 'tags' => ['singleplayer', 'multiplayer', 'story-rich', 'award-winner', 'best-seller'],
                'aliases' => ['BG3', 'Baldurs Gate', 'D&D', 'Larian'],
                'editions' => ['standard' => 'Standard Edition', 'deluxe' => 'Digital Deluxe'],
                'platforms' => ['steam', 'gog', 'playstation'],
                'base_price' => 4199,
            ],
            [
                'slug' => 'red-dead-redemption-2',
                'title' => 'Red Dead Redemption 2',
                'subtitle' => 'Outlaws for Life',
                'short' => 'Epic tale of honor and survival across America’s unforgiving frontier.',
                'desc' => 'Arthur Morgan and the Van der Linde gang are outlaws on the run. Rob, fight, and steal your way across the rugged heartland of America while deciding between ideals and loyalty.',
                'type' => 'game', 'pub' => 'rockstar', 'dev' => 'rockstar', 'release' => '2019-11-05', 'meta' => 93, 'age' => 'PEGI 18', 'msrp' => 5999,
                'featured' => 1, 'pop' => 96.4, 'sales' => 18100,
                'colors' => ['#3A0D0E', '#D13B2E'], 'badge' => '-70%',
                'genres' => ['action', 'open-world', 'adventure'], 'tags' => ['singleplayer', 'story-rich', 'best-seller', 'award-winner'],
                'aliases' => ['RDR2', 'Red Dead', 'Arthur Morgan', 'Cowboy'],
                'editions' => ['standard' => 'Standard Edition', 'ultimate' => 'Ultimate Edition'],
                'platforms' => ['steam', 'epic', 'xbox'],
                'base_price' => 1749,
            ],
            [
                'slug' => 'witcher-3-wild-hunt',
                'title' => 'The Witcher 3: Wild Hunt',
                'subtitle' => 'Complete Edition',
                'short' => 'Monster-hunting dark fantasy RPG packed with unforgettable quests.',
                'desc' => 'Become Geralt of Rivia, a professional monster slayer tasked with tracking down a child of prophecy across war-torn kingdoms and windswept islands.',
                'type' => 'game', 'pub' => 'cd-projekt', 'dev' => 'cd-projekt', 'release' => '2015-05-19', 'meta' => 93, 'age' => 'PEGI 18', 'msrp' => 3999,
                'featured' => 0, 'pop' => 94.1, 'sales' => 21400,
                'colors' => ['#112433', '#2F8EA6'], 'badge' => 'CLASSIC',
                'genres' => ['rpg', 'open-world', 'action'], 'tags' => ['singleplayer', 'story-rich', 'award-winner', 'budget', 'steam-deck'],
                'aliases' => ['Witcher', 'W3', 'Geralt', 'TW3'],
                'editions' => ['standard' => 'Standard Edition', 'complete' => 'Complete Edition'],
                'platforms' => ['steam', 'gog', 'xbox', 'playstation'],
                'base_price' => 899,
            ],
            [
                'slug' => 'gta-v-premium',
                'title' => 'Grand Theft Auto V',
                'subtitle' => 'Premium Online Edition',
                'short' => 'Blockbuster open-world crime epic including GTA Online access.',
                'desc' => 'Switch seamlessly between three unforgettable criminals pulling off daring heists across Los Santos and Blaine County, then jump straight into GTA Online.',
                'type' => 'game', 'pub' => 'rockstar', 'dev' => 'rockstar', 'release' => '2015-04-14', 'meta' => 96, 'age' => 'PEGI 18', 'msrp' => 2999,
                'featured' => 0, 'pop' => 95.3, 'sales' => 29300,
                'colors' => ['#0E3323', '#2EB872'], 'badge' => 'BEST SELLER',
                'genres' => ['action', 'open-world', 'shooter'], 'tags' => ['multiplayer', 'best-seller', 'singleplayer'],
                'aliases' => ['GTAV', 'GTA 5', 'GTA5', 'Los Santos'],
                'editions' => ['standard' => 'Premium Edition'],
                'platforms' => ['steam', 'epic', 'xbox', 'playstation'],
                'base_price' => 1149,
            ],
            [
                'slug' => 'helldivers-2',
                'title' => 'Helldivers 2',
                'subtitle' => 'Spread Managed Democracy',
                'short' => 'Explosive 4-player co-op third-person shooter across hostile alien worlds.',
                'desc' => 'Enlist in the Helldivers and coordinate orbital strikes, turrets, and firepower with your squad across a live galactic war campaign.',
                'type' => 'game', 'pub' => 'sony', 'dev' => 'sony', 'release' => '2024-02-08', 'meta' => 82, 'age' => 'PEGI 18', 'msrp' => 3999,
                'featured' => 1, 'pop' => 93.7, 'sales' => 9820,
                'colors' => ['#1A202C', '#F2C94C'], 'badge' => 'CO-OP',
                'genres' => ['shooter', 'action', 'co-op', 'sci-fi'], 'tags' => ['multiplayer', 'best-seller'],
                'aliases' => ['HD2', 'Hell Divers'],
                'editions' => ['standard' => 'Standard Edition', 'deluxe' => 'Super Citizen Edition'],
                'platforms' => ['steam', 'playstation'],
                'base_price' => 2799,
            ],
            [
                'slug' => 'god-of-war-ragnarok',
                'title' => 'God of War Ragnarök',
                'subtitle' => 'Norse Saga Finale',
                'short' => 'Kratos and Atreus journey through the Nine Realms as Fimbulwinter grips Midgard.',
                'desc' => 'Wield the Leviathan Axe and Blades of Chaos in visceral combat while navigating fatherhood, fate, and the looming battle of Ragnarök.',
                'type' => 'game', 'pub' => 'sony', 'dev' => 'sony', 'release' => '2024-09-19', 'meta' => 90, 'age' => 'PEGI 18', 'msrp' => 5999,
                'featured' => 0, 'pop' => 92.8, 'sales' => 7640,
                'colors' => ['#102542', '#3B82F6'], 'badge' => 'NEW',
                'genres' => ['action', 'adventure', 'rpg'], 'tags' => ['singleplayer', 'story-rich', 'controller-support'],
                'aliases' => ['GOW', 'GoWR', 'Kratos', 'Ragnarok'],
                'editions' => ['standard' => 'Standard Edition', 'deluxe' => 'Digital Deluxe'],
                'platforms' => ['steam', 'epic', 'playstation'],
                'base_price' => 3899,
            ],
            [
                'slug' => 'resident-evil-4-remake',
                'title' => 'Resident Evil 4',
                'subtitle' => 'Survival Horror Reimagined',
                'short' => 'Modernized survival horror classic with tense over-the-shoulder action.',
                'desc' => 'Leon S. Kennedy deploys to a secluded European village to rescue the president’s daughter—only to uncover a sinister parasite spreading through the locals.',
                'type' => 'game', 'pub' => 'capcom', 'dev' => 'capcom', 'release' => '2023-03-24', 'meta' => 93, 'age' => 'PEGI 18', 'msrp' => 3999,
                'featured' => 0, 'pop' => 90.4, 'sales' => 8410,
                'colors' => ['#2B1018', '#B91C1C'], 'badge' => 'DEAL',
                'genres' => ['horror', 'action', 'shooter'], 'tags' => ['singleplayer', 'award-winner', 'steam-deck'],
                'aliases' => ['RE4', 'RE4R', 'Biohazard 4', 'Leon'],
                'editions' => ['standard' => 'Standard Edition', 'deluxe' => 'Gold Edition'],
                'platforms' => ['steam', 'xbox', 'playstation'],
                'base_price' => 1999,
            ],
            [
                'slug' => 'ea-sports-fc-25',
                'title' => 'EA Sports FC 25',
                'subtitle' => 'For the Club',
                'short' => 'Fast 5v5 Rush mode, tactical FC IQ overhauls, and global football leagues.',
                'desc' => 'Build your dream squad across Ultimate Team, Career Mode, and Clubs with authentic player movement powered by HyperMotionV.',
                'type' => 'game', 'pub' => 'ea', 'dev' => 'ea', 'release' => '2024-09-27', 'meta' => 76, 'age' => 'PEGI 3', 'msrp' => 6999,
                'featured' => 0, 'pop' => 91.5, 'sales' => 11200,
                'colors' => ['#0D261D', '#10B981'], 'badge' => 'SPORTS',
                'genres' => ['sports', 'simulation'], 'tags' => ['multiplayer', 'controller-support', 'best-seller'],
                'aliases' => ['FC25', 'FIFA 25', 'FIFA', 'EAFC'],
                'editions' => ['standard' => 'Standard Edition', 'ultimate' => 'Ultimate Edition'],
                'platforms' => ['ea-app', 'steam', 'xbox', 'playstation'],
                'base_price' => 2999,
            ],
            [
                'slug' => 'forza-horizon-5',
                'title' => 'Forza Horizon 5',
                'subtitle' => 'Horizon Mexico',
                'short' => 'Vibrant open-world arcade racing across deserts, jungles, and volcanoes.',
                'desc' => 'Collect hundreds of the world’s greatest cars and race across an ever-evolving open world celebrating vibrant Mexican culture and landscapes.',
                'type' => 'game', 'pub' => 'microsoft', 'dev' => 'microsoft', 'release' => '2021-11-09', 'meta' => 92, 'age' => 'PEGI 3', 'msrp' => 5999,
                'featured' => 0, 'pop' => 88.9, 'sales' => 9150,
                'colors' => ['#3B1245', '#F97316'], 'badge' => 'RACING',
                'genres' => ['sports', 'open-world'], 'tags' => ['multiplayer', 'controller-support', 'award-winner'],
                'aliases' => ['FH5', 'Forza 5'],
                'editions' => ['standard' => 'Standard Edition', 'deluxe' => 'Premium Edition'],
                'platforms' => ['steam', 'xbox'],
                'base_price' => 2499,
            ],
            [
                'slug' => 'hades-ii',
                'title' => 'Hades II',
                'subtitle' => 'Death to Chronos',
                'short' => 'Bewitching mythic roguelike sequel from Supergiant Games.',
                'desc' => 'As Melinoë, the Princess of the Underworld, channel dark sorcery and Olympian boons to battle the Titan of Time through ever-shifting realms.',
                'type' => 'game', 'pub' => 'supergiant', 'dev' => 'supergiant', 'release' => '2024-05-06', 'meta' => 91, 'age' => 'PEGI 12', 'msrp' => 2899,
                'featured' => 0, 'pop' => 89.2, 'sales' => 6320,
                'colors' => ['#0D2F2C', '#34D399'], 'badge' => 'INDIE',
                'genres' => ['indie', 'action', 'rpg'], 'tags' => ['singleplayer', 'steam-deck', 'controller-support'],
                'aliases' => ['Hades 2', 'Hades2'],
                'editions' => ['standard' => 'Standard Edition'],
                'platforms' => ['steam', 'epic'],
                'base_price' => 2149,
            ],
            [
                'slug' => 'hollow-knight',
                'title' => 'Hollow Knight',
                'subtitle' => 'Descend into Hallownest',
                'short' => 'Hand-drawn action adventure through a vast, ruined insect kingdom.',
                'desc' => 'Forge your own path across twisting caverns, ancient cities, and deadly wastes in one of the most beloved indie platformers ever crafted.',
                'type' => 'game', 'pub' => 'team-cherry', 'dev' => 'team-cherry', 'release' => '2017-02-24', 'meta' => 90, 'age' => 'PEGI 7', 'msrp' => 1499,
                'featured' => 0, 'pop' => 90.0, 'sales' => 14200,
                'colors' => ['#111827', '#6366F1'], 'badge' => 'UNDER €10',
                'genres' => ['indie', 'action', 'adventure'], 'tags' => ['singleplayer', 'steam-deck', 'budget', 'award-winner'],
                'aliases' => ['HK', 'Silksong', 'Hallownest'],
                'editions' => ['standard' => 'Standard Edition'],
                'platforms' => ['steam', 'gog', 'nintendo'],
                'base_price' => 649,
            ],
            [
                'slug' => 'terraria',
                'title' => 'Terraria',
                'subtitle' => 'Dig, Fight, Explore, Build',
                'short' => 'Iconic 2D sandbox adventure packed with bosses, crafting, and co-op fun.',
                'desc' => 'The very world is at your fingertips as you fight for survival, fortune, and glory in endlessly replayable procedurally generated realms.',
                'type' => 'game', 'pub' => 're-logic', 'dev' => 're-logic', 'release' => '2011-05-16', 'meta' => 83, 'age' => 'PEGI 12', 'msrp' => 999,
                'featured' => 0, 'pop' => 85.4, 'sales' => 23500,
                'colors' => ['#0E3A1E', '#84CC16'], 'badge' => 'VALUE',
                'genres' => ['indie', 'adventure', 'co-op'], 'tags' => ['multiplayer', 'budget', 'steam-deck'],
                'aliases' => ['Terra', '2D Minecraft'],
                'editions' => ['standard' => 'Standard Edition'],
                'platforms' => ['steam', 'gog'],
                'base_price' => 429,
            ],
            [
                'slug' => 'valheim',
                'title' => 'Valheim',
                'subtitle' => 'Prove Yourself to Odin',
                'short' => 'Brutal Viking survival and exploration game for 1–10 players.',
                'desc' => 'Sail the seas, build longhouses, forge mighty gear, and topple primordial beasts across a mythic Norse purgatory.',
                'type' => 'game', 'pub' => 'coffee-stain', 'dev' => 'coffee-stain', 'release' => '2021-02-02', 'meta' => 84, 'age' => 'PEGI 16', 'msrp' => 1999,
                'featured' => 0, 'pop' => 84.1, 'sales' => 8900,
                'colors' => ['#1F2937', '#F59E0B'], 'badge' => 'CO-OP',
                'genres' => ['indie', 'co-op', 'adventure', 'open-world'], 'tags' => ['multiplayer', 'budget'],
                'aliases' => ['Viking game', 'Norse survival'],
                'editions' => ['standard' => 'Standard Edition'],
                'platforms' => ['steam', 'xbox'],
                'base_price' => 849,
            ],
            [
                'slug' => 'civilization-vi',
                'title' => 'Civilization VI',
                'subtitle' => 'One More Turn',
                'short' => 'Build an empire to stand the test of time in the flagship 4X strategy game.',
                'desc' => 'Lead historic civilizations from the Stone Age to the Information Age through diplomacy, culture, science, or conquest.',
                'type' => 'game', 'pub' => 'paradox', 'dev' => 'paradox', 'release' => '2016-10-21', 'meta' => 88, 'age' => 'PEGI 12', 'msrp' => 5999,
                'featured' => 0, 'pop' => 83.2, 'sales' => 10400,
                'colors' => ['#1E3A5F', '#EAB308'], 'badge' => '-88%',
                'genres' => ['strategy', 'simulation'], 'tags' => ['singleplayer', 'multiplayer', 'budget'],
                'aliases' => ['Civ 6', 'Civ6', 'Sid Meier'],
                'editions' => ['standard' => 'Standard Edition', 'deluxe' => 'Anthology Edition'],
                'platforms' => ['steam', 'epic'],
                'base_price' => 599,
            ],
            [
                'slug' => 'persona-3-reload',
                'title' => 'Persona 3 Reload',
                'subtitle' => 'Face the Dark Hour',
                'short' => 'Stylish modern remake of the genre-defining Japanese RPG.',
                'desc' => 'Balance high-school life by day and climb the ever-changing tower of Tartarus by night in a sleek overhaul bursting with style and music.',
                'type' => 'game', 'pub' => 'sega', 'dev' => 'sega', 'release' => '2024-02-02', 'meta' => 87, 'age' => 'PEGI 16', 'msrp' => 6999,
                'featured' => 0, 'pop' => 86.7, 'sales' => 5400,
                'colors' => ['#092147', '#00B4D8'], 'badge' => 'JRPG',
                'genres' => ['rpg', 'adventure'], 'tags' => ['singleplayer', 'story-rich', 'controller-support'],
                'aliases' => ['P3R', 'Persona 3'],
                'editions' => ['standard' => 'Standard Edition', 'deluxe' => 'Digital Deluxe'],
                'platforms' => ['steam', 'xbox', 'playstation'],
                'base_price' => 3699,
            ],
            [
                'slug' => 'shadow-of-the-erdtree-dlc',
                'title' => 'Elden Ring: Shadow of the Erdtree',
                'subtitle' => 'Expansion DLC',
                'short' => 'Massive expansion adding the Shadow Realm, new bosses, and weapon types.',
                'desc' => 'Follow Miquella’s footsteps into a brand-new land shadowed by the Erdtree. Requires base game Elden Ring.',
                'type' => 'dlc', 'pub' => 'bandai-namco', 'dev' => 'bandai-namco', 'release' => '2024-06-21', 'meta' => 95, 'age' => 'PEGI 16', 'msrp' => 3999,
                'featured' => 0, 'pop' => 92.1, 'sales' => 7810,
                'colors' => ['#1F170B', '#D97706'], 'badge' => 'DLC',
                'genres' => ['rpg', 'action'], 'tags' => ['singleplayer', 'souls-like', 'award-winner'],
                'aliases' => ['SOTE', 'Elden Ring DLC', 'Erdtree'],
                'editions' => ['standard' => 'Expansion Key'],
                'platforms' => ['steam', 'xbox', 'playstation'],
                'base_price' => 2949,
            ],
            [
                'slug' => 'phantom-liberty-dlc',
                'title' => 'Cyberpunk 2077: Phantom Liberty',
                'subtitle' => 'Spy-Thriller Expansion',
                'short' => 'High-stakes espionage expansion set in the lawless Dogtown district.',
                'desc' => 'Infiltrate Dogtown alongside FIA sleeper agent Solomon Reed in a gripping narrative expansion with new perks, vehicles, and endings.',
                'type' => 'dlc', 'pub' => 'cd-projekt', 'dev' => 'cd-projekt', 'release' => '2023-09-26', 'meta' => 89, 'age' => 'PEGI 18', 'msrp' => 2999,
                'featured' => 0, 'pop' => 88.5, 'sales' => 6120,
                'colors' => ['#2E0814', '#EF4444'], 'badge' => 'DLC',
                'genres' => ['rpg', 'action', 'sci-fi'], 'tags' => ['singleplayer', 'story-rich'],
                'aliases' => ['PL', 'Cyberpunk DLC', 'Dogtown'],
                'editions' => ['standard' => 'Expansion Key'],
                'platforms' => ['steam', 'gog', 'xbox'],
                'base_price' => 1949,
            ],
            [
                'slug' => 'steam-gift-card-50',
                'title' => 'Steam Wallet Card €50',
                'subtitle' => 'Instant Wallet Top-Up',
                'short' => 'Add €50 directly to your Steam Wallet to buy games, DLC, and skins.',
                'desc' => 'Official prepaid digital wallet code redeemable instantly on your Steam account. No credit card required.',
                'type' => 'gift-card', 'pub' => 'valve', 'dev' => 'valve', 'release' => '2025-01-01', 'meta' => null, 'age' => null, 'msrp' => 5000,
                'featured' => 0, 'pop' => 94.8, 'sales' => 19450,
                'colors' => ['#13233A', '#3B82F6'], 'badge' => 'GIFT CARD',
                'genres' => [], 'tags' => ['instant-card', 'best-seller'],
                'aliases' => ['Steam Card', 'Steam €50', 'Wallet Code'],
                'editions' => ['standard' => '€50 Code'],
                'platforms' => ['steam'],
                'base_price' => 4799,
            ],
            [
                'slug' => 'psn-gift-card-25',
                'title' => 'PlayStation Store Card €25',
                'subtitle' => 'PS4 & PS5 Digital Credit',
                'short' => 'Top up your PlayStation Network balance for games, add-ons, and PS Plus.',
                'desc' => 'Redeemable on PlayStation Store via PS5, PS4, or web browser for instant wallet credit.',
                'type' => 'gift-card', 'pub' => 'sony', 'dev' => 'sony', 'release' => '2025-01-01', 'meta' => null, 'age' => null, 'msrp' => 2500,
                'featured' => 0, 'pop' => 87.3, 'sales' => 12100,
                'colors' => ['#061C4D', '#2563EB'], 'badge' => 'PSN',
                'genres' => [], 'tags' => ['instant-card'],
                'aliases' => ['PSN 25', 'PS Store Card', 'PlayStation Card'],
                'editions' => ['standard' => '€25 Code'],
                'platforms' => ['playstation'],
                'base_price' => 2299,
            ],
            [
                'slug' => 'xbox-game-pass-ultimate-3m',
                'title' => 'Xbox Game Pass Ultimate',
                'subtitle' => '3 Months Membership',
                'short' => 'Play hundreds of console, PC, and cloud games including day-one releases.',
                'desc' => 'Includes EA Play membership, online console multiplayer, cloud streaming, and member perks for 90 days.',
                'type' => 'subscription', 'pub' => 'microsoft', 'dev' => 'microsoft', 'release' => '2025-01-01', 'meta' => null, 'age' => null, 'msrp' => 4499,
                'featured' => 0, 'pop' => 93.0, 'sales' => 16300,
                'colors' => ['#052E16', '#22C55E'], 'badge' => '3 MONTHS',
                'genres' => [], 'tags' => ['instant-card', 'best-seller'],
                'aliases' => ['XGPU', 'Game Pass', 'Xbox Pass'],
                'editions' => ['standard' => '3 Months'],
                'platforms' => ['xbox'],
                'base_price' => 3199,
            ],
            [
                'slug' => 'nintendo-eshop-20',
                'title' => 'Nintendo eShop Card €20',
                'subtitle' => 'Switch Digital Credit',
                'short' => 'Instant credit for Nintendo Switch games, DLC, and Switch Online.',
                'desc' => 'Fast and secure way to add funds to your Nintendo eShop account with zero service surprises.',
                'type' => 'gift-card', 'pub' => 'nintendo', 'dev' => 'nintendo', 'release' => '2025-01-01', 'meta' => null, 'age' => null, 'msrp' => 2000,
                'featured' => 0, 'pop' => 84.9, 'sales' => 9240,
                'colors' => ['#450A0A', '#EF4444'], 'badge' => 'ESHOP',
                'genres' => [], 'tags' => ['instant-card'],
                'aliases' => ['Switch Card', 'Nintendo 20', 'eShop'],
                'editions' => ['standard' => '€20 Code'],
                'platforms' => ['nintendo'],
                'base_price' => 1849,
            ],
            [
                'slug' => 'monster-hunter-wilds',
                'title' => 'Monster Hunter Wilds',
                'subtitle' => 'Pre-Order Spotlight',
                'short' => 'Seamless living ecosystems and fierce new monsters await hunters worldwide.',
                'desc' => 'Track colossal beasts across dynamic weather cycles, switch seamlessly between two weapons mid-hunt, and join fellow hunters in cross-platform co-op.',
                'type' => 'game', 'pub' => 'capcom', 'dev' => 'capcom', 'release' => '2027-02-28', 'meta' => null, 'age' => 'PEGI 16', 'msrp' => 6999,
                'featured' => 1, 'pop' => 94.0, 'sales' => 3890,
                'colors' => ['#27170C', '#EA580C'], 'badge' => 'PRE-ORDER',
                'genres' => ['action', 'rpg', 'co-op', 'open-world'], 'tags' => ['multiplayer', 'pre-order', 'controller-support'],
                'aliases' => ['MHWilds', 'MH Wilds', 'Monster Hunter'],
                'editions' => ['standard' => 'Standard Pre-Order', 'deluxe' => 'Deluxe Pre-Order'],
                'platforms' => ['steam', 'xbox', 'playstation'],
                'base_price' => 5499,
            ],
        ];

        $stmtProduct = $pdo->prepare(
            'INSERT INTO products (
                slug, title, subtitle, short_description, description, product_type_id,
                publisher_id, developer_id, release_date, metacritic_score, age_rating,
                msrp_cents, cover_image_url, hero_image_url, is_featured, is_active,
                popularity_score, sales_count, created_at, updated_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?, ?)'
        );
        $stmtEdition = $pdo->prepare('INSERT INTO product_editions (product_id, slug, name, sort_order) VALUES (?, ?, ?, ?)');
        $stmtMedia = $pdo->prepare('INSERT INTO product_media (product_id, media_type, url, thumbnail_url, alt_text, sort_order) VALUES (?, ?, ?, ?, ?, ?)');
        $stmtPg = $pdo->prepare('INSERT INTO product_genres (product_id, genre_id) VALUES (?, ?)');
        $stmtPt = $pdo->prepare('INSERT INTO product_tags (product_id, tag_id) VALUES (?, ?)');
        $stmtAlias = $pdo->prepare('INSERT INTO product_search_aliases (product_id, alias) VALUES (?, ?)');
        $stmtReq = $pdo->prepare(
            'INSERT INTO product_system_requirements (product_id, tier, os, processor, memory, graphics, storage)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmtOffer = $pdo->prepare(
            'INSERT INTO offers (
                product_id, edition_id, seller_id, platform_id, region_id,
                price_cents, original_price_cents, delivery_type, activation_instructions,
                is_promoted, is_active, created_at, updated_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?)'
        );
        $stmtKey = $pdo->prepare(
            'INSERT INTO offer_keys (offer_id, key_encrypted, key_iv, key_tag, key_last4, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );

        // Verified Steam CDN artwork URLs (HTTP 200 verified). Local SVGs are still generated as onError fallbacks.
        $steamApps = [
            'elden-ring' => ['id' => 1245620, 'dlc' => false],
            'cyberpunk-2077' => ['id' => 1091500, 'dlc' => false],
            'baldurs-gate-3' => ['id' => 1086940, 'dlc' => false],
            'red-dead-redemption-2' => ['id' => 1174180, 'dlc' => false],
            'witcher-3-wild-hunt' => ['id' => 292030, 'dlc' => false],
            'gta-v-premium' => ['id' => 271590, 'dlc' => false],
            'helldivers-2' => ['id' => 553850, 'dlc' => false],
            'god-of-war-ragnarok' => ['id' => 2322010, 'dlc' => false],
            'resident-evil-4-remake' => ['id' => 2050650, 'dlc' => false],
            'ea-sports-fc-25' => ['id' => 2669320, 'dlc' => false],
            'forza-horizon-5' => ['id' => 1551360, 'dlc' => false],
            'hades-ii' => ['id' => 1145350, 'dlc' => false],
            'hollow-knight' => ['id' => 367520, 'dlc' => false],
            'terraria' => ['id' => 105600, 'dlc' => false],
            'valheim' => ['id' => 892970, 'dlc' => false],
            'civilization-vi' => ['id' => 289070, 'dlc' => false],
            'persona-3-reload' => ['id' => 2161700, 'dlc' => false],
            'shadow-of-the-erdtree-dlc' => ['id' => 2778580, 'dlc' => true],
            'phantom-liberty-dlc' => ['id' => 2138330, 'dlc' => true],
            'monster-hunter-wilds' => ['id' => 2246340, 'dlc' => false],
        ];

        $productIds = [];
        $firstOfferIds = [];
        $heroUrlsBySlug = [];
        $sellerKeys = array_keys($sellerIds);
        $regionCycle = ['GLOBAL', 'EU', 'GLOBAL', 'NA', 'GLOBAL'];

        foreach ($products as $i => $p) {
            $coverFallback = "/assets/covers/{$p['slug']}.svg";
            $heroFallback = "/assets/heroes/{$p['slug']}-hero.svg";
            generateCoverSvg($assetsDir . "/covers/{$p['slug']}.svg", $p['title'], $p['subtitle'], $p['colors'][0], $p['colors'][1], $p['badge']);
            generateWideSvg($assetsDir . "/heroes/{$p['slug']}-hero.svg", $p['subtitle'], $p['title'], $p['colors'][0], $p['colors'][1]);

            if (isset($steamApps[$p['slug']])) {
                $app = $steamApps[$p['slug']];
                $appId = $app['id'];
                // Steam DLCs do not expose library_600x900.jpg; use verified header.jpg for DLCs
                $coverRel = $app['dlc']
                    ? "https://cdn.akamai.steamstatic.com/steam/apps/{$appId}/header.jpg"
                    : "https://cdn.akamai.steamstatic.com/steam/apps/{$appId}/library_600x900.jpg";
                $heroRel = $app['dlc']
                    ? "https://cdn.akamai.steamstatic.com/steam/apps/{$appId}/capsule_616x353.jpg"
                    : "https://cdn.akamai.steamstatic.com/steam/apps/{$appId}/library_hero.jpg";
            } else {
                $coverRel = $coverFallback;
                $heroRel = $heroFallback;
            }
            $heroUrlsBySlug[$p['slug']] = $heroRel;

            $stmtProduct->execute([
                $p['slug'], $p['title'], $p['subtitle'], $p['short'], $p['desc'],
                $typeIds[$p['type']], $pubIds[$p['pub']], $devIds[$p['dev']],
                $p['release'], $p['meta'], $p['age'], $p['msrp'],
                $coverRel, $heroRel, $p['featured'], $p['pop'], $p['sales'], $now, $now,
            ]);
            $pid = (int) $pdo->lastInsertId();
            $productIds[$p['slug']] = $pid;

            $stmtMedia->execute([$pid, 'image', $heroRel, $coverRel, $p['title'] . ' Key Art', 1]);
            $stmtMedia->execute([$pid, 'image', $coverRel, $coverRel, $p['title'] . ' Box Cover', 2]);

            $editionMap = [];
            $eOrder = 1;
            foreach ($p['editions'] as $eSlug => $eName) {
                $stmtEdition->execute([$pid, $eSlug, $eName, $eOrder++]);
                $editionMap[$eSlug] = (int) $pdo->lastInsertId();
            }

            foreach ($p['genres'] as $gSlug) {
                $stmtPg->execute([$pid, $genreIds[$gSlug]]);
            }
            foreach ($p['tags'] as $tSlug) {
                $stmtPt->execute([$pid, $tagIds[$tSlug]]);
            }
            foreach ($p['aliases'] as $alias) {
                $stmtAlias->execute([$pid, $alias]);
            }

            if ($p['type'] === 'game' || $p['type'] === 'dlc') {
                $stmtReq->execute([$pid, 'minimum', 'Windows 10 (64-bit)', 'Intel Core i5-8400 / AMD Ryzen 3 3300X', '12 GB RAM', 'GTX 1060 6GB / RX 580 8GB', '60 GB available space']);
                $stmtReq->execute([$pid, 'recommended', 'Windows 11 (64-bit)', 'Intel Core i7-10700K / AMD Ryzen 5 5600X', '16 GB RAM', 'RTX 3070 / RX 6800', '60 GB SSD recommended']);
            }

            // Create 3-5 competing seller offers per product
            $offerCount = ($p['featured'] === 1 || $i < 10) ? 5 : 3;
            $editionValues = array_values($editionMap);
            for ($o = 0; $o < $offerCount; $o++) {
                $sellerSlug = $sellerKeys[($i + $o) % count($sellerKeys)];
                $platSlug = $p['platforms'][$o % count($p['platforms'])];
                $regCode = $regionCycle[($i + $o) % count($regionCycle)];
                $editionId = $editionValues[$o === 3 && isset($editionValues[1]) ? 1 : 0];

                $markup = $o * random_int(120, 290);
                if ($o === 3 && count($editionValues) > 1) {
                    $markup += 900;
                }
                $price = max(199, $p['base_price'] + $markup);
                $original = max($p['msrp'], $price + random_int(400, 1800));
                $delivery = ($o === $offerCount - 1 && $i % 4 === 0) ? 'manual' : 'instant';
                $instructions = match ($platSlug) {
                    'steam' => 'Open Steam → Games → Activate a Product on Steam → Paste your key.',
                    'xbox' => 'Visit redeem.microsoft.com or open Xbox Store → Redeem Code.',
                    'playstation' => 'Open PlayStation Store → Profile → Redeem Codes → Enter 12-character code.',
                    'nintendo' => 'Open Nintendo eShop → Enter Code → Confirm redemption.',
                    'gog' => 'Visit gog.com/redeem and paste your digital code.',
                    'epic' => 'Open Epic Games Launcher → Profile → Redeem Code.',
                    'ea-app' => 'Open EA App → Library → Redeem Code.',
                    default => 'Redeem the digital key in the corresponding platform launcher.',
                };

                $stmtOffer->execute([
                    $pid, $editionId, $sellerIds[$sellerSlug], $platformIds[$platSlug], $regionIds[$regCode],
                    $price, $original, $delivery, $instructions, $o === 0 ? 1 : 0, $now, $now,
                ]);
                $offerId = (int) $pdo->lastInsertId();
                if ($o === 0) {
                    $firstOfferIds[$p['slug']] = $offerId;
                }

                // Seed 4-8 encrypted keys per offer
                $keyCount = random_int(4, 8);
                $keyPrefix = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $p['slug']), 0, 4));
                for ($k = 0; $k < $keyCount; $k++) {
                    $enc = $crypto->encryptKey(generateDigitalKey($keyPrefix));
                    $stmtKey->execute([$offerId, $enc['encrypted'], $enc['iv'], $enc['tag'], $enc['last4'], 'available', $now]);
                }
            }
        }

        // 11. Payment Methods
        $paymentMethods = [
            ['card', 'Credit / Debit Card', 'Simulated Visa, Mastercard & Maestro instant authorization.', 'card', 1.5, 25, 1],
            ['paypal', 'PayPal Sandbox', 'Simulated one-click PayPal wallet approval flow.', 'paypal', 2.0, 35, 2],
            ['wallet', 'ENEB Wallet', 'Simulated marketplace balance — zero processing fee.', 'wallet', 0.0, 0, 3],
            ['crypto', 'Crypto Gateway (Mock)', 'Simulated instant stablecoin checkout.', 'crypto', 0.5, 0, 4],
        ];
        $stmtPm = $pdo->prepare(
            'INSERT INTO payment_methods (code, name, description, icon_key, fee_percent, fee_fixed_cents, is_active, sort_order)
             VALUES (?, ?, ?, ?, ?, ?, 1, ?)'
        );
        $pmIds = [];
        foreach ($paymentMethods as $pm) {
            $stmtPm->execute($pm);
            $pmIds[$pm[0]] = (int) $pdo->lastInsertId();
        }

        // 12. Promo Coupons
        $coupons = [
            ['SAVE10', '10% off orders over €15', 'percent', 10, 1500, 500],
            ['WELCOME5', '€5 off orders over €20', 'fixed', 500, 2000, 1000],
            ['ENEB20', '20% flash discount on orders over €30', 'percent', 20, 3000, 200],
        ];
        $stmtCoupon = $pdo->prepare(
            'INSERT INTO coupons (code, description, discount_type, discount_value, min_subtotal_cents, max_uses, uses_count, is_active)
             VALUES (?, ?, ?, ?, ?, ?, 0, 1)'
        );
        foreach ($coupons as $c) {
            $stmtCoupon->execute($c);
        }

        // 13. Pre-seeded historical fulfilled order for demo@eneb.local so Orders/Key Reveal works immediately
        $sampleOfferId = $firstOfferIds['hollow-knight'];
        $sampleOffer = $pdo->query("SELECT o.*, p.title, p.slug AS pslug, p.cover_image_url, s.name AS sname, s.slug AS sslug, pl.name AS plname, r.name AS rname
            FROM offers o
            JOIN products p ON p.id = o.product_id
            JOIN sellers s ON s.id = o.seller_id
            JOIN platforms pl ON pl.id = o.platform_id
            JOIN regions r ON r.id = o.region_id
            WHERE o.id = {$sampleOfferId}")->fetch();

        $samplePrice = (int) $sampleOffer['price_cents'];
        $pdo->prepare(
            'INSERT INTO orders (
                order_number, user_id, status, currency_code, subtotal_cents, service_fee_cents,
                discount_cents, total_cents, payment_method_id, billing_email, created_at, updated_at, paid_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            'ENB-20261220-DEMO', $demoUserId, 'fulfilled', 'EUR', $samplePrice, 0, 0, $samplePrice,
            $pmIds['wallet'], 'demo@eneb.local', '2026-12-20T14:22:00Z', '2026-12-20T14:22:18Z', '2026-12-20T14:22:18Z',
        ]);
        $demoOrderId = (int) $pdo->lastInsertId();

        $pdo->prepare(
            'INSERT INTO order_items (
                order_id, offer_id, product_id, seller_id, platform_id, region_id, edition_name,
                product_title_snapshot, product_slug_snapshot, product_cover_snapshot,
                seller_name_snapshot, seller_slug_snapshot, platform_name_snapshot, region_name_snapshot,
                unit_price_cents, quantity, line_total_cents, status
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?)'
        )->execute([
            $demoOrderId, $sampleOfferId, $sampleOffer['product_id'], $sampleOffer['seller_id'],
            $sampleOffer['platform_id'], $sampleOffer['region_id'], 'Standard Edition',
            $sampleOffer['title'], $sampleOffer['pslug'], $sampleOffer['cover_image_url'],
            $sampleOffer['sname'], $sampleOffer['sslug'], $sampleOffer['plname'], $sampleOffer['rname'],
            $samplePrice, $samplePrice, 'fulfilled',
        ]);
        $demoItemId = (int) $pdo->lastInsertId();

        $sampleKeyEnc = $crypto->encryptKey(generateDigitalKey('HLLW'));
        $pdo->prepare(
            'INSERT INTO offer_keys (offer_id, key_encrypted, key_iv, key_tag, key_last4, status, order_item_id, created_at, sold_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $sampleOfferId, $sampleKeyEnc['encrypted'], $sampleKeyEnc['iv'], $sampleKeyEnc['tag'],
            $sampleKeyEnc['last4'], 'sold', $demoItemId, '2026-12-20T14:00:00Z', '2026-12-20T14:22:18Z',
        ]);

        $pdo->prepare(
            'INSERT INTO payments (order_id, payment_method_id, provider_reference, amount_cents, currency_code, status, simulation_outcome, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $demoOrderId, $pmIds['wallet'], 'SIM-DEMO-20261220', $samplePrice, 'EUR', 'succeeded', 'approve',
            '2026-12-20T14:22:02Z', '2026-12-20T14:22:18Z',
        ]);

        $stmtEvent = $pdo->prepare('INSERT INTO order_events (order_id, event_type, message, created_at) VALUES (?, ?, ?, ?)');
        $stmtEvent->execute([$demoOrderId, 'order_created', 'Order created and 1 digital key reserved.', '2026-12-20T14:22:00Z']);
        $stmtEvent->execute([$demoOrderId, 'payment_succeeded', 'Simulated ENEB Wallet payment approved.', '2026-12-20T14:22:18Z']);
        $stmtEvent->execute([$demoOrderId, 'keys_fulfilled', 'Digital key delivered to your Key Vault.', '2026-12-20T14:22:18Z']);

        // Seller reviews
        $stmtRev = $pdo->prepare(
            'INSERT INTO seller_reviews (seller_id, user_id, order_item_id, rating, comment, created_at)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmtRev->execute([
            (int) $sampleOffer['seller_id'], $demoUserId, $demoItemId, 5,
            'Key arrived instantly and redeemed smoothly on Steam. Great price!', '2026-12-21T09:10:00Z',
        ]);

        // 14. Promo banner SVGs
        generateWideSvg($assetsDir . '/banners/banner-winter-sale.svg', 'SEASONAL EVENT', 'WINTER MEGA SALE', '#4618AC', '#D946EF');
        generateWideSvg($assetsDir . '/banners/banner-gift-cards.svg', 'NO FEES', 'PREPAID CARDS', '#0F172A', '#0EA5E9');
        generateWideSvg($assetsDir . '/banners/banner-under-10.svg', 'BUDGET PICKS', 'GAMES UNDER €10', '#064E3B', '#10B981');

        // 15. DB-Backed Site Config (Navigation, Mega Menu, Footer, Announcement — ZERO frontend hardcoding!)
        $siteConfigs = [
            'brand' => [
                'name' => 'ENEB',
                'tagline' => 'Digital Game Keys & Gift Cards',
                'announcement' => 'Winter Mega Sale is live — use code SAVE10 for 10% off orders over €15!',
                'announcement_cta_label' => 'Shop Deals',
                'announcement_cta_url' => '/catalog?discount_min=30',
            ],
            'navigation' => [
                'primary' => [
                    ['label' => 'Store', 'url' => '/catalog', 'highlight' => false],
                    ['label' => 'Steam', 'url' => '/catalog?platform=steam', 'highlight' => false],
                    ['label' => 'Xbox', 'url' => '/catalog?platform=xbox', 'highlight' => false],
                    ['label' => 'PlayStation', 'url' => '/catalog?platform=playstation', 'highlight' => false],
                    ['label' => 'Nintendo', 'url' => '/catalog?platform=nintendo', 'highlight' => false],
                    ['label' => 'Gift Cards', 'url' => '/catalog?product_type=gift-card', 'highlight' => false],
                    ['label' => 'Under €10', 'url' => '/catalog?price_max=10', 'highlight' => true],
                ],
                'mega_menu' => [
                    [
                        'title' => 'Platforms',
                        'links' => [
                            ['label' => 'Steam Keys', 'url' => '/catalog?platform=steam'],
                            ['label' => 'Xbox Live Keys', 'url' => '/catalog?platform=xbox'],
                            ['label' => 'PlayStation Keys', 'url' => '/catalog?platform=playstation'],
                            ['label' => 'Nintendo eShop', 'url' => '/catalog?platform=nintendo'],
                            ['label' => 'GOG.com', 'url' => '/catalog?platform=gog'],
                            ['label' => 'Epic Games', 'url' => '/catalog?platform=epic'],
                        ],
                    ],
                    [
                        'title' => 'Top Genres',
                        'links' => [
                            ['label' => 'RPG', 'url' => '/catalog?genre=rpg'],
                            ['label' => 'Action', 'url' => '/catalog?genre=action'],
                            ['label' => 'Open World', 'url' => '/catalog?genre=open-world'],
                            ['label' => 'Indie', 'url' => '/catalog?genre=indie'],
                            ['label' => 'Horror', 'url' => '/catalog?genre=horror'],
                            ['label' => 'Strategy', 'url' => '/catalog?genre=strategy'],
                        ],
                    ],
                    [
                        'title' => 'Collections',
                        'links' => [
                            ['label' => 'Best Sellers', 'url' => '/catalog?sort=best_selling'],
                            ['label' => 'DLC & Expansions', 'url' => '/catalog?product_type=dlc'],
                            ['label' => 'Gift Cards', 'url' => '/catalog?product_type=gift-card'],
                            ['label' => 'Subscriptions', 'url' => '/catalog?product_type=subscription'],
                            ['label' => 'Budget Picks Under €10', 'url' => '/catalog?price_max=10'],
                        ],
                    ],
                ],
            ],
            'footer' => [
                'columns' => [
                    [
                        'title' => 'Marketplace',
                        'links' => [
                            ['label' => 'All Games', 'url' => '/catalog'],
                            ['label' => 'Best Sellers', 'url' => '/catalog?sort=best_selling'],
                            ['label' => 'Biggest Discounts', 'url' => '/catalog?sort=discount_desc'],
                            ['label' => 'Gift Cards', 'url' => '/catalog?product_type=gift-card'],
                        ],
                    ],
                    [
                        'title' => 'Platforms',
                        'links' => [
                            ['label' => 'Steam', 'url' => '/catalog?platform=steam'],
                            ['label' => 'Xbox Live', 'url' => '/catalog?platform=xbox'],
                            ['label' => 'PlayStation', 'url' => '/catalog?platform=playstation'],
                            ['label' => 'Nintendo eShop', 'url' => '/catalog?platform=nintendo'],
                        ],
                    ],
                    [
                        'title' => 'Account',
                        'links' => [
                            ['label' => 'My Orders & Keys', 'url' => '/orders'],
                            ['label' => 'Wishlist', 'url' => '/wishlist'],
                            ['label' => 'Shopping Cart', 'url' => '/cart'],
                            ['label' => 'Sign In / Register', 'url' => '/auth'],
                        ],
                    ],
                ],
                'payment_badges' => ['Visa', 'Mastercard', 'PayPal', 'ENEB Wallet', 'Crypto'],
                'copyright' => '© 2026 ENEB Marketplace. Simulated storefront demo — no real payments are charged.',
            ],
        ];
        $stmtCfg = $pdo->prepare('INSERT INTO site_config (config_key, value_json, updated_at) VALUES (?, ?, ?)');
        foreach ($siteConfigs as $k => $v) {
            $stmtCfg->execute([$k, json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $now]);
        }

        // 16. DB-Backed Homepage Blocks (Separate API endpoints per block!)
        $blocks = [
            [
                'hero', 'hero_carousel', 'Featured Spotlight', '', '/api/home/blocks/hero',
                [], ['autoplay_ms' => 6500], null, null, 1,
            ],
            [
                'categories', 'category_grid', 'Browse by Platform', 'Instant keys for every launcher and console', '/api/home/blocks/categories',
                [], ['columns' => 6], 'View catalog', '/catalog', 2,
            ],
            [
                'flash-deals', 'flash_deals', 'Flash Deals', 'Hand-picked limited-time price drops', '/api/home/blocks/flash-deals',
                ['limit' => 5], ['countdown_hours' => 14], 'See all deals', '/catalog?sort=discount_desc', 3,
            ],
            [
                'trending', 'product_rail', 'Trending Now', 'What players are buying today', '/api/home/blocks/trending',
                ['sort' => 'popular', 'limit' => 5, 'type' => 'game'], ['columns' => 5], 'Explore more', '/catalog?sort=popular', 4,
            ],
            [
                'promo-banners', 'promo_banner_row', 'Featured Campaigns', '', '/api/home/blocks/promo-banners',
                [], ['columns' => 3], null, null, 5,
            ],
            [
                'best-sellers', 'product_rail', 'Best Sellers', 'Top-selling keys across all verified sellers', '/api/home/blocks/best-sellers',
                ['sort' => 'best_selling', 'limit' => 5], ['columns' => 5], 'View best sellers', '/catalog?sort=best_selling', 6,
            ],
            [
                'under-10', 'product_rail', 'Best Games Under €10', 'Huge adventures at tiny prices', '/api/home/blocks/under-10',
                ['price_max_cents' => 1000, 'sort' => 'popular', 'limit' => 5], ['columns' => 5], 'Shop under €10', '/catalog?price_max=10', 7,
            ],
            [
                'gift-cards', 'product_rail', 'Gift Cards & Subscriptions', 'Instant prepaid balance and memberships', '/api/home/blocks/gift-cards',
                ['types' => ['gift-card', 'subscription'], 'sort' => 'popular', 'limit' => 4], ['columns' => 4], 'Browse gift cards', '/catalog?product_type=gift-card', 8,
            ],
            [
                'coming-soon', 'collection_strip', 'DLCs & Upcoming Releases', 'Expand your favorite worlds or lock in pre-orders', '/api/home/blocks/coming-soon',
                ['slugs' => ['shadow-of-the-erdtree-dlc', 'phantom-liberty-dlc', 'monster-hunter-wilds', 'god-of-war-ragnarok']], ['columns' => 4], 'See expansions', '/catalog?product_type=dlc', 9,
            ],
            [
                'trust-badges', 'trust_badges', 'Why Shop With ENEB', '', '/api/home/blocks/trust-badges',
                [], ['columns' => 4], null, null, 10,
            ],
        ];
        $stmtBlock = $pdo->prepare(
            'INSERT INTO home_blocks (
                block_key, block_type, title, subtitle, endpoint_path,
                query_config_json, layout_config_json, cta_label, cta_url, sort_order, is_active
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
        );
        $blockIds = [];
        foreach ($blocks as $b) {
            $stmtBlock->execute([
                $b[0], $b[1], $b[2], $b[3], $b[4],
                json_encode($b[5]), json_encode($b[6]), $b[7], $b[8], $b[9],
            ]);
            $blockIds[$b[0]] = (int) $pdo->lastInsertId();
        }

        // Populate home_block_items
        $stmtBi = $pdo->prepare(
            'INSERT INTO home_block_items (
                block_id, item_type, product_id, offer_id, platform_id, genre_id,
                title, subtitle, badge_text, image_url, cta_label, cta_url,
                icon_key, accent_color, meta_json, sort_order, is_active
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
        );

        // Hero slides
        $heroSlides = [
            ['elden-ring', 'Elden Ring', 'Step into the Lands Between — compare 5 verified sellers and get instant delivery.', 'GOTY WINNER', 'View Offers', '/product/elden-ring', '#B6862D'],
            ['cyberpunk-2077', 'Cyberpunk 2077', 'Save up to 62% on Night City keys across Steam, GOG, and Epic Games.', 'FLASH SPOTLIGHT', 'Shop Now', '/product/cyberpunk-2077', '#E5B80B'],
            ['baldurs-gate-3', "Baldur's Gate 3", 'The award-winning D&D epic. Best global pricing with instant key vault delivery.', 'TOP RATED', 'Explore Deal', '/product/baldurs-gate-3', '#A855F7'],
            ['monster-hunter-wilds', 'Monster Hunter Wilds', 'Pre-order Spotlight: reserve your hunting party key at launch discount pricing.', 'PRE-ORDER', 'Pre-Order', '/product/monster-hunter-wilds', '#F97316'],
        ];
        foreach ($heroSlides as $idx => $hs) {
            $stmtBi->execute([
                $blockIds['hero'], 'product', $productIds[$hs[0]], null, null, null,
                $hs[1], $hs[2], $hs[3], $heroUrlsBySlug[$hs[0]] ?? "/assets/heroes/{$hs[0]}-hero.svg", $hs[4], $hs[5],
                null, $hs[6], json_encode(['slug' => $hs[0]]), $idx + 1,
            ]);
        }

        // Category/platform grid
        $catPlatforms = [
            ['steam', 'Steam', 'PC digital keys', 'steam', '#38BDF8'],
            ['xbox', 'Xbox Live', 'Console & PC Pass', 'xbox', '#22C55E'],
            ['playstation', 'PlayStation', 'PSN & PS5 deals', 'playstation', '#60A5FA'],
            ['nintendo', 'Nintendo', 'Switch eShop codes', 'nintendo', '#F87171'],
            ['gog', 'GOG.com', 'DRM-free classics', 'gog', '#C084FC'],
            ['epic', 'Epic Games', 'Blockbuster PC keys', 'epic', '#94A3B8'],
        ];
        foreach ($catPlatforms as $idx => $cp) {
            $stmtBi->execute([
                $blockIds['categories'], 'platform', null, null, $platformIds[$cp[0]], null,
                $cp[1], $cp[2], null, null, 'Browse', "/catalog?platform={$cp[0]}",
                $cp[3], $cp[4], json_encode(['platform' => $cp[0]]), $idx + 1,
            ]);
        }

        // Flash deals (specific offers)
        $flashSlugs = ['red-dead-redemption-2', 'witcher-3-wild-hunt', 'resident-evil-4-remake', 'civilization-vi', 'gta-v-premium'];
        foreach ($flashSlugs as $idx => $slug) {
            $stmtBi->execute([
                $blockIds['flash-deals'], 'offer', $productIds[$slug], $firstOfferIds[$slug], null, null,
                '', '', 'FLASH', null, null, "/product/{$slug}",
                null, '#FF4D6D', json_encode(['slug' => $slug]), $idx + 1,
            ]);
        }

        // Promo banners
        $banners = [
            ['Winter Mega Sale', 'Extra 10% off with code SAVE10', 'USE SAVE10', '/assets/banners/banner-winter-sale.svg', 'Shop Sale', '/catalog?discount_min=30', '#D946EF'],
            ['Instant Gift Cards', 'Steam, PSN, Xbox & eShop codes', 'ZERO FEES', '/assets/banners/banner-gift-cards.svg', 'Buy Credit', '/catalog?product_type=gift-card', '#0EA5E9'],
            ['Best Picks Under €10', 'Indie hits & timeless classics', 'BUDGET', '/assets/banners/banner-under-10.svg', 'View All', '/catalog?price_max=10', '#10B981'],
        ];
        foreach ($banners as $idx => $bn) {
            $stmtBi->execute([
                $blockIds['promo-banners'], 'banner', null, null, null, null,
                $bn[0], $bn[1], $bn[2], $bn[3], $bn[4], $bn[5],
                null, $bn[6], '{}', $idx + 1,
            ]);
        }

        // Trust badges
        $trustBadges = [
            ['Super Fast Delivery', 'Encrypted keys delivered to your Key Vault the second payment clears.', 'bolt', '#FAD318'],
            ['Verified Sellers', 'Compare multiple sellers side by side with real buyer ratings and stats.', 'shield', '#23C299'],
            ['Secure Checkout', 'Server-side pricing, atomic key reservation, and full order audit trails.', 'lock', '#A78BFA'],
            ['24/7 Key Access', 'Reveal, copy, and manage all your purchased keys anytime from Orders.', 'key', '#38BDF8'],
        ];
        foreach ($trustBadges as $idx => $tb) {
            $stmtBi->execute([
                $blockIds['trust-badges'], 'badge', null, null, null, null,
                $tb[0], $tb[1], null, null, null, null,
                $tb[2], $tb[3], '{}', $idx + 1,
            ]);
        }

        // 17. Popular search logs (powers DB-backed trending search suggestions)
        $popularSearches = [
            'elden ring' => 14,
            'cyberpunk' => 11,
            'baldurs gate 3' => 10,
            'red dead' => 8,
            'steam card' => 7,
            'witcher 3' => 6,
            'hollow knight' => 5,
            'helldivers' => 5,
        ];
        $stmtLog = $pdo->prepare('INSERT INTO search_logs (query, normalized_query, results_count, user_id, created_at) VALUES (?, ?, ?, NULL, ?)');
        foreach ($popularSearches as $q => $count) {
            for ($n = 0; $n < $count; $n++) {
                $stmtLog->execute([$q, $q, 2, $now]);
            }
        }

        // 18. Build FTS5 + Trigram search indexes
        rebuildSearchIndexes($pdo);

        $pdo->commit();
        echo "Seeded marketplace successfully: " . count($products) . " products, " . count($sellersData) . " sellers, 10 homepage blocks.\n";
    } catch (\Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
