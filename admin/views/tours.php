<?php
$items = items('tour');
$all = [];
foreach (site_data('tours') + $items as $slug => $_) {
    $item = $items[$slug] ?? null;
    $tour = $item['data'] ?? original('tour', (string) $slug);
    $all[$slug] = ['tour' => $tour ?? $item['draft'], 'state' => !$tour ? 'Draf' : (($item['hidden'] ?? 0) ? 'Disembunyikan' : 'Tayang'), 'draft' => $tour && ($item['draft'] ?? null)];
}
uasort($all, fn($a, $b) => $a['tour']['days'] <=> $b['tour']['days']);
?>
<div class="head">
  <div><h1>Paket wisata</h1><p>Perubahan otomatis ikut di halaman Tours, halaman destinasi, beranda, dan peta situs untuk Google.</p></div>
  <a class="btn" href="/admin/?p=tour"><?= $icon('plus') ?> Tambah paket</a>
</div>
<input class="search" type="search" placeholder="Cari paket" aria-label="Cari paket" data-search="[data-tour]">
<?php foreach (REGIONS as $region => $region_name): $list = array_filter($all, fn($t) => $t['tour']['region'] === $region); if (!$list) continue; ?>
<section class="card" data-group>
  <h2><?= h($region_name) ?></h2>
  <ul class="rows articles">
    <?php foreach ($list as $slug => ['tour' => $t, 'state' => $state, 'draft' => $draft]): $p = $t['photo'] ? photo_ref($t['photo']) : null; ?>
    <li data-tour="<?= h(mb_strtolower($t['title'])) ?>">
      <?= $p ? '<img src="' . h("{$p['base']}-{$p['widths'][0]}.webp") . '" alt="" loading="lazy">' : '<span class="no-photo">' . $icon('photos') . '</span>' ?>
      <div><a href="/admin/?p=tour&amp;name=<?= h((string) $slug) ?>"><?= h($t['title']) ?></a><small><?= (int) $t['days'] ?> hari<?= $draft ? ' · ada draf yang belum tayang' : '' ?></small></div>
      <?php if ($state === 'Tayang'): ?><a class="quiet" href="/tours/<?= h((string) $slug) ?>/" target="_blank" rel="noopener">Lihat</a><?php endif ?>
      <span class="tag<?= $state === 'Tayang' ? ' on' : '' ?>"><?= $state ?></span>
    </li>
    <?php endforeach ?>
  </ul>
</section>
<?php endforeach ?>
