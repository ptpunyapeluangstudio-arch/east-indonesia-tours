<?php
// Serves uploaded photos, which are kept outside public_html. Their names never change, so browsers may keep them.
declare(strict_types=1);
require __DIR__ . '/lib/core.php';

$name = basename(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '');
$types = ['png' => 'image/png', 'webp' => 'image/webp', 'avif' => 'image/avif', 'jpg' => 'image/jpeg'];
$file = private_dir() . "/eit-data/photos/$name";
if (!preg_match('/^[a-z0-9-]+\.(webp|avif|jpg|png)$/', $name, $m) || !is_file($file)) {
    http_response_code(404);
    exit;
}
header('Content-Type: ' . $types[$m[1]]);
header('Content-Length: ' . filesize($file));
header('Cache-Control: public, max-age=31536000, immutable');
header('X-Content-Type-Options: nosniff');
readfile($file);
