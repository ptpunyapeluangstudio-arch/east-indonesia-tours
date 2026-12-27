<?php
[$kind, $name] = ['reviews', 'site'];
$item = items('reviews')['site'] ?? null;
$shown = is_string($_GET['version'] ?? null) ? version($kind, $name, $_GET['version']) : null;
$r = $shown ?? latest($kind, $name);
$empty = ['photo' => '', 'logo' => '', 'name' => '', 'from' => '', 'text' => ''];

$tools = function () use ($icon) { ?>
    <div class="row-tools">
      <button type="button" data-up aria-label="Naikkan" title="Naikkan"><?= $icon('left') ?></button>
      <button type="button" data-down aria-label="Turunkan" title="Turunkan"><?= $icon('right') ?></button>
      <button type="button" data-drop aria-label="Hapus" title="Hapus"><?= $icon('trash') ?></button>
    </div>
<?php };
$image = function (string $src, string $use) { ?>
    <div class="image-field <?= $use ?>">
      <img src="<?= h($src) ?>" alt=""<?= $src ? '' : ' hidden' ?>>
      <input type="hidden" data-key="photo" value="<?= h($src) ?>">
      <label class="btn plain"><input type="file" accept="image/png,image/svg+xml,image/webp,image/jpeg" data-image="<?= $use ?>"> <?= $use === 'face' ? 'Pilih foto' : 'Pilih logo' ?></label>
      <?php if ($use === 'face'): ?><button class="danger" type="button" data-image-off<?= $src ? '' : ' hidden' ?>>Tanpa foto</button><?php endif ?>
    </div>
<?php };
$quote = function (array $q, bool $movable = true) use ($tools, $image) { ?>
  <li class="row">
    <?php if ($movable) $tools() ?>
    <label>Testimoni <textarea data-key="text" rows="3" maxlength="600"><?= h($q['text']) ?></textarea></label>
    <div class="fields">
      <label>Nama <input data-key="name" maxlength="80" value="<?= h($q['name']) ?>"></label>
      <label>Asal atau perusahaan <input data-key="from" maxlength="80" value="<?= h($q['from']) ?>"></label>
    </div>
    <?php $image($q['photo'], 'face') ?>
  </li>
<?php };
$partner = function (array $p) use ($tools, $image) { ?>
  <li class="row">
    <?php $tools() ?>
    <?php $image($p['logo'], 'partner') ?>
    <label>Nama organisasi <input data-key="name" maxlength="120" value="<?= h($p['name']) ?>"></label>
  </li>
<?php };
?>
<form class="editor" data-item="reviews" data-name="site">
  <div class="head"><div><h1>Testimoni &amp; mitra</h1><p>Tampil di Home. Testimoni utama dan logo mitra juga tampil di About.</p></div></div>
  <?php if ($shown): ?><p class="notice">Ini versi lama yang Anda buka dari riwayat. Klik <b>Terbitkan</b> untuk memakainya lagi, atau <a href="/admin/?p=reviews">kembali ke versi terakhir</a>.</p><?php endif ?>
  <div class="columns">
    <div>
      <section class="card">
        <h2>Testimoni utama</h2>
        <ol class="row-list" data-rows="main"><?php $quote($r['main'], false) ?></ol>
      </section>
      <section class="card">
        <h2>Testimoni tamu</h2>
        <p class="hint">Pakai kata-kata asli tamu, dengan izin mereka. Tiga testimoni terlihat paling rapi.</p>
        <ol class="row-list" data-rows="quotes"><?php foreach ($r['quotes'] as $q) $quote($q) ?></ol>
        <button class="btn plain" type="button" data-add="quotes"><?= $icon('plus') ?> Tambah testimoni</button>
        <template data-new="quotes"><?php $quote($empty) ?></template>
      </section>
      <section class="card">
        <h2>Logo mitra</h2>
        <p class="hint">Paling bagus PNG dengan latar putih atau transparan.</p>
        <ol class="row-list" data-rows="partners"><?php foreach ($r['partners'] as $p) $partner($p) ?></ol>
        <button class="btn plain" type="button" data-add="partners"><?= $icon('plus') ?> Tambah mitra</button>
        <template data-new="partners"><?php $partner($empty) ?></template>
      </section>
    </div>
    <div class="settings"><?php require __DIR__ . '/versions.php' ?></div>
  </div>
</form>
