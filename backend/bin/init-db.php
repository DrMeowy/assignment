<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';
require_once __DIR__ . '/../database/seed.php';

use App\Core\Database;

$config = require __DIR__ . '/../config/config.php';
$fresh = in_array('--fresh', $argv, true);

if ($fresh && is_file($config['db_path'])) {
    foreach (['', '-wal', '-shm'] as $suffix) {
        $f = $config['db_path'] . $suffix;
        if (is_file($f)) {
            unlink($f);
        }
    }
    echo "Removed existing database for fresh initialization.\n";
}

$pdo = Database::connect($config);
$schemaSql = file_get_contents(__DIR__ . '/../database/schema.sql');
if ($schemaSql === false) {
    fwrite(STDERR, "Failed to read schema.sql\n");
    exit(1);
}

$pdo->exec($schemaSql);
echo "Applied schema.sql successfully.\n";

seedMarketplace($pdo, $config);

$tables = $pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")->fetchColumn();
$offers = $pdo->query('SELECT COUNT(*) FROM offers')->fetchColumn();
$keys = $pdo->query("SELECT COUNT(*) FROM offer_keys WHERE status = 'available'")->fetchColumn();
$blocks = $pdo->query('SELECT COUNT(*) FROM home_blocks')->fetchColumn();
echo "DB ready at {$config['db_path']} ({$tables} tables, {$offers} offers, {$keys} available keys, {$blocks} home blocks).\n";
