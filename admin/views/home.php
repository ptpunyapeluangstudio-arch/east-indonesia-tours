<?php
$count = fn($sql) => (int) q($sql)->fetchColumn();
$hidden = $count('SELECT COUNT(*) FROM eit_gallery WHERE hidden = 1');
$shown = array_sum(array_map(fn($s) => count($s['photos']), gallery_source()['sections'])) - $hidden + $count('SELECT COUNT(*) FROM eit_gallery WHERE photo_id IS NOT NULL AND hidden = 0');
$latest = q('SELECT id, title, day, published FROM eit_articles ORDER BY updated DESC LIMIT 5')->fetchAll();
?>
<div class="head">
  <div><h1>Halo, <?= h($user['name']) ?></h1><p>Kelola paket wisata, artikel, foto, dan kontak website dari sini.</p></div>
  <a class="btn" href="/admin/?p=article"><?= $icon('plus') ?> Tulis artikel</a>
</div>
<ul class="stats">
  <li><a href="/admin/?p=tours"><?= $icon('tours') ?><b><?= count(tours()) ?></b> Paket wisata</a></li>
  <li><a href="/admin/?p=articles"><?= $icon('articles') ?><b><?= $count('SELECT COUNT(*) FROM eit_articles WHERE published = 1') ?></b> Artikel tayang</a></li>
  <li><a href="/admin/?p=articles"><?= $icon('draft') ?><b><?= $count('SELECT COUNT(*) FROM eit_articles WHERE published = 0') ?></b> Draf</a></li>
  <li><a href="/admin/?p=photos"><?= $icon('photos') ?><b><?= $count('SELECT COUNT(*) FROM eit_photos') ?></b> Foto di pustaka</a></li>
  <li><a href="/admin/?p=gallery"><?= $icon('gallery') ?><b><?= $shown ?></b> Foto di galeri</a></li>
</ul>
<section class="card">
  <h2>Terakhir diubah</h2>
  <?php if ($latest): ?>
  <ul class="rows">
    <?php foreach ($latest as $a): ?>
    <li><a href="/admin/?p=article&amp;id=<?= $a['id'] ?>"><?= h($a['title']) ?></a> <span class="tag<?= $a['published'] ? ' on' : '' ?>"><?= $a['published'] ? 'Tayang' : 'Draf' ?></span></li>
    <?php endforeach ?>
  </ul>
  <?php else: ?>
  <p class="empty">Belum ada artikel. Klik <b>Tulis artikel</b> untuk membuat yang pertama.</p>
  <?php endif ?>
</section>
