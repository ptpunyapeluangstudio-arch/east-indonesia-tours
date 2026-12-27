<?php
[$kind, $name] = ['settings', 'site'];
$item = items('settings')['site'] ?? null;
$shown = is_string($_GET['version'] ?? null) ? version($kind, $name, $_GET['version']) : null;
$s = ($shown ?? latest($kind, $name)) + DEFAULT_SETTINGS;
$input = fn($key, $label, $hint = '', $more = '') => print("<label>$label <input name=\"$key\" value=\"" . h($s[$key]) . "\" $more>" . ($hint ? "<small>$hint</small>" : '') . '</label>');
?>
<form class="editor" data-item="settings" data-name="site">
  <div class="head"><div><h1>Pengaturan</h1><p>Berlaku di semua halaman website, termasuk tombol WhatsApp dan formulir.</p></div></div>
  <?php if ($shown): ?><p class="notice">Ini versi lama yang Anda buka dari riwayat. Klik <b>Terbitkan</b> untuk memakainya lagi, atau <a href="/admin/?p=settings">kembali ke versi terakhir</a>.</p><?php endif ?>
  <div class="columns">
    <div>
      <section class="card">
        <h2>Logo dan nama</h2>
        <div class="logo-field">
          <img src="<?= $s['logo'] ? h("/media/{$s['logo']}-208.webp") : '/assets/img/logo-bird.webp' ?>" width="104" height="104" alt="Logo sekarang" data-logo>
          <div><input type="hidden" name="logo" value="<?= h($s['logo']) ?>">
            <label class="btn plain"><input type="file" accept="image/png,image/svg+xml,image/webp,image/jpeg" data-logo-file> Ganti logo</label>
            <button class="danger" type="button" data-logo-old<?= $s['logo'] ? '' : ' hidden' ?>>Pakai logo asli</button>
            <small>Logo gambar saja, tanpa tulisan. Paling bagus PNG latar transparan atau SVG, bentuk persegi, minimal 200 × 200 piksel.</small></div>
        </div>
        <?php $input('name', 'Nama di sebelah logo', 'Paling banyak 30 huruf supaya muat di HP.', 'maxlength="30" required') ?>
        <?php $input('tagline', 'Teks kecil di bawah nama', '', 'maxlength="30"') ?>
      </section>
      <section class="card">
        <h2>Kontak</h2>
        <?php $input('whatsapp', 'Nomor WhatsApp dan telepon', 'Dengan kode negara, contoh +62 811 461 6461.', 'type="tel" maxlength="22" required') ?>
        <?php $input('email', 'Email', 'Formulir Request a quote juga memakai alamat ini.', 'type="email" maxlength="100" required') ?>
        <?php $input('email2', 'Email kedua', 'Boleh kosong. Muncul sebagai CC di halaman Contact.', 'type="email" maxlength="100"') ?>
        <?php $input('street', 'Alamat kantor', '', 'maxlength="60" required') ?>
        <?php $input('street2', 'Alamat baris kedua', '', 'maxlength="60"') ?>
        <div class="fields"><?php $input('city', 'Kota', '', 'maxlength="40" required') ?><?php $input('postcode', 'Kode pos', '', 'maxlength="10"') ?></div>
      </section>
      <section class="card">
        <h2>Media sosial</h2>
        <p class="hint">Kosongkan untuk menghilangkan ikonnya dari website.</p>
        <?php foreach (SOCIAL as $key => [$label]) $input($key, $label, '', 'type="url" maxlength="200"') ?>
      </section>
    </div>
    <div class="settings"><?php require __DIR__ . '/versions.php' ?></div>
  </div>
</form>
