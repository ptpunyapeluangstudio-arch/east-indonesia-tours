<?php
// Serves the few public pages that the dashboard can change: home, travel info, gallery, sitemap and articles.
// Without a dashboard, or when something is wrong with it, visitors simply get the page as it was built.
declare(strict_types=1);
require __DIR__ . '/lib/core.php';
require __DIR__ . '/lib/site.php';

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$file = ['/' => '/index.html', '/travel-info/' => '/travel-info/index.html', '/gallery/' => '/gallery/index.html', '/sitemap.xml' => '/sitemap.xml'][$path] ?? null;
$source = $file ? web_root() . $file : ADMIN . '/data/article.html';
$status = 200;

try {
    $version = @file_get_contents(private_dir() . '/eit-data/version');
    if (!$version) throw new Problem('No dashboard yet', 404);
    $cache = private_dir() . '/eit-data/cache/' . md5(implode('|', [$path, $version, filemtime($source), filemtime(__DIR__ . '/lib/site.php'), @filemtime(ADMIN . '/data/gallery.json')]));
    $html = is_file($cache) ? file_get_contents($cache) : '';
    if (!$html) {
        if ($file) {
            $html = fill_page($path, file_get_contents($source));
        } else {
            preg_match('~^/travel-info/([a-z0-9-]+)/$~', $path, $m);
            $article = current(array_filter(articles(), fn($a) => $a['slug'] === ($m[1] ?? '')));
            if (!$article) throw new Problem('Not found', 404);
            $html = article_page($article);
        }
        if (!$html) throw new RuntimeException('Empty page');
        file_put_contents(data_dir('cache') . '/' . basename($cache), $html, LOCK_EX);
    }
} catch (Throwable $e) {
    if (!$e instanceof Problem) error_log("EIT page: $e");
    $status = $file ? 200 : ($e instanceof Problem && $e->status === 404 ? 404 : 503);
    $html = file_get_contents($file ? $source : web_root() . '/404.html');
}

$etag = '"' . md5($html) . '"';
http_response_code($status);
header('Content-Type: ' . ($path === '/sitemap.xml' ? 'application/xml' : 'text/html; charset=utf-8'));
header('Cache-Control: public, max-age=0, must-revalidate');
if ($status === 200) header("ETag: $etag");
if ($status === 200 && trim(str_replace('W/', '', $_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
    http_response_code(304);
    exit;
}
echo $html;
