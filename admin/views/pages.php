<?php
$items = items('page');
$about = ['home' => 'Beranda, termasuk 4 kartu ekspedisi', 'about' => 'Profil, founder, misi', 'contact' => 'Nomor dan alamat ada di menu Pengaturan', 'gallery' => 'Fotonya ada di menu Galeri',
    'tours' => 'Paketnya ada di menu Paket wisata', 'article-toraja' => 'Panduan', 'article-adventure' => 'Panduan'];
$groups = [
    'Halaman utama' => ['home', 'about', 'contact', 'request-a-quote'],
    'Destinasi dan paket' => ['destinations', 'sulawesi', 'kalimantan', 'moluccas', 'papua', 'island-combinations', 'tours'],
    'Halaman lain' => ['gallery', 'travel-info', 'article-toraja', 'article-adventure', 'privacy'],
];
$row = function (string $name, string $title, string $hint, string $url = '') use ($items) {
    $item = $items[$name] ?? null; ?>
    <li>
      <div><a href="/admin/?p=page&amp;name=<?= h($name) ?>"><?= h($title) ?></a><small><?= h($hint) ?><?= $item && $item['draft'] !== null ? ($hint ? ' · ' : '') . 'ada draf yang belum tayang' : '' ?></small></div>
      <?php if ($url): ?><a class="quiet" href="<?= h($url) ?>" target="_blank" rel="noopener">Lihat</a><?php endif ?>
      <?php if ($item && $item['data']): ?><span class="tag on">Sudah diubah</span><?php endif ?>
    </li>
<?php }; ?>
<div class="head"><div><h1>Halaman</h1><p>Ubah teks dan foto. Susunan, warna, dan desain halaman tetap sama.</p></div></div>
<section class="card">
  <h2>Bagian bersama</h2>
  <ul class="rows articles"><?php $row('shared', 'Teks yang sama di beberapa halaman', 'Alasan memilih kami, cara memesan, agen perjalanan, ajakan di bawah halaman, kaki halaman') ?></ul>
</section>
<?php foreach ($groups as $group => $names): ?>
<section class="card">
  <h2><?= $group ?></h2>
  <ul class="rows articles"><?php foreach ($names as $name) if ($page_info = page_info($name)) $row($name, $page_info['title'], $about[$name] ?? '', $page_info['url']) ?></ul>
</section>
<?php endforeach ?>
