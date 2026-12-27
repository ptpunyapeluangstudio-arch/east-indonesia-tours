<?php /* The buttons and the history beside a form. Needs $kind, $name, $item and $shown (the version on screen) */ ?>
<div class="card actions">
  <button class="btn wide" type="button" data-save="1">Terbitkan</button>
  <button class="btn plain wide" type="button" data-save="0">Simpan draf</button>
  <button class="btn plain wide" type="button" data-look>Pratinjau</button>
  <p class="error" role="alert" hidden></p>
  <?php if ($item['draft'] ?? null): ?>
  <p class="hint">Ada draf yang belum tayang.</p>
  <button class="danger" type="button" data-post="item-discard" data-kind="<?= $kind ?>" data-name="<?= h($name) ?>" data-ask="Buang draf ini? Yang sudah tayang tidak berubah."><?= $icon('undo') ?> Buang draf</button>
  <?php endif ?>
</div>
<?php $list = $name === '' ? [] : versions($kind, $name); if ($list): ?>
<details class="card history"<?= $shown ? ' open' : '' ?>>
  <summary>Versi sebelumnya</summary>
  <ul>
    <?php foreach ($list as $n => $v): ?>
    <li><a href="<?= h(item_page($kind, $name) . "&version={$v['id']}") ?>"><?= (new DateTime($v['created']))->format('d-m-Y H:i') ?></a> <small><?= h($v['who']) ?><?= $n ? '' : ', terbaru' ?></small></li>
    <?php endforeach ?>
    <?php if (original($kind, $name) !== null): ?><li><a href="<?= h(item_page($kind, $name) . '&version=original') ?>">Versi asli website</a></li><?php endif ?>
  </ul>
</details>
<?php endif ?>
