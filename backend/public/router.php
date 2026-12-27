<?php

declare(strict_types=1);

$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$fullPath = __DIR__ . $uriPath;

// Serve static SVG/media assets directly with proper caching headers
if ($uriPath !== '/' && is_file($fullPath) && !str_ends_with($fullPath, '.php')) {
    $ext = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));
    if ($ext === 'svg') {
        header('Content-Type: image/svg+xml; charset=utf-8');
        header('Cache-Control: public, max-age=86400');
        readfile($fullPath);
        return true;
    }
    return false;
}

require __DIR__ . '/index.php';
return true;
