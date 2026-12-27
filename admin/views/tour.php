<?php
$kind = 'tour';
$name = is_string($_GET['name'] ?? null) ? $_GET['name'] : '';
$item = items('tour')[$name] ?? null;
if (!$item && !original('tour', $name)) $name = '';
$shown = $name !== '' && is_string($_GET['version'] ?? null) ? version('tour', $name, $_GET['version']) : null;
$t = ($shown ?? ($name === '' ? null : latest('tour', $name)) ?? []) + EMPTY_TOUR;
$own = $name !== '' && !original('tour', $name);
$online = $name !== '' && (!$own || $item['data']) && !($item['hidden'] ?? 0);
$state = $online ? 'Tayang' : (($item['hidden'] ?? 0) ? 'Disembunyikan' : 'Draf');

$photo_button = function (string $key, string $ref) use ($icon) {
    $p = $ref !== '' ? photo_ref($ref) : null; ?>
    <button class="main-photo" type="button" data-photo="<?= $key ?>" data-ref="<?= h($ref) ?>"><?= $p ? '<img src="' . h("{$p['base']}-{$p['widths'][min(1, count($p['widths']) - 1)]}.webp") . '" alt="">' : '' ?><span><?= $icon('photos') ?> Pilih foto</span></button>
<?php };
$row_buttons = function () use ($icon) { ?>
    <div class="row-tools">
      <button type="button" data-up aria-label="Naikkan" title="Naikkan"><?= $icon('left') ?></button>
      <button type="button" data-down aria-label="Turunkan" title="Turunkan"><?= $icon('right') ?></button>
      <button type="button" data-drop aria-label="Hapus baris" title="Hapus baris"><?= $icon('trash') ?></button>
    </div>
<?php };
$day_row = function (array $d) use ($row_buttons) { ?>
  <li class="row">
    <?php $row_buttons() ?>
    <div class="fields">
      <label class="short">Hari ke <input data-key="day" value="<?= h($d['day']) ?>" maxlength="5" inputmode="numeric" placeholder="1"></label>
      <label class="grow">Judul <input data-key="title" value="<?= h($d['title']) ?>" maxlength="100"></label>
    </div>
    <label>Kegiatan <textarea data-key="text" rows="3" maxlength="1200"><?= h($d['text']) ?></textarea></label>
    <div class="fields">
      <fieldset><legend>Makan</legend><?php foreach (['B' => 'Pagi', 'L' => 'Siang', 'D' => 'Malam'] as $m => $label): ?><label class="check"><input type="checkbox" data-meal="<?= $m ?>"<?= str_contains($d['meals'], $m) ? ' checked' : '' ?>> <?= $label ?></label><?php endforeach ?></fieldset>
      <label class="grow">Menginap di <input data-key="stay" value="<?= h($d['stay']) ?>" maxlength="100" placeholder="Kosongkan bila belum ada"></label>
    </div>
  </li>
<?php };
$faq_row = function (array $f) use ($row_buttons) { ?>
  <li class="row">
    <?php $row_buttons() ?>
    <label>Pertanyaan <input data-key="q" value="<?= h($f[0]) ?>" maxlength="200"></label>
    <label>Jawaban <textarea data-key="a" rows="3" maxlength="800"><?= h($f[1]) ?></textarea></label>
  </li>
<?php };
$stop = function (string $place) use ($icon) { ?><li data-place="<?= h($place) ?>"><button type="button" data-up aria-label="Geser ke depan"><?= $icon('left') ?></button><span><?= h($place) ?></span><button type="button" data-down aria-label="Geser ke belakang"><?= $icon('right') ?></button><button type="button" data-drop aria-label="Hapus dari rute"><?= $icon('close') ?></button></li><?php };
$lines = fn(array $list) => h(implode("\n", $list));
?>
<form class="editor" data-item="tour" data-name="<?= h($name) ?>">
  <div class="head">
    <div><p class="hint"><a href="/admin/?p=tours">Paket wisata</a></p><h1><?= $name === '' ? 'Tambah paket' : h($t['title']) ?></h1></div>
    <?php if ($online): ?><a class="quiet" href="/tours/<?= h($name) ?>/" target="_blank" rel="noopener">Lihat di website</a><?php endif ?>
    <span class="tag<?= $online ? ' on' : '' ?>"><?= $state ?></span>
  </div>
  <?php if ($shown): ?><p class="notice">Ini versi lama yang Anda buka dari riwayat. Klik <b>Terbitkan</b> untuk memakainya lagi, atau <a href="<?= h(item_page($kind, $name)) ?>">kembali ke versi terakhir</a>.</p><?php endif ?>
  <div class="columns">
    <div>
      <section class="card">
        <h2>Tentang paket</h2>
        <label>Nama paket <input name="title" maxlength="60" value="<?= h($t['title']) ?>" required><small>Semua teks untuk pengunjung ditulis dalam bahasa Inggris.</small></label>
        <div class="fields">
          <label class="grow">Wilayah <select name="region"><?php foreach (REGIONS as $key => $label): ?><option value="<?= $key ?>"<?= $key === $t['region'] ? ' selected' : '' ?>><?= h($label) ?></option><?php endforeach ?></select></label>
          <label class="short">Hari <input type="number" name="days" min="1" max="60" value="<?= (int) $t['days'] ?>" required></label>
          <label class="short">Malam <input type="number" name="nights" min="0" max="60" value="<?= (int) $t['nights'] ?>" required></label>
        </div>
        <label data-islands>Pulau <textarea name="islands" rows="3"><?= $lines($t['islands']) ?></textarea><small>Satu pulau per baris, contoh Sulawesi.</small></label>
        <label>Ringkasan <textarea name="summary" rows="2" maxlength="180"><?= h($t['summary']) ?></textarea><small>Satu kalimat. Muncul di kartu paket, di bawah judul, dan di Google.</small></label>
        <label>Perkenalan <textarea name="intro" rows="4" maxlength="700"><?= h($t['intro']) ?></textarea></label>
        <label>Hal menarik <textarea name="highlights" rows="6"><?= $lines($t['highlights']) ?></textarea><small>Satu hal per baris, paling banyak 12.</small></label>
        <label>Catatan penting <textarea name="note" rows="2" maxlength="400"><?= h($t['note']) ?></textarea><small>Boleh kosong. Misalnya soal cuaca, jadwal kapal, atau kondisi fisik.</small></label>
      </section>
      <section class="card">
        <h2>Program per hari</h2>
        <p class="hint">Untuk beberapa hari sekaligus, tulis misalnya 7-9.</p>
        <ol class="row-list" data-rows="itinerary"><?php foreach ($t['itinerary'] as $d) $day_row($d) ?></ol>
        <p class="hint" data-days></p>
        <button class="btn plain" type="button" data-add="itinerary"><?= $icon('plus') ?> Tambah hari</button>
        <template data-new="itinerary"><?php $day_row(['day' => '', 'title' => '', 'text' => '', 'meals' => '', 'stay' => '']) ?></template>
      </section>
      <section class="card">
        <h2>Rute di peta</h2>
        <p class="hint">Petanya digambar otomatis dari urutan tempat ini.</p>
        <ol class="stops" data-route data-places="<?= h(json_encode($t['places'] ?? [], JSON_UNESCAPED_UNICODE)) ?>"><?php foreach ($t['route'] as $place) $stop($place) ?></ol>
        <template data-new="route"><?php $stop('') ?></template>
        <div class="fields end">
          <label class="grow">Tambah tempat <input list="places" data-place-name maxlength="40" autocomplete="off"></label>
          <button class="btn plain" type="button" data-place-add>Tambah</button>
        </div>
        <label data-spot hidden>Koordinat dari Google Maps <input data-place-spot placeholder="-4.130, 120.030"><small>Tempat ini belum ada di daftar. Di Google Maps, klik kanan lokasinya, lalu klik angka paling atas untuk menyalinnya.</small></label>
        <datalist id="places"><?php $names = array_keys(site_data('places')); sort($names); foreach ($names as $place): ?><option value="<?= h($place) ?>"></option><?php endforeach ?></datalist>
      </section>
      <section class="card">
        <h2>Informasi praktis</h2>
        <div class="fields">
          <label class="short wide">Kesulitan <select name="level"><?php foreach (LEVELS as $level): ?><option<?= $level === $t['difficulty'][0] ? ' selected' : '' ?>><?= $level ?></option><?php endforeach ?></select></label>
          <label class="grow">Penjelasan kesulitan <textarea name="effort" rows="2" maxlength="300"><?= h($t['difficulty'][1]) ?></textarea></label>
        </div>
        <div class="fields">
          <label class="short wide">Musim terbaik <input name="season" maxlength="80" value="<?= h($t['season'][0]) ?>" placeholder="May to October"></label>
          <label class="grow">Alasannya <textarea name="reason" rows="2" maxlength="300"><?= h($t['season'][1]) ?></textarea></label>
        </div>
        <label>Transportasi <textarea name="transport" rows="2" maxlength="300"><?= h($t['transport']) ?></textarea></label>
        <label>Penginapan <textarea name="stays" rows="2" maxlength="300"><?= h($t['stays']) ?></textarea></label>
        <label>Tambahan yang termasuk <textarea name="included" rows="3"><?= $lines($t['included']) ?></textarea><small>Boleh kosong, satu hal per baris. Penginapan, makan, transportasi, dan pemandu lokal sudah tercantum otomatis.</small></label>
      </section>
      <section class="card">
        <h2>Pertanyaan tamu</h2>
        <p class="hint">Pertanyaan soal kesulitan, musim, dan harga sudah dibuat otomatis.</p>
        <ol class="row-list" data-rows="faq"><?php foreach ($t['faq'] as $f) $faq_row($f) ?></ol>
        <button class="btn plain" type="button" data-add="faq"><?= $icon('plus') ?> Tambah pertanyaan</button>
        <template data-new="faq"><?php $faq_row(['', '']) ?></template>
      </section>
    </div>
    <div class="settings">
      <?php require __DIR__ . '/versions.php' ?>
      <div class="card">
        <div class="field"><span>Foto utama</span><?php $photo_button('photo', $t['photo']) ?><small>Mendatar, lebar minimal 1200 piksel.</small></div>
        <div class="field"><span>Foto What You Will See</span><div class="three"><?php for ($n = 0; $n < 3; $n++) $photo_button('photos', $t['photos'][$n] ?? '') ?></div></div>
      </div>
      <?php if ($name !== '' && (!$own || $item['data'])): ?>
      <?php if ($item['hidden'] ?? 0): ?><button class="btn plain wide" type="button" data-post="tour-hide" data-name="<?= h($name) ?>" data-hidden="">Tampilkan lagi di website</button>
      <?php else: ?><button class="danger" type="button" data-post="tour-hide" data-name="<?= h($name) ?>" data-hidden="1" data-ask="Sembunyikan paket ini dari website? Bisa ditampilkan lagi kapan saja."><?= $icon('eye') ?> Sembunyikan paket</button><?php endif ?>
      <?php endif ?>
      <?php if ($own): ?><button class="danger" type="button" data-post="tour-delete" data-name="<?= h($name) ?>" data-ask="Hapus paket ini beserta riwayatnya? Ini tidak bisa dibatalkan."><?= $icon('trash') ?> Hapus paket</button><?php endif ?>
    </div>
  </div>
</form>
