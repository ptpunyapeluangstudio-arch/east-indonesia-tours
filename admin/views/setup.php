<form class="gate card" data-form="setup">
  <img src="/assets/img/logo-bird.webp" width="64" height="64" alt="">
  <h1><?= $ready ? 'Buat password baru' : 'Buat akun pertama' ?></h1>
  <p class="hint">Kodenya ada di file <code>eit-config.php</code> di hosting, pada baris <code>setup_key</code>.</p>
  <label>Kode <input type="password" name="key" autocomplete="off" required autofocus></label>
  <?php if (!$ready): ?><label>Nama <input name="name" maxlength="80" autocomplete="name" required></label><?php endif ?>
  <label>Email <input type="email" name="email" autocomplete="username" required></label>
  <label>Password baru <input type="password" name="password" minlength="10" autocomplete="new-password" required><small>Minimal 10 karakter.</small></label>
  <button class="btn" type="submit">Simpan</button>
  <p class="error" role="alert" hidden></p>
  <?php if ($ready): ?><p class="hint"><a href="/admin/">Kembali ke halaman masuk</a></p><?php endif ?>
</form>
