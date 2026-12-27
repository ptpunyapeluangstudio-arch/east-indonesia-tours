<?php
$id = (int) ($_GET['id'] ?? 0);
$a = $id ? article($id) : null;
$a ??= ['id' => 0, 'title' => '', 'summary' => '', 'body' => '', 'day' => date('Y-m-d'), 'published' => 0, 'photo_id' => null, 'name' => null, 'slug' => ''];
$tools = [['h2', 'Subjudul', 'H2'], ['h3', 'Subjudul kecil', 'H3'], ['p', 'Teks biasa', '¶'], ['bold', 'Tebal', '<b>B</b>'], ['italic', 'Miring', '<i>I</i>'],
    ['ul', 'Daftar', $icon('list')], ['ol', 'Daftar angka', '1.'], ['quote', 'Kutipan', '“'], ['link', 'Tautan', $icon('link')], ['image', 'Foto', $icon('photos')], ['undo', 'Batalkan', $icon('undo')]];
?>
<form class="editor" data-article="<?= $a['id'] ?>">
  <div class="head">
    <div><p class="hint"><a href="/admin/?p=articles">Artikel</a></p><h1><?= $a['id'] ? 'Ubah artikel' : 'Tulis artikel' ?></h1></div>
    <span class="tag<?= $a['published'] ? ' on' : '' ?>" data-state><?= $a['published'] ? 'Tayang' : 'Draf' ?></span>
  </div>
  <div class="columns">
    <div class="card">
      <label>Judul <input name="title" maxlength="90" value="<?= h($a['title']) ?>" required><small>Dalam bahasa Inggris, sebaiknya paling banyak 60 huruf.</small></label>
      <label>Ringkasan <textarea name="summary" rows="2" maxlength="180"><?= h($a['summary']) ?></textarea><small>Satu atau dua kalimat. Muncul di bawah judul, di kartu artikel, dan di Google.</small></label>
      <div class="field"><span id="body-label">Isi artikel</span>
        <div class="tools" role="toolbar" aria-label="Format teks">
          <?php foreach ($tools as [$tool, $name, $sign]): ?><button type="button" data-tool="<?= $tool ?>" title="<?= $name ?>" aria-label="<?= $name ?>"><?= $sign ?></button><?php endforeach ?>
        </div>
        <div class="text" contenteditable="true" role="textbox" aria-multiline="true" aria-labelledby="body-label" data-body><?= $a['body'] ?></div>
      </div>
    </div>
    <div class="settings">
      <div class="card">
        <button class="btn wide" type="button" data-save="1"><?= $a['published'] ? 'Simpan perubahan' : 'Terbitkan' ?></button>
        <button class="btn plain wide" type="button" data-save="0"><?= $a['published'] ? 'Tarik jadi draf' : 'Simpan draf' ?></button>
        <a class="btn plain wide" data-preview href="/admin/?p=preview&amp;id=<?= $a['id'] ?>" target="eit-preview" hidden>Pratinjau</a>
        <a class="quiet" data-view href="/travel-info/<?= h($a['slug']) ?>/" target="_blank" rel="noopener"<?= $a['published'] ? '' : ' hidden' ?>>Lihat di website</a>
        <p class="error" role="alert" hidden></p>
      </div>
      <div class="card">
        <div class="field"><span>Foto utama</span>
          <input type="hidden" name="photo" value="<?= $a['photo_id'] ?>">
          <button class="main-photo" type="button" data-main-photo><?= $a['name'] ? '<img src="' . thumb($a) . '" alt="">' : '' ?><span><?= $icon('photos') ?> Pilih foto</span></button>
          <small>Foto mendatar, lebar minimal 1200 piksel.</small>
        </div>
        <label>Tanggal <input type="date" name="day" value="<?= h($a['day']) ?>" required></label>
      </div>
      <?php if ($a['id']): ?><button class="danger" type="button" data-post="article-delete" data-id="<?= $a['id'] ?>" data-ask="Hapus artikel ini? Ini tidak bisa dibatalkan."><?= $icon('trash') ?> Hapus artikel</button><?php endif ?>
    </div>
  </div>
</form>
