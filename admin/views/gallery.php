<?php
sync_gallery();
$sections = gallery_source()['sections'];
$now = is_string($_GET['s'] ?? null) && isset($sections[$_GET['s']]) ? $_GET['s'] : array_key_first($sections);
$items = gallery_items($now);
?>
<div class="head">
  <div><h1>Galeri</h1><p>Seret foto untuk mengubah urutan, atau pakai tombol panah. Perubahan langsung tersimpan dan tayang.</p></div>
  <button class="btn" type="button" data-gallery-add><?= $icon('plus') ?> Tambah foto</button>
</div>
<nav class="tabs" aria-label="Bagian galeri">
  <?php foreach ($sections as $key => $s): ?><a href="/admin/?p=gallery&amp;s=<?= $key ?>"<?= $key === $now ? ' aria-current="page"' : '' ?>><?= h($s['title']) ?></a><?php endforeach ?>
</nav>
<ul class="photos sortable" data-section="<?= $now ?>">
  <?php foreach ($items as $p): ?>
  <li draggable="true" data-id="<?= $p['id'] ?>" data-own="<?= (int) $p['own'] ?>" data-alt="<?= h($p['alt']) ?>"<?= $p['hidden'] ? ' class="off"' : '' ?>>
    <img src="<?= $p['base'] . '-' . $p['widths'][0] ?>.webp" alt="" loading="lazy" draggable="false">
    <p><?= h($p['caption']) ?></p>
    <div>
      <button type="button" data-move="-1" aria-label="Geser ke depan" title="Geser ke depan"><?= $icon('left') ?></button>
      <button type="button" data-move="1" aria-label="Geser ke belakang" title="Geser ke belakang"><?= $icon('right') ?></button>
      <button type="button" data-edit aria-label="Ubah teks" title="Ubah teks"><?= $icon('edit') ?></button>
      <?php if ($p['own']): ?><button type="button" data-remove aria-label="Keluarkan dari galeri" title="Keluarkan dari galeri"><?= $icon('trash') ?></button>
      <?php else: ?><button type="button" data-hide aria-label="Sembunyikan atau tampilkan" title="Sembunyikan atau tampilkan"><?= $icon('eye') ?></button><?php endif ?>
    </div>
  </li>
  <?php endforeach ?>
</ul>
<p class="hint">Ukuran tiap foto di website dipilih otomatis supaya galerinya selalu rapi. Foto bawaan website hanya bisa disembunyikan, tidak dihapus.</p>
