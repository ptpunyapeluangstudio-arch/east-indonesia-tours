<?php
$kind = 'page';
$name = is_string($_GET['name'] ?? null) && page_info($_GET['name']) ? $_GET['name'] : 'home';
$info = page_info($name);
$item = items('page')[$name] ?? null;
$shown = is_string($_GET['version'] ?? null) ? version('page', $name, $_GET['version']) : null;
$changes = $shown ?? latest('page', $name) ?? [];

$field = function (array $slot) use ($changes, $icon) {
    $label = SLOT_LABELS[$slot['tag']] ?? 'Teks';
    $value = $changes[$slot['id']] ?? $slot['text'] ?? $slot['photo'];
    if (isset($slot['photo'])): $photo = photo_ref($value); ?>
    <div class="field photo-field"><span><?= $label ?></span>
      <button class="main-photo<?= $slot['tag'] === 'hero' ? ' wide-photo' : '' ?>" type="button" data-photo="<?= $slot['id'] ?>" data-ref="<?= h($value) ?>"><img src="<?= h("{$photo['base']}-{$photo['widths'][0]}.webp") ?>" alt="" loading="lazy"><span><?= $icon('photos') ?> Ganti foto</span></button>
    </div>
    <?php else: $long = mb_strlen($slot['text']) > 60 || str_contains($slot['text'], "\n"); $attributes = "name=\"{$slot['id']}\" maxlength=\"" . slot_max($slot) . '" placeholder="' . h($slot['text']) . '"'; ?>
    <label><?= $label ?> <?= $long ? "<textarea rows=\"2\" $attributes>" . h($value) . '</textarea>' : "<input $attributes value=\"" . h($value) . '">' ?></label>
    <?php endif;
};
$changed = fn(array $group) => (bool) array_intersect_key($changes, array_column($group['slots'], 'id', 'id'));
?>
<form class="editor" data-item="page" data-name="<?= h($name) ?>">
  <div class="head">
    <div><p class="hint"><a href="/admin/?p=pages">Halaman</a></p><h1><?= h($info['title']) ?></h1></div>
    <?php if (isset($info['url'])): ?><a class="quiet" href="<?= h($info['url']) ?>" target="_blank" rel="noopener">Lihat di website</a><?php endif ?>
  </div>
  <?php if ($shown !== null): ?><p class="notice">Ini versi lama yang Anda buka dari riwayat. Klik <b>Terbitkan</b> untuk memakainya lagi, atau <a href="<?= h(item_page($kind, $name)) ?>">kembali ke versi terakhir</a>.</p><?php endif ?>
  <div class="columns">
    <div>
      <?php foreach ($info['groups'] as $n => $group): ?>
      <details class="card part"<?= $n === 0 ? ' open' : '' ?>>
        <summary><h2><?= h($group['title']) ?></h2><?= $changed($group) ? '<span class="tag on">Diubah</span>' : '' ?></summary>
        <?php foreach ($group['slots'] as $slot) $field($slot) ?>
      </details>
      <?php endforeach ?>
      <?php if (isset($info['url'])): ?>
      <details class="card part">
        <summary><h2>Tampilan di Google</h2><?= isset($changes['seo_title']) || isset($changes['seo_text']) ? '<span class="tag on">Diubah</span>' : '' ?></summary>
        <label>Judul di Google <input name="seo_title" maxlength="70" value="<?= h($changes['seo_title'] ?? $info['seo_title']) ?>"><small>Paling bagus 50 sampai 60 huruf.</small></label>
        <label>Deskripsi di Google <textarea name="seo_text" rows="3" maxlength="170"><?= h($changes['seo_text'] ?? $info['seo_text']) ?></textarea><small>Paling bagus 140 sampai 160 huruf.</small></label>
      </details>
      <?php endif ?>
    </div>
    <div class="settings">
      <?php require __DIR__ . '/versions.php' ?>
      <div class="card tips">
        <p class="hint">Tulis dalam bahasa Inggris.</p>
        <p class="hint">Kosongkan sebuah kolom untuk mengembalikan teks aslinya.</p>
        <p class="hint">Tekan Enter untuk baris baru. Tulis **dua bintang** untuk huruf tebal.</p>
        <p class="hint">[jumlah paket] otomatis diganti jumlah paket wisata.</p>
        <?php if ($name !== 'shared'): ?><p class="hint">Teks yang tidak ada di sini mungkin ada di <a href="/admin/?p=page&amp;name=shared">Bagian bersama</a>.</p><?php endif ?>
      </div>
    </div>
  </div>
</form>
