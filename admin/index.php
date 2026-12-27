<?php
// The dashboard: pages for GET, one action per POST (JSON or a photo upload).
declare(strict_types=1);
foreach (['core', 'auth', 'clean', 'photos', 'site', 'maps', 'tours', 'settings', 'texts', 'reviews', 'items', 'actions'] as $file) require __DIR__ . "/lib/$file.php";

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

$page = is_string($_GET['p'] ?? null) ? $_GET['p'] : 'home';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    try {
        // Other websites cannot send this header, so they cannot use somebody's session
        if (($_SERVER['HTTP_X_DASHBOARD'] ?? '') !== '1') throw new Problem('Permintaan ditolak.', 403);
        $in = str_starts_with($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') ? json_decode(file_get_contents('php://input'), true) : $_POST;
        $result = run_action($page, is_array($in) ? $in : []);
    } catch (Problem $e) {
        http_response_code($e->status);
        $result = ['error' => $e->getMessage()];
    } catch (Throwable $e) {
        error_log("EIT dashboard: $e");
        http_response_code(500);
        $result = ['error' => 'Ada masalah di server. Coba lagi sebentar lagi.'];
    }
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$user = null;
$notice = '';
try {
    $ready = installed();
    $user = $ready ? user() : null;
    if ($user) update_tables();
    if (!$ready) $page = 'setup';
    elseif (!$user && $page !== 'setup') $page = 'login';
} catch (Problem $e) {
    [$page, $notice, $ready] = ['problem', $e->getMessage(), false];
    http_response_code($e->status);
} catch (Throwable $e) {
    error_log("EIT dashboard: $e");
    [$page, $notice, $ready] = ['problem', 'Ada masalah di server. Coba lagi sebentar lagi.', false];
    http_response_code(500);
}

if ($page === 'preview' && $user && isset($_GET['kind'])) {
    header("Content-Security-Policy: frame-ancestors 'none'");
    try {
        echo item_preview(in_array($_GET['kind'], KINDS, true) ? $_GET['kind'] : 'tour', is_string($_GET['name'] ?? null) ? $_GET['name'] : '');
    } catch (Problem $e) {
        http_response_code($e->status);
        echo h($e->getMessage());
    }
    exit;
}

if ($page === 'preview' && $user) {
    $article = article((int) ($_GET['id'] ?? 0));
    if ($article && $article['name']) {
        header("Content-Security-Policy: frame-ancestors 'none'");
        echo finish(article_page($article));
    } else {
        header('Location: /admin/?p=articles');
    }
    exit;
}

header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self' blob: data:; font-src 'self'; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
$pages = ['home' => 'Ringkasan', 'tours' => 'Paket wisata', 'pages' => 'Halaman', 'articles' => 'Artikel', 'photos' => 'Pustaka foto', 'gallery' => 'Galeri', 'reviews' => 'Testimoni & mitra', 'settings' => 'Pengaturan', 'account' => 'Akun'];
$titles = $pages + ['article' => 'Tulis artikel', 'tour' => 'Ubah paket', 'page' => 'Ubah halaman', 'login' => 'Masuk', 'setup' => $ready ? 'Password baru' : 'Pasang dashboard', 'problem' => 'Belum siap'];
if (!isset($titles[$page])) $page = 'home';
$inside = $user && !in_array($page, ['login', 'setup', 'problem'], true);
$asset = fn($file) => "/admin/$file?v=" . filemtime(__DIR__ . "/$file");
require __DIR__ . '/views/layout.php';
