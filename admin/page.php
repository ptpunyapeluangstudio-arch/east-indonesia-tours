<?php
// Serves every public page, with the changes of the dashboard in it.
// Without a dashboard, or when something is wrong with it, visitors simply get the page as it was built.
declare(strict_types=1);
foreach (['core', 'site', 'maps', 'tours', 'settings', 'texts', 'reviews'] as $file) require __DIR__ . "/lib/$file.php";

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if (!preg_match('~^/(([a-z0-9-]+/)*|sitemap\.xml)$~', $path) || str_starts_with($path, '/admin/')) $path = '/404/';
$source = web_root() . (['/sitemap.xml' => $path, '/404/' => '/404.html'][$path] ?? "{$path}index.html");
$status = 200;

try {
    $version = @file_get_contents(private_dir() . '/eit-data/version');
    if (!$version) throw new Problem('No dashboard yet', 404);
    $parts = [$source, ...glob(ADMIN . '/lib/*.php'), ...glob(ADMIN . '/data/*')];
    $cache = private_dir() . '/eit-data/cache/' . md5(implode('|', [$path, $version, ...array_map(fn($file) => (int) @filemtime($file), $parts)]));
    $html = is_file($cache) ? file_get_contents($cache) : '';
    if (!$html) {
        update_tables();
        $html = $path === '/404/' ? null : site_page($path);
        if (!$html) {  // not kept, or every wrong address would leave a file
            $html = finish(file_get_contents(web_root() . '/404.html'));
            $status = 404;
        } else {
            file_put_contents(data_dir('cache') . '/' . basename($cache), $html, LOCK_EX);
        }
    }
} catch (Moved $e) {
    header('Cache-Control: no-store');
    header('Location: ' . $e->getMessage(), true, 302);
    exit;
} catch (Throwable $e) {
    if (!$e instanceof Problem) error_log("EIT page: $e");
    $found = is_file($source) && $path !== '/404/';
    $missing = $path === '/404/' || ($e instanceof Problem && $e->status === 404);
    $status = $found ? 200 : ($missing ? 404 : 503);
    $html = file_get_contents($found ? $source : web_root() . '/404.html');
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
