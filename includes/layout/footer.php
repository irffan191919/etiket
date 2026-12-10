    </main>
  </div>
</div>

<div class="modal-overlay" id="confirm-modal" hidden>
  <div class="modal" role="dialog" aria-modal="true" aria-labelledby="confirm-title">
    <div class="modal-head"><h3 id="confirm-title"><?= e(t('Please confirm')) ?></h3><button type="button" class="modal-close" data-modal-close aria-label="<?= e(t('Close')) ?>">&times;</button></div>
    <div class="modal-body"><p id="confirm-message"></p></div>
    <div class="modal-foot">
      <button type="button" class="btn btn-secondary" data-modal-close><?= e(t('Cancel')) ?></button>
      <button type="button" class="btn btn-danger" id="confirm-ok"><?= e(t('Confirm')) ?></button>
    </div>
  </div>
</div>

<script src="<?= e(url('assets/js/app.js')) ?>?v=<?= filemtime(__DIR__ . '/../../assets/js/app.js') ?>"></script>
</body>
</html>
