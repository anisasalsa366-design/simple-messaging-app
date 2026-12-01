<?php

declare(strict_types=1);

$router = require __DIR__ . '/bootstrap/index.php';

$uri = $_SERVER['REQUEST_URI'] ?? '/';

// Base path diambil otomatis dari lokasi index.php,
// sehingga nama folder proyek bebas (chat-app, simple-messaging-app, dsb.)
$basePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');

if ($basePath !== '' && str_starts_with($uri, $basePath)) {
    $uri = substr($uri, strlen($basePath));
}

$router->dispatch(
    $_SERVER['REQUEST_METHOD'] ?? 'GET',
    $uri
);
