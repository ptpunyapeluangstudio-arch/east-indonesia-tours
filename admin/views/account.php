<div class="head"><div><h1>Akun</h1><p>Setiap orang sebaiknya punya akun sendiri.</p></div></div>
<div class="columns even">
  <form class="card" data-form="password">
    <h2>Ganti password saya</h2>
    <input type="email" value="<?= h($user['email']) ?>" autocomplete="username" hidden>
    <label>Password lama <input type="password" name="old" autocomplete="current-password" required></label>
    <label>Password baru <input type="password" name="password" minlength="10" autocomplete="new-password" required><small>Minimal 10 karakter.</small></label>
    <button class="btn" type="submit">Ganti password</button>
    <p class="error" role="alert" hidden></p>
  </form>
  <form class="card" data-form="user-add">
    <h2>Tambah akun</h2>
    <label>Nama <input name="name" maxlength="80" autocomplete="off" required></label>
    <label>Email <input type="email" name="email" autocomplete="off" required></label>
    <label>Password sementara <input type="password" name="password" minlength="10" autocomplete="new-password" required><small>Minta pemilik akun menggantinya setelah masuk.</small></label>
    <button class="btn" type="submit">Tambah akun</button>
    <p class="error" role="alert" hidden></p>
  </form>
</div>
<section class="card">
  <h2>Semua akun</h2>
  <ul class="rows">
    <?php foreach (q('SELECT * FROM eit_users ORDER BY id')->fetchAll() as $u): ?>
    <li><div><b><?= h($u['name']) ?></b><small><?= h($u['email']) ?> · terakhir masuk <?= $u['last_login'] ? (new DateTime($u['last_login']))->format('d-m-Y') : 'belum pernah' ?></small></div>
      <?php if ($u['id'] != $user['id']): ?><button class="danger" type="button" data-post="user-delete" data-id="<?= $u['id'] ?>" data-ask="Hapus akun <?= h($u['name']) ?>?">Hapus</button><?php else: ?><span class="tag on">Anda</span><?php endif ?></li>
    <?php endforeach ?>
  </ul>
</section>
