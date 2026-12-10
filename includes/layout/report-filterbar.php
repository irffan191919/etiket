<?php /** Period presets, dates and system filter, shared by the ticket and vendor reports. $repPage = the page to submit to. */ ?>
<form class="rep-filterbar no-print" method="get" action="<?= e(url($repPage)) ?>">
  <div class="rep-presets">
    <?php foreach ($presets as $k => $p): ?>
    <a class="pill <?= $activePreset === $k ? 'active' : '' ?>" href="<?= e(url($repPage, array_filter(['from' => $p[1], 'to' => $p[2], 'system' => $system], fn($v) => $v !== ''))) ?>"><?= e($p[0]) ?></a>
    <?php endforeach; ?>
  </div>
  <span class="rep-sep" aria-hidden="true"></span>
  <label class="rep-field"><span><?= e(t('From')) ?></span><input type="date" name="from" value="<?= e($from) ?>" max="<?= e(date('Y-m-d')) ?>"></label>
  <label class="rep-field"><span><?= e(t('Until')) ?></span><input type="date" name="to" value="<?= e($to) ?>" max="<?= e(date('Y-m-d')) ?>"></label>
  <label class="rep-field"><span><?= e(t('System')) ?></span>
    <select name="system">
      <option value=""><?= e(t('All systems')) ?></option>
      <?php foreach ($systemNames as $n): ?><option value="<?= e($n) ?>" <?= $system === $n ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?>
    </select></label>
  <button class="btn btn-gold btn-sm" type="submit"><?= e(t('Show')) ?></button>
</form>
