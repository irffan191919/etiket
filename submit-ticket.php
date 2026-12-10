<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_role('user', 'pic');   // every staff member may report a problem; a PIC is staff too

$errors = [];
$old = ['system' => '', 'module' => '', 'submodule' => '', 'description' => ''];
$duplicates = [];        // similar open tickets found on submit; the user must confirm past them
$kept = ['screenshot' => '', 'attachment' => '', 'attachment_name' => ''];   // uploads carried across the confirmation step

/** Verify a "kept" upload path signed with the CSRF token so it cannot be forged. */
$keptPath = function (string $field) use ($CONFIG): ?string {
    $path = post($field);
    $sig  = post($field . '_sig');
    if ($path !== '' && preg_match('#^uploads/[A-Za-z0-9-]+\.[a-z0-9]{2,5}$#', $path)
        && hash_equals(hash_hmac('sha256', $path, csrf_token()), $sig)
        && is_file(rtrim($CONFIG['app']['upload_dir'], '/\\') . DIRECTORY_SEPARATOR . basename($path))) {
        return $path;
    }
    return null;
};

/**
 * Validate and store one uploaded file. Returns [path, originalName] or null; appends to $errors.
 * The type is decided by the file's real content, never by its name.
 */
$storeUpload = function (string $field, int $maxBytes, array $allowed, string $what) use (&$errors, $CONFIG): ?array {
    if (empty($_FILES[$field]['name'])) {
        return null;
    }
    $f = $_FILES[$field];
    if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE || ($f['error'] === UPLOAD_ERR_OK && $f['size'] > $maxBytes)) {
        $errors[] = t(':what must be :n MB or smaller.', ['what' => $what, 'n' => round($maxBytes / 1048576)]);
        return null;
    }
    if ($f['error'] !== UPLOAD_ERR_OK) {
        $errors[] = t(':what could not be uploaded. Please try again.', ['what' => $what]);
        return null;
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) ?: '';
    $ext  = $allowed[$mime] ?? null;
    if (!$ext) {
        $errors[] = t(':what is not an allowed file type (:types).', ['what' => $what, 'types' => strtoupper(implode(', ', array_unique(array_values($allowed))))]);
        return null;
    }
    $dir = rtrim($CONFIG['app']['upload_dir'], '/\\');
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $name = date('Ymd') . '-' . bin2hex(random_bytes(8)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], $dir . DIRECTORY_SEPARATOR . $name)) {
        $errors[] = t(':what could not be saved on the server.', ['what' => $what]);
        return null;
    }
    return ['uploads/' . $name, mb_substr(basename((string) $f['name']), 0, 190)];
};

$systemList = systems(true);
// Module names per enabled system, as set in System settings > Systems and modules.
$modulesBySystem = [];
foreach (modules_by_system(true) as $sysName => $mods) {
    $modulesBySystem[$sysName] = array_values(array_map(fn($m) => (string) $m['name'], $mods));
}
// Sub-modules keyed "system|module" (only modules that have them), for the third dropdown.
$subsByModule = submodules_by_module();
$submodulesByKey = [];
foreach (modules(true) as $m) {
    if (!empty($subsByModule[(int) $m['id']])) {
        $submodulesByKey[$m['system_name'] . '|' . $m['name']] = array_values(array_map(fn($s) => (string) $s['name'], $subsByModule[(int) $m['id']]));
    }
}

if (is_post()) {
    csrf_check();
    $old = ['system' => post('system'), 'module' => trim(post('module')), 'submodule' => trim(post('submodule')), 'description' => post('description')];

    $systemOk = in_array($old['system'], array_column($systemList, 'name'), true);
    if (!$systemOk) {
        $errors[] = t('Please choose the system affected.');
    }
    // The module must be one of the chosen system's modules (System settings > Systems and modules).
    if ($systemOk && !in_array($old['module'], $modulesBySystem[$old['system']] ?? [], true)) {
        $errors[] = t('Please choose the module with the problem.');
    }
    // When the module has sub-modules, one of them must be chosen; otherwise there is none.
    $subOptions = $submodulesByKey[$old['system'] . '|' . $old['module']] ?? [];
    if ($subOptions && !in_array($old['submodule'], $subOptions, true)) {
        $errors[] = t('Please choose the sub-module with the problem.');
    } elseif (!$subOptions) {
        $old['submodule'] = '';
    }
    if (trim($old['description']) === '') {
        $errors[] = t('Please describe the problem.');
    }

    // Uploads: a screenshot (image) and, for anything heavier, a file. Both optional; both survive the duplicate step.
    $screenshotPath = $keptPath('kept_screenshot');
    $attachment     = null;
    if ($p = $keptPath('kept_attachment')) {
        $attachment = [$p, mb_substr(post('kept_attachment_name'), 0, 190)];
    }
    if (!$screenshotPath) {
        $screenshotPath = $storeUpload('screenshot', (int) $CONFIG['app']['max_upload_bytes'], $CONFIG['app']['allowed_mimes'], t('The screenshot'))[0] ?? null;
    }
    if (!$attachment) {
        $attachment = $storeUpload('attachment', (int) $CONFIG['app']['max_attachment_bytes'], $CONFIG['app']['allowed_attachment_mimes'], t('The attached file'));
    }

    // Duplicate check: show similar open tickets once and ask the person to confirm before creating another.
    if (!$errors && post('confirm_duplicate') !== '1') {
        $duplicates = similar_tickets((int) $user['department_id'], $old['system'] . ' / ' . $old['module'], $old['system'] . ' ' . $old['module'] . ' ' . $old['submodule'] . ' ' . $old['description']);
        if ($duplicates) {
            $kept = ['screenshot' => $screenshotPath ?? '', 'attachment' => $attachment[0] ?? '', 'attachment_name' => $attachment[1] ?? ''];
        }
    }

    if (!$errors && !$duplicates) {
        $subject = ticket_subject($old);
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $reference = next_ticket_reference((int) $user['department_id']);
            // Priority is filled in a moment later by rule_triage_ticket() (auto-triage).
            $pdo->prepare('INSERT INTO tickets (reference, `system`, module, submodule, priority, status, submitted_by, department_id, description, screenshot_path, attachment_path, attachment_name)
                           VALUES (?, ?, ?, ?, NULL, "Open", ?, ?, ?, ?, ?, ?)')
                ->execute([$reference, $old['system'], $old['module'], $old['submodule'], (int) $user['id'], (int) $user['department_id'],
                           trim($old['description']), $screenshotPath, $attachment[0] ?? null, $attachment[1] ?? null]);
            $id = (int) $pdo->lastInsertId();
            ticket_history_add($id, 'Ticket submitted.');
            audit('Submitted ticket', $reference);
            // Auto-triage: keyword rules set High / Medium / Low at once (Medium if nothing matches); the SLA clock starts now.
            $triage = rule_triage_ticket($id);
            notify(department_admin_ids((int) $user['department_id']), 'ticket_submitted',
                   ['ticket' => $reference, 'name' => $user['name'], 'module' => $subject, 'priority' => $triage['priority']], 'ticket.php?id=' . $id, $id);
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }

        // Confirmation e-mail to the submitter (template 1), then the suggestion.
        mail_send_template(1, $user, ['ticket_id' => $reference, 'module' => $subject, 'department' => $user['department_name']], 'ticket.php?id=' . $id);

        flash('success', t('Ticket :ticket submitted. Your IT team has been notified.', ['ticket' => $reference]));
        redirect('submit-ticket.php');
    }
}

$maxShot = round($CONFIG['app']['max_upload_bytes'] / 1048576);
$maxFile = round($CONFIG['app']['max_attachment_bytes'] / 1048576);
$fileTypes = strtoupper(implode(', ', array_unique(array_values($CONFIG['app']['allowed_attachment_mimes']))));
$pageTitle = t('Submit ticket');
$activeNav = 'submit';
require __DIR__ . '/includes/layout/header.php';
?>
<div class="content-head"><h1><?= e(t('Submit a ticket')) ?></h1><p><?= e(t('Report a system problem to your IT team.')) ?></p></div>

<?php foreach ($errors as $err): ?><div class="flash flash-error"><?= e($err) ?></div><?php endforeach; ?>

<?php if ($duplicates): ?>
<div class="panel" style="border-color:var(--amber-600);">
  <div class="panel-head"><h3><?= e(t('This might already be reported')) ?></h3><span class="badge badge-medium"><?= e(tn(count($duplicates), ':n similar open ticket', ':n similar open tickets')) ?></span></div>
  <div class="panel-body pad">
    <p class="static" style="margin-bottom:10px;"><?= e(t('These open tickets look like yours. If one of them is the same problem, there is no need to submit another — your IT team is already on it.')) ?></p>
    <div class="timeline" style="margin-bottom:14px;">
      <?php foreach ($duplicates as $d): ?>
        <div class="timeline-item">
          <div class="note"><?= e(ticket_no($d)) ?> · <?= e(ticket_subject($d)) ?> <?= status_badge($d['status']) ?><?php if ((int) $d['submitted_by'] === (int) $user['id']): ?> · <a class="link-teal" href="<?= e(url('ticket.php', ['id' => $d['id']])) ?>"><?= e(t('View')) ?></a><?php endif; ?></div>
          <div class="meta"><?= e((int) $d['submitted_by'] === (int) $user['id'] ? t('Submitted by you') : t('Submitted by :name', ['name' => $d['submitted_by_name']])) ?> · <?= e(fmt_date($d['created_at'])) ?> · <?= e(t('shared words')) ?>: <?= e(implode(', ', $d['shared'])) ?></div>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="form-actions" style="margin:0; padding:0; border:0;">
      <a class="btn btn-secondary" href="<?= e(url('my-tickets.php')) ?>"><?= e(t("It's the same problem — don't submit")) ?></a>
      <button type="submit" form="ticket-form" class="btn btn-primary"><?= e(t("It's different — submit anyway")) ?></button>
    </div>
  </div>
</div>
<?php endif; ?>

<div class="panel"><div class="panel-body pad">
  <form method="post" action="<?= e(url('submit-ticket.php')) ?>" enctype="multipart/form-data" id="ticket-form">
    <?= csrf_field() ?>
    <?php if ($duplicates): ?>
      <input type="hidden" name="confirm_duplicate" value="1">
      <?php foreach (['screenshot', 'attachment'] as $k): if ($kept[$k]): ?>
        <input type="hidden" name="kept_<?= $k ?>" value="<?= e($kept[$k]) ?>">
        <input type="hidden" name="kept_<?= $k ?>_sig" value="<?= e(hash_hmac('sha256', $kept[$k], csrf_token())) ?>">
      <?php endif; endforeach; ?>
      <?php if ($kept['attachment']): ?><input type="hidden" name="kept_attachment_name" value="<?= e($kept['attachment_name']) ?>"><?php endif; ?>
    <?php endif; ?>
    <div class="form-grid">
      <div class="field">
        <label for="f-system"><?= e(t('System affected')) ?></label>
        <select id="f-system" name="system" class="pick-native" aria-hidden="true" tabindex="-1">
          <option value=""><?= e(t('Choose a system...')) ?></option>
          <?php foreach ($systemList as $s): ?>
            <option value="<?= e($s['name']) ?>" <?= $old['system'] === $s['name'] ? 'selected' : '' ?>><?= e($s['name']) ?></option>
          <?php endforeach; ?>
        </select>
        <div class="pick" data-for="f-system" data-pick-required="<?= e(t('Please choose the system affected.')) ?>">
          <button type="button" class="pick-btn" aria-haspopup="listbox" aria-expanded="false">
            <span class="pick-label <?= $old['system'] === '' ? 'placeholder' : '' ?>"><?= e($old['system'] !== '' ? $old['system'] : t('Choose a system...')) ?></span>
            <svg class="pick-chev" width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M6 9l6 6 6-6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
          </button>
          <div class="pick-menu" role="listbox" hidden>
            <input type="search" class="pick-search" placeholder="<?= e(t('Type to search the system...')) ?>" aria-label="<?= e(t('Type to search the system...')) ?>" autocomplete="off">
            <?php foreach ($systemList as $s): ?>
            <button type="button" class="pick-opt plain <?= $old['system'] === $s['name'] ? 'selected' : '' ?>" data-value="<?= e($s['name']) ?>" data-label="<?= e($s['name']) ?>" data-search="<?= e(mb_strtolower($s['name'] . ' ' . system_kind_label($s['kind'] ?? 'internal'))) ?>" data-kind="<?= e($s['kind'] ?? 'internal') ?>" data-note="<?= e((string) ($s['note'] ?? '')) ?>" data-kind-label="<?= e(system_kind_label($s['kind'] ?? 'internal')) ?>" role="option"><span class="po-name"><?= e($s['name']) ?></span><?php if (($s['kind'] ?? 'internal') === 'external'): ?><?= system_kind_tag($s['kind']) ?><?php endif; ?></button>
            <?php endforeach; ?>
            <div class="pick-empty" hidden><?= e(t('No system matches.')) ?></div>
          </div>
        </div>
        <div class="field-error" data-pick-error hidden></div>
        <?php $oldSys = $old['system'] !== '' ? system_by_name($old['system']) : null; ?>
        <div class="sys-note <?= e($oldSys['kind'] ?? 'internal') ?>" id="sys-note" <?= $oldSys && $oldSys['note'] ? '' : 'hidden' ?>><span class="sys-tag <?= e($oldSys['kind'] ?? 'internal') ?>" <?= ($oldSys['kind'] ?? 'internal') === 'external' ? '' : 'hidden' ?>><?= e($oldSys ? system_kind_label($oldSys['kind'] ?? 'internal') : '') ?></span><span class="sys-note-text"><?= e((string) ($oldSys['note'] ?? '')) ?></span></div>
        <div class="helptext"><?= e(t('Click, then type part of the name to find it quickly.')) ?></div>
      </div>
      <div class="field">
        <label for="f-module"><?= e(t('Module with the problem')) ?></label>
        <?php $oldMods = $modulesBySystem[$old['system']] ?? []; ?>
        <select id="f-module" name="module" required <?= $oldMods ? '' : 'disabled' ?>
                data-placeholder="<?= e(t('Choose a module...')) ?>" data-placeholder-empty="<?= e(t('Choose a system first')) ?>">
          <option value=""><?= e($oldMods ? t('Choose a module...') : t('Choose a system first')) ?></option>
          <?php foreach ($oldMods as $m): ?>
            <option value="<?= e($m) ?>" <?= $old['module'] === $m ? 'selected' : '' ?>><?= e($m) ?></option>
          <?php endforeach; ?>
        </select>
        <div class="helptext"><?= e(t('The part of the system where the problem happens. Not listed? Choose "Umum".')) ?></div>
        <script>window.SUBMODULES_BY_MODULE = <?= json_encode((object) $submodulesByKey, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
        <script>window.MODULES_BY_SYSTEM = <?= json_encode($modulesBySystem, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
      </div>
      <?php $oldSubs = $submodulesByKey[$old['system'] . '|' . $old['module']] ?? []; ?>
      <div class="field" id="f-submodule-field" <?= $oldSubs ? '' : 'hidden' ?>>
        <label for="f-submodule"><?= e(t('Sub-module')) ?></label>
        <select id="f-submodule" name="submodule" <?= $oldSubs ? 'required' : 'disabled' ?> data-placeholder="<?= e(t('Choose a sub-module...')) ?>">
          <option value=""><?= e(t('Choose a sub-module...')) ?></option>
          <?php foreach ($oldSubs as $sm): ?>
            <option value="<?= e($sm) ?>" <?= $old['submodule'] === $sm ? 'selected' : '' ?>><?= e($sm) ?></option>
          <?php endforeach; ?>
        </select>
        <div class="helptext"><?= e(t('The part of the module where the problem happens.')) ?></div>
      </div>
      <div class="field span2">
        <label for="f-desc"><?= e(t('Problem description')) ?></label>
        <textarea id="f-desc" name="description" rows="6" placeholder="<?= e(t('What happened? What did you expect to happen instead? Which screen or step?')) ?>" required><?= e($old['description']) ?></textarea>
        <div id="dup-hint" class="ai-box muted-box" hidden style="margin-top:10px;"
             data-url="<?= e(url('api/similar.php')) ?>"
             data-l10n-title="<?= e(t('Already reported?')) ?>"
             data-l10n-intro="<?= e(t('These open tickets look similar. If one is the same problem, you can stop here.')) ?>"
             data-l10n-by="<?= e(t('by')) ?>" data-l10n-view="<?= e(t('View')) ?>"></div>
      </div>
      <div class="field">
        <label><?= e(t('Screenshot (optional)')) ?></label>
        <div class="dropzone" id="dropzone" data-l10n-pasted="<?= e(t('Screenshot pasted from clipboard')) ?>">
          <input type="file" name="screenshot" accept="image/png,image/jpeg,image/webp">
          <strong><?= e(t('Choose an image')) ?></strong> <?= e(t('drag it here, or press Ctrl+V to paste a screenshot — PNG, JPG or WebP, up to :n MB.', ['n' => $maxShot])) ?>
          <span class="file-name"><?= $kept['screenshot'] ? e(t('Screenshot kept from your previous attempt.')) : '' ?></span>
        </div>
        <div class="helptext"><?= e(t('A picture of the error helps the IT team see exactly what you see.')) ?></div>
      </div>
      <div class="field">
        <label><?= e(t('Attach a file (optional)')) ?></label>
        <div class="dropzone" id="dropzone-file">
          <input type="file" name="attachment" accept="<?= e(implode(',', array_keys($CONFIG['app']['allowed_attachment_mimes']))) ?>">
          <strong><?= e(t('Choose a file')) ?></strong> <?= e(t('for anything heavier than a screenshot — :types, up to :n MB.', ['types' => $fileTypes, 'n' => $maxFile])) ?>
          <span class="file-name"><?= $kept['attachment'] ? e($kept['attachment_name']) : '' ?></span>
        </div>
      </div>
    </div>
    <div class="form-actions">
      <button type="submit" class="btn btn-primary"><?= e(t('Submit ticket')) ?></button>
      <button type="reset" class="btn btn-secondary"><?= e(t('Clear form')) ?></button>
    </div>
  </form>
</div></div>
<?php require __DIR__ . '/includes/layout/footer.php';
