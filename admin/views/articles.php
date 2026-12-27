<?php
$list = q('SELECT a.id, a.slug, a.title, a.day, a.published, p.name, p.widths FROM eit_articles a LEFT JOIN eit_photos p ON p.id = a.photo_id ORDER BY a.published, a.day DESC, a.id DESC')->fetchAll();
?>
<div class="head">
  <div><h1>Artikel</h1><p>Artikel yang tayang muncul di halaman Travel info. Tiga yang terbaru juga muncul di beranda.</p></div>
  <a class="btn" href="/admin/?p=article"><?= $icon('plus') ?> Tulis artikel</a>
</div>
<section class="card">
  <?php if ($list): ?>
  <ul class="rows articles">
    <?php foreach ($list as $a): ?>
    <li>
      <?= $a['name'] ? '<img src="' . thumb($a) . '" alt="" loading="lazy">' : '<span class="no-photo">' . $icon('photos') . '</span>' ?>
      <div><a href="/admin/?p=article&amp;id=<?= $a['id'] ?>"><?= h($a['title']) ?></a><small><?= (new DateTime($a['day']))->format('d-m-Y') ?></small></div>
      <?php if ($a['published']): ?><a class="quiet" href="/travel-info/<?= $a['slug'] ?>/" target="_blank" rel="noopener">Lihat</a><?php endif ?>
      <span class="tag<?= $a['published'] ? ' on' : '' ?>"><?= $a['published'] ? 'Tayang' : 'Draf' ?></span>
    </li>
    <?php endforeach ?>
  </ul>
  <?php else: ?>
  <p class="empty">Belum ada artikel.</p>
  <?php endif ?>
</section>
<p class="hint">Dua panduan lama, Toraja dan Six great adventures, punya desain khusus dan tidak diubah dari sini.</p>
