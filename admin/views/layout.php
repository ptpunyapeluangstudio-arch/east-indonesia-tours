<?php
$icon = fn($name) => '<svg class="icon" aria-hidden="true"><use href="/admin/icons.svg#' . $name . '"/></svg>';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= h($titles[$page]) ?> | Dashboard East Indonesia Tours</title>
  <link rel="icon" type="image/png" href="/assets/img/favicon-bird.png">
  <link rel="stylesheet" href="<?= $asset('admin.css') ?>">
  <script src="<?= $asset('admin.js') ?>" defer></script>
</head>
<body class="<?= $inside ? 'inside' : 'outside' ?>">
<?php if ($inside): ?>
<header class="bar">
  <button class="menu-button" type="button" aria-expanded="false" aria-controls="side" aria-label="Menu"><?= $icon('menu') ?></button>
  <strong><?= h($titles[$page]) ?></strong>
</header>
<aside class="side" id="side">
  <a class="brand" href="/admin/"><img src="/assets/img/logo-bird.webp" width="44" height="44" alt=""><span>East Indonesia Tours <small>Dashboard</small></span></a>
  <nav aria-label="Menu utama">
    <?php foreach ($pages as $key => $name): ?>
    <a href="/admin/<?= $key === 'home' ? '' : "?p=$key" ?>"<?= $page === $key || ($page === 'article' && $key === 'articles') ? ' aria-current="page"' : '' ?>><?= $icon($key) ?> <?= h($name) ?></a>
    <?php endforeach ?>
  </nav>
  <div class="side-end">
    <a href="/" target="_blank" rel="noopener"><?= $icon('open') ?> Lihat website</a>
    <button type="button" data-post="logout"><?= $icon('logout') ?> Keluar</button>
  </div>
</aside>
<?php endif ?>
<main>
<?php require __DIR__ . "/$page.php" ?>
</main>
<div class="toast" role="status" hidden></div>
</body>
</html>
