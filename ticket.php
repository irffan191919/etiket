<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_login();

// Accept either the internal id (?id=1043) or the reference (?id=LIC-0007 / ?ref=LIC-0007).
$raw = get('id') !== '' ? get('id') : get('ref');
if (ctype_digit($raw)) {
    $id = (int) $raw;
} else {
    $st = db()->prepare('SELECT id FROM tickets WHERE reference = ?');
    $st->execute([strtoupper(trim($raw))]);
    $id = (int) ($st->fetchColumn() ?: 0);
}
$ticket = $id > 0 ? fetch_ticket_for($id, $user) : null;
if (!$ticket) {
    flash('error', t('That ticket does not exist or you do not have access to it.'));
    redirect($user['role'] === 'user' ? 'my-tickets.php' : 'manage-tickets.php');
}

$canManage  = in_array($user['role'], ['admin', 'superadmin'], true);   // Admins refer tickets to a Ketua Unit and merge duplicates; the Ketua Bahagian (superadmin) finishes them
$isPic      = in_array($user['role'], ['pic', 'ketua_unit', 'superadmin'], true) && (int) $ticket['assigned_to'] === (int) $user['id'];   // whoever is assigned works the ticket like a PIC: status, notes, return to the Ketua Unit
$isUnitHead = $user['role'] === 'ketua_unit' && (int) ($ticket['unit_head_id'] ?? 0) === (int) $user['id'];   // assigns the PIC / vendor and checks the fix
$isVendor   = $user['role'] === 'vendor' && (int) $ticket['vendor_id'] === (int) ($user['vendor_id'] ?? 0);
$isSuper    = is_super($user);                                           // Ketua Bahagian (or acting): may step in anywhere and finish a checked ticket
$canAssign  = $isSuper || $isUnitHead;                                  // who picks the PIC
$canUpdate  = $canManage || $isPic || $isUnitHead;
$staff      = $canAssign ? pics_for_ticket($ticket) : [];
$unitHeads  = $canManage ? unit_heads_for_ticket($ticket) : [];
// Who has the ticket now, the PIC or a vendor? A ticket can have both on record (the PIC could not fix
// it and the Ketua Unit passed it on), so the later of the two hand-overs decides.
$vendorHandler = 0;
if (!empty($ticket['vendor_id'])) {
    $st = db()->prepare("SELECT note FROM ticket_history WHERE ticket_id = ? AND (note LIKE 'Sent to vendor%' OR note LIKE 'Assigned to %' OR note LIKE 'Auto-assigned to %') ORDER BY id DESC LIMIT 1");
    $st->execute([(int) $ticket['id']]);
    $lastHandOver = (string) $st->fetchColumn();
    if ($ticket['status'] === 'With Vendor' || str_starts_with($lastHandOver, 'Sent to vendor')) {
        $vendorHandler = (int) $ticket['vendor_id'];
    }
}

const PIC_STATUSES       = ['In Progress', 'On Hold', 'Resolved'];                                    // what a PIC may set; a vendor is the Ketua Unit's decision
const UNIT_HEAD_STATUSES = ['With Unit Head', 'In Progress', 'On Hold', 'With Vendor', 'Resolved'];   // what a Ketua Unit may set
const ADMIN_STATUSES     = ['Open', 'With Unit Head', 'On Hold', 'Reopened'];                         // an Admin refers; progress belongs to the unit
$allowedStatuses = $isSuper ? TICKET_STATUSES : ($isUnitHead ? UNIT_HEAD_STATUSES : ($isPic ? PIC_STATUSES : ADMIN_STATUSES));
// While the vendor has the ticket, only the vendor's "Fixed — send back" makes it Resolved; it then goes to the Ketua Unit to check.
if (!$isSuper && $ticket['status'] === 'With Vendor') {
    $allowedStatuses = array_values(array_diff($allowedStatuses, ['Resolved']));
}

// ---------------------------------------------------------------
// Vendor account: update their reference / expected date, or send the ticket back to IT
// ---------------------------------------------------------------
if (is_post() && $isVendor && in_array(post('action'), ['vendor_update', 'vendor_return'], true)) {
    csrf_check();
    if ($ticket['status'] !== 'With Vendor') {
        flash('error', t('This ticket is not with you at the moment.'));
        redirect('ticket.php', ['id' => $id]);
    }
    $ref = mb_substr(post('vendor_ref'), 0, 80);
    $exp = post('vendor_expected');
    if ($exp !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $exp)) {
        flash('error', t('Please enter the expected date as YYYY-MM-DD.'));
        redirect('ticket.php', ['id' => $id]);
    }
    $link = 'ticket.php?id=' . $id;
    $itPeople = array_merge(department_admin_ids((int) $ticket['department_id']), $ticket['assigned_to'] ? [(int) $ticket['assigned_to']] : []);
    if (post('action') === 'vendor_update') {
        db()->prepare('UPDATE tickets SET vendor_ref = ?, vendor_expected = ? WHERE id = ?')->execute([$ref !== '' ? $ref : null, $exp !== '' ? $exp : null, $id]);
        ticket_history_add($id, 'Vendor details updated.');
        audit('Vendor updated reference / expected date', ticket_no($ticket), (int) $ticket['department_id']);
        notify($itPeople, 'ticket_with_vendor', ['ticket' => ticket_no($ticket), 'vendor' => $user['vendor_name'] ?? '', 'ref' => $ref !== '' ? $ref : '—', 'expected' => $exp !== '' ? $exp : '—'], $link, $id);
        flash('success', t('Your details have been saved and the IT team notified.'));
        redirect('ticket.php', ['id' => $id]);
    }
    $note = trim(post('note'));
    if (mb_strlen($note) < 3) {
        flash('error', t('Please say briefly what was done before sending the ticket back.'));
        redirect('ticket.php', ['id' => $id]);
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        // The vendor's fix goes to the Ketua Unit to check; the PIC and admins are copied.
        $resolution = ($ticket['resolution'] ? $ticket['resolution'] . "\n\n" : '') . ($user['vendor_name'] ?? t('Vendor')) . ': ' . $note;
        $pdo->prepare("UPDATE tickets SET status = 'Resolved', resolution = ?, responded_at = COALESCE(responded_at, NOW()), vendor_seconds = vendor_seconds + GREATEST(0, TIMESTAMPDIFF(SECOND, vendor_since, NOW())), vendor_since = NULL WHERE id = ?")->execute([mb_substr($resolution, 0, 4000), $id]);
        mark_resolved($id, (int) $user['id']);
        ticket_history_add($id, 'Returned from vendor: ' . mb_substr($note, 0, 200));
        ticket_history_add($id, 'Status changed to Resolved.');
        add_ticket_comment($ticket, $user, $note, 'vendor', false);   // the "sent back" message below already carries the note
        audit('Vendor resolved ticket', ticket_no($ticket), (int) $ticket['department_id']);
        notify($itPeople, 'ticket_vendor_returned', ['ticket' => ticket_no($ticket), 'vendor' => $user['vendor_name'] ?? '', 'note' => mb_substr($note, 0, 90)], $link, $id);
        notify(array_merge(ticket_audience($ticket), $ticket['assigned_to'] ? [(int) $ticket['assigned_to']] : []), 'status_changed', ['ticket' => ticket_no($ticket), 'status' => 'Resolved', 'resolution' => mb_substr($resolution, 0, 1000)], $link, $id);
        notify_needs_confirmation($ticket, $user);
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    flash('success', t('Ticket :ticket is marked resolved and sent to the Ketua Unit to check.', ['ticket' => ticket_no($ticket)]));
    redirect('dashboard.php');
}

// ---------------------------------------------------------------
// Comments: submitter, followers and admins talk on the ticket
// ---------------------------------------------------------------
if (is_post() && post('action') === 'comment') {
    csrf_check();
    if ($user['role'] === 'vendor' && !$isVendor) {
        flash('error', t('You do not have access to that page.'));
        redirect('vendor-tickets.php');
    }
    $body = trim(post('body'));
    if ($ticket['merged_into'] !== null) {
        flash('error', t('This ticket was merged; please comment on :target instead.', ['target' => ticket_no((int) $ticket['merged_into'])]));
        redirect('ticket.php', ['id' => $id]);
    }
    if (mb_strlen($body) < 2 || mb_strlen($body) > COMMENT_MAX_LENGTH) {
        flash('error', t('Please write a comment of 2 to :n characters.', ['n' => COMMENT_MAX_LENGTH]));
        redirect('ticket.php', ['id' => $id]);
    }
    add_ticket_comment($ticket, $user, $body, post('audience', 'all'));
    flash('success', t('Comment posted.'));
    redirect('ticket.php?id=' . $id . '#comments');
}

// ---------------------------------------------------------------
// Submitter reopens a resolved/closed ticket
// ---------------------------------------------------------------
if (is_post() && post('action') === 'reopen') {
    csrf_check();
    if (!can_reopen($ticket, $user)) {
        flash('error', t('This ticket can no longer be reopened. Please submit a new ticket instead.'));
        redirect('ticket.php', ['id' => $id]);
    }
    $reason = post('reason');
    if (mb_strlen($reason) < 5) {
        flash('error', t('Please tell us briefly why the problem is not fixed.'));
        redirect('ticket.php', ['id' => $id]);
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare("UPDATE tickets SET status = 'Reopened', reopen_count = reopen_count + 1 WHERE id = ?")->execute([$id]);
        ticket_history_add($id, 'Ticket reopened: ' . mb_substr($reason, 0, 200));
        audit('Reopened ticket', ticket_no($ticket), (int) $ticket['department_id']);
        $recipients = department_admin_ids((int) $ticket['department_id']);
        if (!empty($ticket['assigned_to'])) {
            $recipients[] = (int) $ticket['assigned_to'];
        }
        notify($recipients, 'ticket_reopened', ['ticket' => ticket_no($ticket), 'name' => $user['name'], 'reason' => mb_substr($reason, 0, 80)], 'ticket.php?id=' . $id, $id);
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    flash('success', t('Ticket :ticket has been reopened. Your IT team has been notified.', ['ticket' => ticket_no($ticket)]));
    redirect('ticket.php', ['id' => $id]);
}

// ---------------------------------------------------------------
// Admin / Super Admin: run the suggestions again (e.g. after keywords were added)
// ---------------------------------------------------------------
// ---------------------------------------------------------------
// Admin / Super Admin: merge this ticket into another (it becomes a closed duplicate)
// ---------------------------------------------------------------
if (is_post() && $canManage && post('action') === 'merge') {
    csrf_check();
    $ref = strtoupper(trim(post('target')));
    $st = db()->prepare('SELECT id FROM tickets WHERE reference = ?');
    $st->execute([$ref]);
    $targetId = (int) ($st->fetchColumn() ?: 0);
    $target = $targetId ? fetch_ticket_for($targetId, $user) : null;
    if (!$target) {
        flash('error', t('Ticket :ticket was not found in your scope.', ['ticket' => $ref !== '' ? $ref : '—']));
        redirect('ticket.php', ['id' => $id]);
    }
    try {
        merge_ticket($ticket, $target, $user);
        flash('success', t(':ticket has been merged into :target and closed. Its submitter will receive updates from :target.', ['ticket' => ticket_no($ticket), 'target' => ticket_no($target)]));
        redirect('ticket.php', ['id' => $target['id']]);
    } catch (RuntimeException $ex) {
        flash('error', $ex->getMessage());
        redirect('ticket.php', ['id' => $id]);
    }
}

// ---------------------------------------------------------------
// Admin / Ketua Bahagian: refer the ticket to a Ketua Unit
// ---------------------------------------------------------------
if (is_post() && $canManage && post('action') === 'refer') {
    csrf_check();
    $uhId = (int) post('unit_head_id', '0');
    $uh = null;
    foreach ($unitHeads as $h) {
        if ((int) $h['id'] === $uhId) {
            $uh = $h;
        }
    }
    if (!$uh) {
        flash('error', t('Please choose an active Ketua Unit.'));
        redirect('ticket.php', ['id' => $id]);
    }
    if (in_array($ticket['status'], ['Resolved', 'Verified', 'Closed'], true) || $ticket['merged_into'] !== null) {
        flash('error', t('This ticket is already resolved; nothing to refer.'));
        redirect('ticket.php', ['id' => $id]);
    }
    refer_ticket($ticket, $uh, $user);
    flash('success', t(':ticket referred to :name. They will assign a PIC or pass it to a vendor.', ['ticket' => ticket_no($ticket), 'name' => $uh['name']]));
    redirect('dashboard.php');
}

// ---------------------------------------------------------------
// PIC cannot fix it: back to the Ketua Unit, who decides on a vendor or another PIC
// ---------------------------------------------------------------
if (is_post() && $isPic && post('action') === 'return_to_unit') {
    csrf_check();
    if (!in_array($ticket['status'], ['In Progress', 'On Hold', 'Reopened'], true) || $ticket['merged_into'] !== null) {
        flash('error', t('Only a ticket you are working on can be returned to the Ketua Unit.'));
        redirect('ticket.php', ['id' => $id]);
    }
    if (empty($ticket['unit_head_id'])) {
        flash('error', t('This ticket has no Ketua Unit to return it to.'));
        redirect('ticket.php', ['id' => $id]);
    }
    $reason = trim(post('note'));
    if (mb_strlen($reason) < 5) {
        flash('error', t('Please say briefly why it cannot be fixed.'));
        redirect('ticket.php', ['id' => $id]);
    }
    return_to_unit_head($ticket, $reason, $user);
    flash('success', t(':ticket returned to :name (Ketua Unit).', ['ticket' => ticket_no($ticket), 'name' => $ticket['unit_head_name']]));
    redirect('dashboard.php');
}

// ---------------------------------------------------------------
// Ketua Unit checks the fix; Ketua Bahagian finishes it; either can send it back
// ---------------------------------------------------------------
if (is_post() && ($isUnitHead || $isSuper) && in_array(post('action'), ['verify', 'finalise', 'confirm_close', 'send_back'], true)) {
    csrf_check();
    $act = post('action');
    if ($act === 'verify') {
        if ($ticket['status'] !== 'Resolved') {
            flash('error', t('Only a Resolved ticket can be checked.'));
            redirect('ticket.php', ['id' => $id]);
        }
        // Either the ticket's Ketua Unit or the Ketua Bahagian checks the fix: whoever gets to it first.
        verify_ticket($ticket, $user);
        flash('success', $isSuper ? t(':ticket checked. You can finish it now.', ['ticket' => ticket_no($ticket)])
                                  : t(':ticket checked and passed to the Ketua Bahagian to finish.', ['ticket' => ticket_no($ticket)]));
    } elseif ($act === 'finalise') {
        // Check and finish in one go: the ticket is Closed and the submitter is told by e-mail; a phone call can follow.
        if ($ticket['status'] !== 'Resolved') {
            flash('error', t('Only a Resolved ticket can be checked.'));
            redirect('ticket.php', ['id' => $id]);
        }
        finalise_ticket($ticket, $user);
        flash('success', t(':ticket checked and finished. :name has been e-mailed; call them too if it was urgent.', ['ticket' => ticket_no($ticket), 'name' => $ticket['submitted_by_name']]));
        redirect('ticket.php', ['id' => $id]);
    } elseif ($act === 'confirm_close') {
        if ($ticket['status'] !== 'Verified') {
            flash('error', t('Only a checked (Verified) ticket can be finished.'));
            redirect('ticket.php', ['id' => $id]);
        }
        confirm_close_ticket($ticket, $user);
        flash('success', t(':ticket finished. Now tell the submitter by e-mail.', ['ticket' => ticket_no($ticket)]));
        redirect('ticket.php', ['id' => $id]);
    } else {
        if (!in_array($ticket['status'], ['Resolved', 'Verified'], true)) {
            flash('error', t('Only a Resolved or Verified ticket can be sent back.'));
            redirect('ticket.php', ['id' => $id]);
        }
        $note = post('note');
        if (mb_strlen($note) < 5) {
            flash('error', t('Please say briefly what still needs doing.'));
            redirect('ticket.php', ['id' => $id]);
        }
        send_back_ticket($ticket, $note, $user);
        flash('success', t(':ticket sent back for more work.', ['ticket' => ticket_no($ticket)]));
    }
    redirect('dashboard.php');   // the ticket has moved on to someone else; back to your own list
}

// ---------------------------------------------------------------
// Admin / Super Admin updates (priority, status, assignee, resolution)
// ---------------------------------------------------------------
if (is_post() && $canUpdate) {
    csrf_check();
    // The PIC may change priority, status and notes after reading the problem; only Admins change the assignee.
    $newPriority   = post('priority') !== '' ? post('priority') : (string) ($ticket['priority'] ?? AUTO_TRIAGE_DEFAULT);
    $newStatus     = post('status');
    // "Assigned to" lists PICs and vendors together. A vendor entry is "vendor:<id>": the PIC (if
    // any) stays on the ticket, the ticket goes With Vendor with that vendor. Only the Ketua Unit and
    // the Ketua Bahagian choose; a PIC who cannot fix a ticket returns it to the Ketua Unit.
    // Step 1 says internal or vendor; the drop-down for that step says who. No decision = leave the assignee as is.
    $kindPost = post('assign_kind', '');
    $rawAssignee = $kindPost === 'vendor' ? 'vendor:' . (int) post('assign_vendor', '0')
                 : ($kindPost === 'pic' ? (string) (int) post('assign_pic', '0') : (string) (int) ($ticket['assigned_to'] ?? 0));
    $handoffVendor = $canAssign && str_starts_with($rawAssignee, 'vendor:') ? (int) substr($rawAssignee, 7) : 0;
    $newAssignee   = ($canAssign && !$handoffVendor) ? (int) $rawAssignee : (int) ($ticket['assigned_to'] ?? 0);
    if ($handoffVendor && $handoffVendor !== $vendorHandler) {
        $newStatus = 'With Vendor';   // newly handed to a vendor; a ticket that vendor already has (or has fixed) keeps whatever status was chosen
    }
    $newResolution = post('resolution');
    $errors = [];

    if (!in_array($newPriority, TICKET_PRIORITIES, true)) {
        $errors[] = t('Please choose a valid priority.');
    }
    // Passing a ticket to a vendor means IT could not fix it: it becomes High priority.
    if ($newStatus === 'With Vendor' && $ticket['status'] !== 'With Vendor') {
        $newPriority = 'High';
    }
    if (!in_array($newStatus, TICKET_STATUSES, true)) {
        $errors[] = t('Please choose a valid status.');
    }
    if (!$isSuper && $newStatus === 'Closed' && $ticket['status'] !== 'Closed') {
        $errors[] = t('Only the Ketua Bahagian can finish a ticket. Mark it Resolved; the Ketua Unit checks it first.');
    }
    if (!$isSuper && $ticket['status'] === 'With Vendor' && $newStatus === 'Resolved') {
        $errors[] = t('The ticket is with the vendor. Only the vendor marks it fixed; it then comes to the Ketua Unit to check.');
    }
    // Once the Ketua Unit has checked the fix, or the Ketua Bahagian has finished it, only the
    // Ketua Bahagian (or the submitter, by reopening) can move the ticket again.
    if (!$isSuper && in_array($ticket['status'], ['Verified', 'Closed'], true)) {
        $errors[] = t('This ticket has already been checked and finished. The submitter can reopen it if the problem comes back.');
    }
    // A Ketua Unit who picks a PIC starts the work: the ticket moves to In Progress by itself.
    if ($isUnitHead && $newAssignee && in_array($newStatus, ['Open', 'With Unit Head', 'Reopened'], true)) {
        $newStatus = 'In Progress';
    }
    if ($newStatus !== $ticket['status'] && !in_array($newStatus, $allowedStatuses, true)) {
        $errors[] = $isPic ? t('As the PIC you can set In Progress, On Hold or Resolved. If you cannot fix it, return it to the Ketua Unit.')
                  : ($isUnitHead ? t('As the Ketua Unit you can set In Progress, On Hold, With Vendor or Resolved.')
                  : t('As the Admin you refer the ticket to a Ketua Unit; only they and the PIC change its progress.'));
    }
    $holdReason = post('hold_reason');
    if ($newStatus === 'On Hold' && $ticket['status'] !== 'On Hold' && mb_strlen($holdReason) < 3) {
        $errors[] = t('Please say what the ticket is waiting for before putting it on hold.');
    }
    // With Vendor needs a vendor; the reference and expected date are optional.
    $vendorId       = $handoffVendor ?: (int) post('vendor_id', '0');
    $vendorRef      = mb_substr(post('vendor_ref'), 0, 80);
    $vendorExpected = post('vendor_expected');
    $activeVendorIds = array_map(fn($v) => (int) $v['id'], vendors(true));
    if ($newStatus === 'With Vendor' && !in_array($vendorId, $activeVendorIds, true) && !($ticket['status'] === 'With Vendor' && $vendorId === 0)) {
        $errors[] = t('Please choose the vendor the ticket is being passed to.');
    }
    if ($vendorExpected !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $vendorExpected)) {
        $errors[] = t('Please enter the expected date as YYYY-MM-DD.');
    }
    if ($canAssign && $newAssignee !== 0 && !in_array($newAssignee, array_map(fn($s) => (int) $s['id'], $staff), true)) {
        $errors[] = is_central_helpdesk() ? t('The assignee must be an active PIC.') : t('The assignee must be an active PIC in :dept.', ['dept' => $ticket['department_name']]);
    }
    $fixShot = null;
    if (!$errors && $isPic) {
        $fixShot = store_upload('fix_screenshot', (int) $CONFIG['app']['max_upload_bytes'], $CONFIG['app']['allowed_mimes'], t('The screenshot'), $errors)[0] ?? null;
    }
    if (!$errors) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $changes = 0;
            if ($fixShot) {
                $pdo->prepare('UPDATE tickets SET fix_screenshot_path = ? WHERE id = ?')->execute([$fixShot, $id]);
                ticket_history_add($id, 'Screenshot of the fix attached.');
                $changes++;
            }
            $reopenInc = 0;
            $link = 'ticket.php?id=' . $id;
            $submitter = (int) $ticket['submitted_by'];
            $audience  = ticket_audience($ticket);   // submitter + followers of merged duplicates
            // One action = one message to the submitter. Everything that happens in this request is collected and only
            // the most telling event is sent (sent to vendor > finished/resolved > on hold > assigned > status > priority > notes).
            $tell = null;
            $tellAudience = function (string $type, array $params, int $rank) use (&$tell) {
                if ($tell === null || $rank > $tell['rank']) { $tell = ['type' => $type, 'params' => $params, 'rank' => $rank]; }
            };
            $oldPriority = (string) ($ticket['priority'] ?? '');
            if ($newPriority !== $oldPriority) {
                $why = ($newStatus === 'With Vendor' && $ticket['status'] !== 'With Vendor' && $newPriority === 'High') ? ' (passed to vendor)' : '';
                ticket_history_add($id, 'Priority set to ' . $newPriority . '.' . $why);
                audit('Set ticket priority to ' . $newPriority . ($ticket['rule_priority'] ? ' (auto-triage said ' . $ticket['rule_priority'] . ')' : '') . $why,
                      ticket_no($ticket), (int) $ticket['department_id']);
                $tellAudience('priority_set', ['ticket' => ticket_no($ticket), 'priority' => $newPriority], 40);
                $changes++;
            }
            if ($newStatus !== $ticket['status']) {
                ticket_history_add($id, 'Status changed to ' . $newStatus . '.');
                audit('Updated ticket status to ' . $newStatus, ticket_no($ticket), (int) $ticket['department_id']);
                if ($newStatus === 'Reopened') {
                    $reopenInc = 1;
                }
                $statusParams = ['ticket' => ticket_no($ticket), 'status' => $newStatus];
                if ($newStatus === 'Resolved' && trim($newResolution) !== '') {
                    $statusParams['resolution'] = mb_substr(trim($newResolution), 0, 1000); // so the "resolved" e-mail carries the notes saved in this same request
                }
                // The submitter hears about it once (collected below); the PIC and the Ketua Unit are told directly, except
                // that the Ketua Unit is not told "Resolved" here because the "please check the fix" message covers it.
                $tellAudience('status_changed', $statusParams, in_array($newStatus, ['Resolved', 'Verified', 'Closed', 'Reopened'], true) ? 80 : 50);
                notify(array_merge([(int) ($ticket['assigned_to'] ?? 0)], $newStatus === 'Resolved' ? [] : [(int) ($ticket['unit_head_id'] ?? 0)]), 'status_changed', $statusParams, $link, $id, null, (int) $user['id']);
                if ($newStatus === 'Resolved') {
                    mark_resolved($id, (int) $user['id']);
                    notify_needs_confirmation(array_merge($ticket, ['priority' => $newPriority ?: null]), $user);
                } elseif ($newStatus === 'Verified') {
                    db()->prepare('UPDATE tickets SET verified_by = ?, verified_at = NOW() WHERE id = ?')->execute([(int) $user['id'], $id]);
                    notify(superadmin_ids(), 'ticket_verified', ['ticket' => ticket_no($ticket), 'name' => $user['name']], $link, $id);
                } elseif (in_array($ticket['status'], ['Resolved', 'Verified'], true)) {
                    db()->prepare('UPDATE tickets SET resolved_by = NULL, resolved_at = NULL, verified_by = NULL, verified_at = NULL WHERE id = ?')->execute([$id]);
                }
                if ($newStatus === 'Closed') {
                    db()->prepare('UPDATE tickets SET closed_by = ?, closed_at = NOW() WHERE id = ?')->execute([(int) $user['id'], $id]);
                }
                // SLA response: the first time work starts.
                if (empty($ticket['responded_at']) && in_array($newStatus, ['In Progress', 'With Vendor', 'Resolved', 'Verified', 'Closed'], true)) {
                    db()->prepare('UPDATE tickets SET responded_at = NOW() WHERE id = ?')->execute([$id]);
                }
                // On Hold pauses the SLA clock; leaving it banks the time spent on hold.
                if ($newStatus === 'On Hold') {
                    db()->prepare('UPDATE tickets SET on_hold_since = NOW(), hold_reason = ? WHERE id = ?')->execute([mb_substr($holdReason, 0, 255), $id]);
                    ticket_history_add($id, 'Put on hold: ' . mb_substr($holdReason, 0, 200));
                    $tellAudience('ticket_on_hold', ['ticket' => ticket_no($ticket), 'reason' => mb_substr($holdReason, 0, 120)], 85);
                } elseif ($ticket['status'] === 'On Hold') {
                    db()->prepare('UPDATE tickets SET hold_seconds = hold_seconds + GREATEST(0, TIMESTAMPDIFF(SECOND, on_hold_since, NOW())), on_hold_since = NULL WHERE id = ?')->execute([$id]);
                    ticket_history_add($id, 'Taken off hold.');
                    $tellAudience('ticket_off_hold', ['ticket' => ticket_no($ticket)], 60);
                }
                // With Vendor also pauses the clock and records who has it.
                if ($newStatus === 'With Vendor') {
                    $vId = $vendorId ?: (int) $ticket['vendor_id'];
                    db()->prepare('UPDATE tickets SET vendor_id = ?, vendor_ref = ?, vendor_expected = ?, vendor_since = NOW() WHERE id = ?')
                        ->execute([$vId, $vendorRef !== '' ? $vendorRef : null, $vendorExpected !== '' ? $vendorExpected : null, $id]);
                    $vName = vendor_name($vId);
                    $details = $vName . ($vendorRef !== '' ? ' (ref ' . $vendorRef . ')' : '') . ($vendorExpected !== '' ? ', expected ' . $vendorExpected : '');
                    ticket_history_add($id, 'Sent to vendor: ' . $details);
                    audit('Passed ticket to vendor ' . $vName, ticket_no($ticket), (int) $ticket['department_id']);
                    $vendorParams = ['ticket' => ticket_no($ticket), 'vendor' => $vName, 'ref' => $vendorRef !== '' ? $vendorRef : '—', 'expected' => $vendorExpected !== '' ? $vendorExpected : '—'];
                    $tellAudience('ticket_with_vendor', $vendorParams, 90);
                    notify([(int) ($ticket['assigned_to'] ?? 0), (int) ($ticket['unit_head_id'] ?? 0)], 'ticket_with_vendor', $vendorParams, $link, $id);
                    notify(vendor_user_ids($vId), 'vendor_new_ticket',
                           ['ticket' => ticket_no($ticket), 'module' => ticket_subject($ticket), 'ref' => $vendorRef !== '' ? $vendorRef : '—', 'expected' => $vendorExpected !== '' ? $vendorExpected : '—'], $link, $id);
                } elseif ($ticket['status'] === 'With Vendor') {
                    db()->prepare('UPDATE tickets SET vendor_seconds = vendor_seconds + GREATEST(0, TIMESTAMPDIFF(SECOND, vendor_since, NOW())), vendor_since = NULL WHERE id = ?')->execute([$id]);
                    ticket_history_add($id, 'Returned from vendor.');
                    audit('Ticket returned from vendor ' . ($ticket['vendor_name'] ?? ''), ticket_no($ticket), (int) $ticket['department_id']);
                    $tellAudience('ticket_back_from_vendor', ['ticket' => ticket_no($ticket), 'vendor' => (string) ($ticket['vendor_name'] ?? '')], 75);
                    notify((int) ($ticket['assigned_to'] ?? 0), 'ticket_back_from_vendor', ['ticket' => ticket_no($ticket), 'vendor' => (string) ($ticket['vendor_name'] ?? '')], $link, $id);
                }
                $changes++;
            } elseif ($newStatus === 'With Vendor') {
                // Still with the vendor: allow the reference / expected date (or the vendor) to be corrected.
                $newRef = $vendorRef !== '' ? $vendorRef : null;
                $newExp = $vendorExpected !== '' ? $vendorExpected : null;
                $newVid = $vendorId ?: (int) $ticket['vendor_id'];
                if ($newRef !== $ticket['vendor_ref'] || $newExp !== $ticket['vendor_expected'] || $newVid !== (int) $ticket['vendor_id']) {
                    db()->prepare('UPDATE tickets SET vendor_id = ?, vendor_ref = ?, vendor_expected = ? WHERE id = ?')->execute([$newVid, $newRef, $newExp, $id]);
                    ticket_history_add($id, 'Vendor details updated.');
                    $changes++;
                }
            }
            $oldAssignee = (int) ($ticket['assigned_to'] ?? 0);
            if ($newAssignee !== $oldAssignee) {
                $name = '';
                foreach ($staff as $s) {
                    if ((int) $s['id'] === $newAssignee) {
                        $name = $s['name'];
                    }
                }
                ticket_history_add($id, $newAssignee ? 'Assigned to ' . $name . '.' : 'Unassigned.');
                audit($newAssignee ? 'Assigned ticket to ' . $name : 'Unassigned ticket', ticket_no($ticket), (int) $ticket['department_id']);
                if ($newAssignee) {
                    notify($newAssignee, 'ticket_assigned_you', ['ticket' => ticket_no($ticket), 'module' => ticket_subject($ticket)], $link, $id);
                    $tellAudience('ticket_assigned', ['ticket' => ticket_no($ticket), 'name' => $name], 70);
                } else {
                    $tellAudience('ticket_unassigned', ['ticket' => ticket_no($ticket)], 65);
                }
                $changes++;
            }
            if (trim($newResolution) !== trim((string) $ticket['resolution'])) {
                ticket_history_add($id, 'Resolution notes updated.');
                audit('Updated resolution notes', ticket_no($ticket), (int) $ticket['department_id']);
                // Only the person fixing the ticket writes notes the submitter should read; a Ketua Unit's or Admin's note is
                // an instruction to the PIC and stays inside IT.
                if ($newAssignee && (int) $user['id'] === $newAssignee) {
                    $tellAudience('resolution_updated', ['ticket' => ticket_no($ticket)], 30);
                }
                $changes++;
            }
            if ($tell !== null) {
                notify($audience, $tell['type'], $tell['params'], $link, $id, null, (int) $user['id']);
            }
            $pdo->prepare('UPDATE tickets SET priority = ?, priority_set_by = ?, priority_set_at = ?, status = ?, assigned_to = ?, resolution = ?, reopen_count = reopen_count + ? WHERE id = ?')
                ->execute([
                    $newPriority,
                    $newPriority !== $oldPriority ? (int) $user['id'] : $ticket['priority_set_by'],
                    $ticket['priority_set_at'] ?: date('Y-m-d H:i:s'),   // the SLA clock started at auto-triage; a later change does not restart it
                    $newStatus, $newAssignee ?: null, $newResolution !== '' ? $newResolution : null, $reopenInc, $id,
                ]);
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
        if ($changes) {
            flash('success', t(':ticket sent.', ['ticket' => ticket_no($ticket)]));
            redirect('dashboard.php');   // the ticket has moved on; back to your own list
        }
        flash('info', t('No changes were made.'));
        redirect('ticket.php', ['id' => $id]);
    }
    foreach ($errors as $err) {
        flash('error', $err);
    }
    redirect('ticket.php', ['id' => $id]);
}

$history    = ticket_history($id);
$pageTitle  = ticket_no($ticket);
$activeNav  = $user['role'] === 'user' ? 'tickets' : 'manage-tickets';
$backHref   = $user['role'] === 'user' ? url('my-tickets.php') : url('manage-tickets.php');
$reopenable = can_reopen($ticket, $user);
$needsTriage = false;   // priorities are set automatically at submission
$isMerged    = $ticket['merged_into'] !== null;
$mergedInto  = $isMerged ? fetch_ticket_for((int) $ticket['merged_into'], $user) : null;
$children    = merged_children($id);
$duplicates  = ($canManage && !$isMerged && is_open_status($ticket['status']))
    ? similar_tickets((int) $ticket['department_id'], $ticket['system'] . ' / ' . $ticket['module'], $ticket['system'] . ' ' . $ticket['module'] . ' ' . $ticket['description'], $id, 5)
    : [];
$formPriority = $ticket['priority'] ?? AUTO_TRIAGE_DEFAULT;
$hasSuggestion = false;
$returnedNote = null;
if ($ticket['status'] === 'With Unit Head') {
    $st = db()->prepare("SELECT note, created_at FROM ticket_history WHERE ticket_id = ? AND note LIKE 'Returned to unit head by %' ORDER BY id DESC LIMIT 1");
    $st->execute([$id]);
    $returnedNote = $st->fetch() ?: null;
}
$longDate = function (string $ymd): string {
    $names = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    $ts = strtotime($ymd);
    return date('j', $ts) . ' ' . t($names[(int) date('n', $ts) - 1]) . (date('Y', $ts) !== date('Y') ? ' ' . date('Y', $ts) : '');
};
require __DIR__ . '/includes/layout/header.php';
?>
<div class="content-head">
  <h1><?= e(ticket_no($ticket)) ?> — <?= e(ticket_subject($ticket)) ?><?= overdue_tag($ticket) ?><?php if ((int) $ticket['reopen_count'] > 0): ?> <span class="badge badge-reopened"><?= e(tn((int) $ticket['reopen_count'], 'Reopened :n time', 'Reopened :n times')) ?></span><?php endif; ?><?php if ($isMerged): ?> <span class="badge badge-closed"><?= e(t('Merged')) ?></span><?php endif; ?></h1>
  <p><?= e(t('Submitted by :name, :dept', ['name' => $ticket['submitted_by_name'], 'dept' => $ticket['department_name']])) ?><?php if ($canUpdate): ?> · <a class="link-teal" href="<?= e(mailto_submitter($ticket)) ?>"<?= compose_mail_attrs() ?> title="<?= e(t('E-mail :name about :ticket', ['name' => $ticket['submitted_by_name'], 'ticket' => ticket_no($ticket)])) ?>">&#9993; <?= e($ticket['submitted_by_email']) ?></a><?php if (!empty($ticket['submitted_by_phone'])): ?> · <a class="link-teal" href="<?= e(tel_link($ticket['submitted_by_phone'])) ?>">&#9742; <?= e($ticket['submitted_by_phone']) ?></a><?php endif; endif; ?> · <?= e(fmt_datetime($ticket['created_at'])) ?> · <a class="link-teal" href="<?= e($backHref) ?>"><?= e(t('Back to list')) ?></a></p>
</div>

<?php if ($isMerged): ?>
  <div class="flash flash-info">
    <?= e(t('This ticket was closed as a duplicate and merged into :target.', ['target' => ticket_no((int) $ticket['merged_into'])])) ?>
    <?php if ($mergedInto): ?> <a class="link-teal" href="<?= e(url('ticket.php', ['id' => $mergedInto['id']])) ?>"><?= e(t('Open :target', ['target' => ticket_no($mergedInto)])) ?></a><?php endif; ?>
  </div>
<?php endif; ?>
<?php if ($children): ?>
  <div class="flash flash-info">
    <?= e(t('Merged into this ticket:')) ?>
    <?php foreach ($children as $i => $c): ?><?= $i ? ', ' : ' ' ?><a class="link-teal" href="<?= e(url('ticket.php', ['id' => $c['id']])) ?>"><?= e(ticket_no($c)) ?></a> (<?= e($c['submitted_by_name']) ?>)<?php endforeach; ?>
  </div>
<?php endif; ?>

<div class="ticket-layout with-side">
  <div class="ticket-col">
    <div class="panel">
      <div class="panel-head"><h3><?= e(t('Ticket details')) ?></h3><span><?= priority_badge($ticket['priority']) ?> <?= status_badge($ticket['status']) ?></span></div>
      <div class="panel-body pad">
        <?php $sysRow = $ticket['system'] ? system_by_name($ticket['system']) : null; ?>
        <div class="kv-row"><span class="k"><?= e(t('System')) ?></span><span class="v"><?= e($ticket['system'] ?: '—') ?><?php if ($sysRow && ($sysRow['kind'] ?? 'internal') !== 'internal'): ?> <?= system_kind_tag($sysRow['kind']) ?><?php endif; ?></span></div>
        <?php if ($sysRow && $sysRow['note']): ?><div class="kv-note"><?= system_note_box($sysRow) ?></div><?php endif; ?>
        <div class="kv-row"><span class="k"><?= e(t('Module')) ?></span><span class="v"><?= e($ticket['module']) ?></span></div>
        <?php if (($ticket['submodule'] ?? '') !== ''): ?><div class="kv-row"><span class="k"><?= e(t('Sub-module')) ?></span><span class="v"><?= e($ticket['submodule']) ?></span></div><?php endif; ?>
        <?php if ($ticket['unit_head_id'] && $user['role'] !== 'vendor'): ?><div class="kv-row"><span class="k"><?= e(t('Unit head')) ?></span><span class="v"><?= e($ticket['unit_head_name']) ?></span></div><?php endif; ?>
        <?php if ($ticket['vendor_id'] && ($ticket['status'] === 'With Vendor' || $canUpdate)): ?>
          <div class="kv-row"><span class="k"><?= e($ticket['status'] === 'With Vendor' ? t('With vendor') : t('Vendor involved')) ?></span><span class="v"><?= e($ticket['vendor_name']) ?><?php if ($canUpdate && $ticket['vendor_email']): ?> · <a class="link-teal" href="mailto:<?= e($ticket['vendor_email']) ?>?subject=<?= e(rawurlencode('[eTiket] ' . ticket_no($ticket) . ($ticket['vendor_ref'] ? ' / ' . $ticket['vendor_ref'] : '') . ' — ' . ticket_subject($ticket))) ?>"><?= e($ticket['vendor_contact'] ?: $ticket['vendor_email']) ?></a><?php endif; ?><?php if ($canUpdate && $ticket['vendor_phone']): ?> · <?= e($ticket['vendor_phone']) ?><?php endif; ?></span></div>
          <?php if ($ticket['vendor_ref']): ?><div class="kv-row"><span class="k"><?= e(t("Vendor's reference")) ?></span><span class="v mono"><?= e($ticket['vendor_ref']) ?></span></div><?php endif; ?>
          <?php if ($ticket['vendor_expected'] && $ticket['status'] === 'With Vendor'): ?><div class="kv-row"><span class="k"><?= e(t('Expected back')) ?></span><span class="v <?= strtotime($ticket['vendor_expected']) < strtotime('today') ? 'sla-late' : '' ?>"><?= e(fmt_date($ticket['vendor_expected'])) ?><?= strtotime($ticket['vendor_expected']) < strtotime('today') ? ' · ' . e(t('overdue from vendor')) : '' ?></span></div><?php endif; ?>
        <?php endif; ?>
        <div class="field" style="margin-top:14px;"><label><?= e(t('Problem description')) ?></label><p class="static pre"><?= e($ticket['description']) ?></p></div>
        <?php if ($ticket['attachment_path']): ?>
          <div class="field"><label><?= e(t('Attached file')) ?></label>
            <p class="static"><a class="link-teal" href="<?= e(url($ticket['attachment_path'])) ?>" target="_blank" rel="noopener" download="<?= e($ticket['attachment_name'] ?: basename($ticket['attachment_path'])) ?>">&#128206; <?= e($ticket['attachment_name'] ?: basename($ticket['attachment_path'])) ?></a></p>
          </div>
        <?php endif; ?>
        <?php if ($ticket['screenshot_path']): ?>
          <div class="field"><label><?= e(t('Screenshot')) ?></label>
            <a href="<?= e(url($ticket['screenshot_path'])) ?>" target="_blank" rel="noopener"><img class="screenshot-thumb" src="<?= e(url($ticket['screenshot_path'])) ?>" alt="<?= e(t('Screenshot attached to :ticket', ['ticket' => ticket_no($ticket)])) ?>"></a>
          </div>
        <?php endif; ?>
        <?php if (!empty($ticket['fix_screenshot_path'])): ?>
          <div class="field fix-proof"><label><?= e(t('Screenshot of the fix')) ?> <span class="sys-tag internal"><?= e(t('from the PIC')) ?></span></label>
            <a href="<?= e(url($ticket['fix_screenshot_path'])) ?>" target="_blank" rel="noopener"><img class="screenshot-thumb" src="<?= e(url($ticket['fix_screenshot_path'])) ?>" alt="<?= e(t('Screenshot of the fix')) ?>"></a>
          </div>
        <?php endif; ?>

        <?php if ($canUpdate): ?>
          <?php if ($ticket['rule_reason'] !== null && $ticket['rule_reason'] !== ''): ?>
            <div class="ai-box muted-box">
              <div class="ai-title"><?= e(t('Auto-triage')) ?> <?= priority_badge($ticket['rule_priority'] ?: AUTO_TRIAGE_DEFAULT) ?></div>
              <div class="ai-reason"><?= e(rule_reason_text($ticket['rule_reason'])) ?></div>
              <div class="ai-meta"><?= e($ticket['priority_set_by'] ? t('Changed since by :name.', ['name' => $ticket['assigned_to_name'] && (int) $ticket['priority_set_by'] === (int) $ticket['assigned_to'] ? $ticket['assigned_to_name'] : t('the IT team')]) : t('Set at submission from keywords found in the problem description. Change it below after reading the problem.')) ?></div>
            </div>
          <?php endif; ?>
      </div>
    </div>

    <?php // Whose screen is this? Each role's Action panel is shaped around that role's own job.
          $actRole  = $isUnitHead ? 'ketua_unit' : ($isSuper ? 'superadmin' : ($isPic ? 'pic' : ($canManage ? 'admin' : 'viewer')));   // an acting Ketua Bahagian still works their own unit's tickets as Ketua Unit
          $adminStep = $actRole === 'superadmin' && $canManage && !$isMerged && empty($ticket['unit_head_id']) && !in_array($ticket['status'], ['Resolved', 'Verified', 'Closed'], true);   // nobody has referred it yet: the Ketua Bahagian does the Admin's step
          $actTitle = ['admin' => t('Refer the ticket'), 'ketua_unit' => t('Decide and check'), 'pic' => t('Fix the ticket'), 'superadmin' => $adminStep ? t('Refer the ticket') : t('Monitor')][$actRole] ?? t('Action');
          $actIcon  = ['admin'      => '<path d="M5 12h12M13 7l5 5-5 5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>',
                       'ketua_unit' => '<path d="M12 4v6m0 0l-6 8m6-8l6 8" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>',
                       'pic'        => '<path d="M14.5 5.5a4 4 0 00-5.2 5.2L4 16v4h4l5.3-5.3a4 4 0 005.2-5.2l-2.6 2.6-2.4-.6-.6-2.4 2.6-2.6z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>',
                       'superadmin' => '<path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z" stroke="currentColor" stroke-width="1.8"/><circle cx="12" cy="12" r="2.8" stroke="currentColor" stroke-width="1.8"/>'][$actRole]
                      ?? '<circle cx="12" cy="12" r="8" stroke="currentColor" stroke-width="1.8"/>'; ?>
    <div class="panel action-panel act-<?= e($actRole) ?>">
      <div class="panel-head"><h3><span class="act-icon" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none"><?= $actIcon ?></svg></span><?= e($actTitle) ?></h3><span class="muted" style="font-size:12px;"><?= e(['pic' => t('Your part: fix it, then send it to the Ketua Unit.'), 'ketua_unit' => t('Your part: decide who fixes it, then check and finish it.'), 'superadmin' => $adminStep ? t("The Admin's step: nobody has referred this ticket yet, so refer it to a Ketua Unit.") : t('Your part: follow the ticket and step in only when needed.'), 'admin' => t('Your part: refer new tickets to a Ketua Unit.')][$actRole] ?? '') ?></span></div>
      <div class="panel-body pad">
          <?php if ($actRole === 'superadmin'):
                $monSla    = sla_for($ticket);
                $monHolder = ($ticket['status'] === 'With Vendor' && !empty($ticket['vendor_name'])) ? $ticket['vendor_name'] : ($ticket['assigned_to_name'] ?: ($ticket['unit_head_name'] ?: t('Admin (not yet referred)')));
                $monAge    = max(0, strtotime((string) ($ticket['closed_at'] ?: 'now')) - strtotime((string) $ticket['created_at']));
                $monState  = $monSla ? $monSla['resolve_state'] : 'n/a'; ?>
            <div class="mon-grid">
              <div class="mon-tile"><div class="mon-k"><?= e(t('Now with')) ?></div><div class="mon-v"><?= e($monHolder) ?></div><div class="mon-s"><?= status_badge($ticket['status']) ?></div></div>
              <div class="mon-tile"><div class="mon-k"><?= e(t('Ketua Unit')) ?></div><div class="mon-v"><?= e($ticket['unit_head_name'] ?: '—') ?></div><div class="mon-s"><?= e($ticket['unit_head_id'] ? t('Decides who fixes it, then checks') : t('Not yet referred')) ?></div></div>
              <div class="mon-tile"><div class="mon-k"><?= e(t('Ticket age')) ?></div><div class="mon-v"><?= e(sla_span($monAge)) ?></div><div class="mon-s"><?= e(t('since :when', ['when' => fmt_when($ticket['created_at'])])) ?></div></div>
              <div class="mon-tile state-<?= e($monState) ?>"><div class="mon-k"><?= e(t('Fix target')) ?></div><div class="mon-v"><?= e($monSla ? sla_line($monSla['resolve_state'], (int) $monSla['resolve_remaining'], $ticket['status']) : '—') ?></div><div class="mon-s"><?= $monSla ? sla_badge($monSla['resolve_state']) : '' ?></div></div>
            </div>
          <?php endif; ?>
          <?php if ($canManage && !$isMerged && !in_array($ticket['status'], ['Resolved', 'Verified', 'Closed'], true)): ?>
            <?php if ($actRole === 'superadmin' && !$adminStep): ?><details class="act-more"><summary><?= e(t('Refer it to another Ketua Unit')) ?></summary><?php endif; ?>
            <div class="ai-box confirm-box act-refer">
              <div class="ai-title"><?= e(t('Refer to Ketua Unit')) ?> <?= status_badge($ticket['status']) ?></div>
              <div class="ai-reason"><?= e($ticket['unit_head_id'] ? t('Currently with :name.', ['name' => $ticket['unit_head_name']]) : t('The Ketua Unit decides whether a PIC fixes it or a vendor is needed, then checks the fix.')) ?></div>
              <form method="post" action="<?= e(url('ticket.php', ['id' => $id])) ?>" class="sendback-form" style="margin-top:8px;">
                <?= csrf_field() ?><input type="hidden" name="action" value="refer">
                <?php if ($actRole === 'admin' || $adminStep): ?>
                <div class="ku-tiles" role="radiogroup" aria-label="<?= e(t('Ketua Unit')) ?>">
                  <?php foreach ($unitHeads as $h): ?>
                  <label class="ku-tile">
                    <input type="radio" name="unit_head_id" value="<?= (int) $h['id'] ?>" <?= (int) $ticket['unit_head_id'] === (int) $h['id'] ? 'checked' : '' ?> required>
                    <span class="po-avatar"><?= e(initials($h['name'])) ?></span>
                    <span class="ku-main"><span class="ku-name"><?= e($h['name']) ?></span><span class="ku-sub"><?= e(tn((int) $h['open_count'], ':n open', ':n open')) ?></span></span>
                    <?php if (!empty($h['handles'])): ?><span class="ao-tag"><?= e(t('Looks after this system')) ?></span><?php endif; ?>
                  </label>
                  <?php endforeach; ?>
                </div>
                <?php else: ?>
                <select name="unit_head_id" aria-label="<?= e(t('Ketua Unit')) ?>">
                  <option value="0"><?= e(t('Choose a Ketua Unit...')) ?></option>
                  <?php foreach ($unitHeads as $h): ?>
                    <option value="<?= (int) $h['id'] ?>" <?= (int) $ticket['unit_head_id'] === (int) $h['id'] ? 'selected' : '' ?>><?= e($h['name']) ?> — <?= e(tn((int) $h['open_count'], ':n open', ':n open')) ?><?= !empty($h['handles']) ? ' · ' . e(t('handles :system', ['system' => $ticket['system']])) : '' ?></option>
                  <?php endforeach; ?>
                </select>
                <?php endif; ?>
                <button type="submit" class="btn btn-primary btn-sm"><?= e($ticket['unit_head_id'] ? t('Re-refer') : t('Refer')) ?></button>
              </form>
              <div class="ai-meta"><?= e(t('Unit heads who look after this system are listed first, then by fewest open tickets.')) ?></div>
            </div>
            <?php if ($actRole === 'superadmin' && !$adminStep): ?></details><?php endif; ?>
          <?php endif; ?>
          <?php if ($isPic && !$isUnitHead && in_array($ticket['status'], ['In Progress', 'On Hold', 'Reopened'], true) && !$isMerged && $ticket['unit_head_id']): ?>
            <div class="ai-box confirm-box act-return">
              <div class="ai-title"><?= e(t('Cannot fix it?')) ?></div>
              <div class="ai-reason"><?= e(t('Return it to :name (Ketua Unit), who will pass it to a vendor or to another PIC.', ['name' => $ticket['unit_head_name']])) ?></div>
              <div class="confirm-actions">
                <form method="post" action="<?= e(url('ticket.php', ['id' => $id])) ?>" class="sendback-form">
                  <?= csrf_field() ?><input type="hidden" name="action" value="return_to_unit">
                  <input type="text" id="return-note" name="note" required minlength="5" maxlength="170" placeholder="<?= e(t('Why can it not be fixed?')) ?>" aria-label="<?= e(t('Why can it not be fixed?')) ?>">
                  <button type="submit" class="btn btn-secondary btn-sm"><?= e(t('Return to Ketua Unit')) ?></button>
                </form>
              </div>
            </div>
          <?php endif; ?>
          <?php if ($returnedNote && $ticket['status'] === 'With Unit Head' && ($isUnitHead || $canManage)): ?>
            <div class="ai-box confirm-box">
              <div class="ai-title"><?= e(t('Returned by the PIC')) ?></div>
              <div class="ai-reason"><?= e(history_note($returnedNote['note'])) ?> · <?= e(fmt_when($returnedNote['created_at'])) ?></div>
              <?php if ($isUnitHead || $isSuper): ?><div class="ai-meta"><?= e(t('Choose a vendor, or another PIC, under "Assigned to" below.')) ?></div><?php endif; ?>
            </div>
          <?php endif; ?>
          <?php if (($isUnitHead || $isSuper) && $ticket['status'] === 'Resolved' && !$isMerged): ?>
            <div class="ai-box confirm-box">
              <div class="ai-title"><?= e(t('Check the fix')) ?> <?= priority_badge($ticket['priority']) ?></div>
              <div class="ai-reason"><?= e(t('Marked resolved by :name on :when.', ['name' => $ticket['resolved_by_name'] ?? ($ticket['assigned_to_name'] ?: '—'), 'when' => fmt_datetime($ticket['resolved_at'] ?: $ticket['updated_at'])])) ?>
                <?php if ($isSuper && !$isUnitHead && $ticket['unit_head_id']): ?> <?= e(t(':name (Ketua Unit) usually checks this; check it yourself if it is urgent.', ['name' => $ticket['unit_head_name']])) ?><?php endif; ?></div>
              <?php if (!empty($ticket['fix_screenshot_path'])): ?><div class="ai-reason"><a class="link-teal" href="<?= e(url($ticket['fix_screenshot_path'])) ?>" target="_blank" rel="noopener">&#128247; <?= e(t('View the screenshot of the fix')) ?></a></div><?php endif; ?>
              <div class="ai-reason"><?= e(t('Finishing closes the ticket and e-mails :name automatically. You can also call them afterwards.', ['name' => $ticket['submitted_by_name']])) ?></div>
              <div class="confirm-actions">
                <form method="post" action="<?= e(url('ticket.php', ['id' => $id])) ?>" class="inline-form">
                  <?= csrf_field() ?><input type="hidden" name="action" value="finalise">
                  <button type="submit" class="btn btn-primary btn-sm"><?= e(t('Checked — finish and inform the submitter')) ?></button>
                </form>
                <form method="post" action="<?= e(url('ticket.php', ['id' => $id])) ?>" class="sendback-form">
                  <?= csrf_field() ?><input type="hidden" name="action" value="send_back">
                  <input type="text" name="note" required minlength="5" placeholder="<?= e(t('What still needs doing?')) ?>" aria-label="<?= e(t('What still needs doing?')) ?>">
                  <button type="submit" class="btn btn-secondary btn-sm"><?= e(t('Send back')) ?></button>
                </form>
              </div>
            </div>
          <?php elseif (($isSuper || $isUnitHead) && $ticket['status'] === 'Verified' && !$isMerged): ?>
            <div class="ai-box confirm-box">
              <div class="ai-title"><?= e(t('Finish the ticket')) ?> <?= priority_badge($ticket['priority']) ?></div>
              <div class="ai-reason"><?= e(t('Checked by :name on :when.', ['name' => $ticket['verified_by_name'] ?: '—', 'when' => fmt_datetime($ticket['verified_at'] ?: $ticket['updated_at'])])) ?></div>
              <div class="ai-reason"><?= e(t('Submitter: :name', ['name' => $ticket['submitted_by_name']])) ?> · <?= e($ticket['submitted_by_email']) ?> · <?= !empty($ticket['submitted_by_phone']) ? e($ticket['submitted_by_phone']) : e(t('no phone number on record')) ?></div>
              <div class="confirm-actions">
                <form method="post" action="<?= e(url('ticket.php', ['id' => $id])) ?>" class="inline-form">
                  <?= csrf_field() ?><input type="hidden" name="action" value="confirm_close">
                  <button type="submit" class="btn btn-primary btn-sm"><?= e(t('Finish and inform the submitter')) ?></button>
                </form>
                <form method="post" action="<?= e(url('ticket.php', ['id' => $id])) ?>" class="sendback-form">
                  <?= csrf_field() ?><input type="hidden" name="action" value="send_back">
                  <input type="text" name="note" required minlength="5" placeholder="<?= e(t('What still needs doing?')) ?>" aria-label="<?= e(t('What still needs doing?')) ?>">
                  <button type="submit" class="btn btn-secondary btn-sm"><?= e(t('Send back')) ?></button>
                </form>
              </div>
            </div>
          <?php elseif ($ticket['status'] === 'Closed' && !$isMerged && ($canManage || $isUnitHead)): ?>
            <div class="ai-box confirm-box">
              <div class="ai-title"><?= e(t('Ticket finished. Tell :name that it is done:', ['name' => $ticket['submitted_by_name']])) ?></div>
              <div class="confirm-actions"><a class="btn btn-primary btn-sm" href="<?= e(mailto_submitter($ticket)) ?>"<?= compose_mail_attrs() ?>>&#9993; <?= e(t('E-mail :name', ['name' => $ticket['submitted_by_name']])) ?></a> <span class="muted" style="font-size:12.5px;"><?= e($ticket['submitted_by_email']) ?></span>
                <?php if (!empty($ticket['submitted_by_phone'])): ?><a class="btn btn-secondary btn-sm" href="<?= e(tel_link($ticket['submitted_by_phone'])) ?>">&#9742; <?= e(t('Call :name', ['name' => explode(' ', $ticket['submitted_by_name'])[0]])) ?></a> <span class="muted" style="font-size:12.5px;"><?= e($ticket['submitted_by_phone']) ?></span>
                <?php else: ?><span class="muted" style="font-size:12.5px;"><?= e(t('No phone number on record; ask them to add it in their profile.')) ?></span><?php endif; ?></div>
            </div>
          <?php elseif (($canManage || $isPic) && !$isUnitHead && !$isSuper && $ticket['status'] === 'Resolved' && !$isMerged): ?>
            <div class="ai-box muted-box"><div class="ai-reason"><?= e($ticket['unit_head_id'] ? t('Waiting for :name (Ketua Unit) to check the fix.', ['name' => $ticket['unit_head_name']]) : t('Resolved — waiting for the Ketua Unit to check it.')) ?></div></div>
          <?php elseif (($canManage || $isPic) && !$isSuper && !$isUnitHead && $ticket['status'] === 'Verified' && !$isMerged): ?>
            <div class="ai-box muted-box"><div class="ai-reason"><?= e(t('Checked by :name on :when.', ['name' => $ticket['verified_by_name'] ?: '—', 'when' => fmt_datetime($ticket['verified_at'] ?: $ticket['updated_at'])])) ?> <?= e(t('Waiting for the Ketua Bahagian to finish it.')) ?></div></div>
          <?php endif; ?>

          <?php $actFold = in_array($actRole, ['admin', 'superadmin'], true); ?>
          <?php if ($actFold): ?><details class="act-more" <?= $ticket['status'] === 'On Hold' ? 'open' : '' ?>><summary><?= e($actRole === 'admin' ? t('Other actions: priority, on hold, notes') : t('Step in: change the priority, status or who handles it')) ?></summary><?php endif; ?>
          <form method="post" action="<?= e(url('ticket.php', ['id' => $id])) ?>" class="act-form" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="manage">
            <div class="form-grid">
              <div class="field f-priority">
                <label for="m-priority"><?= e(t('Priority')) ?></label>
                <select id="m-priority" name="priority">
                  <?php foreach (TICKET_PRIORITIES as $p): ?><option value="<?= e($p) ?>" <?= $formPriority === $p ? 'selected' : '' ?>><?= e(t($p)) ?></option><?php endforeach; ?>
                </select>
                <div class="helptext"><?= e(t('Set automatically at submission; change it after reading the problem. Passing the ticket to a vendor makes it High.')) ?></div>
              </div>
              <div class="field f-status">
                <label for="m-status"><?= e(t('Status')) ?></label>
                <select id="m-status" name="status">
                  <?php foreach (TICKET_STATUSES as $s): ?>
                    <?php if (!in_array($s, $allowedStatuses, true) && $ticket['status'] !== $s) continue; ?>
                    <option value="<?= e($s) ?>" <?= $ticket['status'] === $s ? 'selected' : '' ?>><?= e(t($s)) ?></option>
                  <?php endforeach; ?>
                </select>
                <?php if (!$isSuper): ?><div class="helptext"><?= e($isPic ? t('Work it to Resolved; your Ketua Unit then checks it, finishes it and tells the submitter. If you cannot fix it, return it to the Ketua Unit below.') : ($isUnitHead ? t('Pick a PIC to start work, or set With Vendor if the fix needs the vendor. When it comes back Resolved, check it here.') : t('Refer it to a Ketua Unit above. Priority and On Hold are yours to set.'))) ?></div><?php endif; ?>
                <div id="hold-reason-field" <?= $ticket['status'] === 'On Hold' ? '' : 'hidden' ?> style="margin-top:8px;">
                  <input type="text" name="hold_reason" maxlength="255" value="<?= e($ticket['hold_reason']) ?>" placeholder="<?= e(t('Waiting for… (vendor, parts, the user)')) ?>" aria-label="<?= e(t('Reason for hold')) ?>">
                  <div class="helptext"><?= e(t('While on hold the SLA clock is paused and the ticket does not count as overdue.')) ?></div>
                </div>
                <?php $defaultVendor = (int) ($ticket['vendor_id'] ?? 0);
                      if (!$defaultVendor) { foreach (systems() as $sysRow) { if ($sysRow['name'] === $ticket['system']) { $defaultVendor = (int) ($sysRow['vendor_id'] ?? 0); } } } ?>
                <div id="vendor-fields" <?= $ticket['status'] === 'With Vendor' ? '' : 'hidden' ?> style="margin-top:8px;">
                  <select name="vendor_id" aria-label="<?= e(t('Vendor')) ?>" style="margin-bottom:6px;" <?= $canAssign ? 'hidden' : '' ?>>
                    <option value="0"><?= e(t('Choose the vendor...')) ?></option>
                    <?php foreach (vendors(true) as $v): ?>
                      <option value="<?= (int) $v['id'] ?>" <?= $defaultVendor === (int) $v['id'] ? 'selected' : '' ?>><?= e($v['name']) ?><?= $v['contact_name'] ? ' — ' . e($v['contact_name']) : '' ?></option>
                    <?php endforeach; ?>
                  </select>
                  <div style="display:flex; gap:8px;">
                    <input type="text" name="vendor_ref" maxlength="80" value="<?= e((string) $ticket['vendor_ref']) ?>" placeholder="<?= e(t("Vendor's reference no.")) ?>" aria-label="<?= e(t("Vendor's reference no.")) ?>">
                    <input type="date" name="vendor_expected" value="<?= e((string) $ticket['vendor_expected']) ?>" aria-label="<?= e(t('Expected back')) ?>" title="<?= e(t('Expected back')) ?>">
                  </div>
                  <div class="helptext"><?= e(t('While with the vendor the SLA clock is paused. The submitter is told who has it and when it is expected back.')) ?></div>
                </div>
              </div>
              <?php if ($canAssign): ?>
              <?php $vendorSelected = $vendorHandler;
                    $picSelected    = $vendorSelected ? 0 : (int) $ticket['assigned_to']; ?>
              <fieldset class="field span2 assign" id="m-assignee" data-default-vendor="<?= (int) $defaultVendor ?>">
                <legend><?= e(t('Assigned to')) ?></legend>
                <?php $kind = $vendorSelected ? 'vendor' : ($picSelected ? 'pic' : ''); ?>
                <div class="assign-kind" role="radiogroup" aria-label="<?= e(t('Internal or vendor?')) ?>">
                  <span class="assign-kind-q"><?= e(t('Step 1')) ?> · <?= e(t('Internal or vendor?')) ?></span>
                  <label class="kind-option"><input type="radio" name="assign_kind" id="kind-pic" value="pic" <?= $kind === 'pic' ? 'checked' : '' ?>><span><?= e(t('Internal problem')) ?><small><?= e(t('a PIC fixes it')) ?></small></span></label>
                  <label class="kind-option vendor"><input type="radio" name="assign_kind" id="kind-vendor" value="vendor" <?= $kind === 'vendor' ? 'checked' : '' ?>><span><?= e(t('Vendor problem')) ?><small><?= e(t('an outside company fixes it')) ?></small></span></label>
                </div>
                <div class="assign-grid">
                  <div class="assign-card">
                    <div class="assign-head">
                      <span class="assign-icon" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="8" r="3.4" stroke="currentColor" stroke-width="1.7"/><path d="M5 19.5c1.2-3.4 3.7-5.1 7-5.1s5.8 1.7 7 5.1" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg></span>
                      <div><div class="assign-title"><?= e(t('PIC (internal)')) ?></div><div class="assign-sub"><?= e(t('Fixed by the IT team.')) ?></div></div>
                    </div>
                    <div class="assign-pick">
                      <select name="assign_pic" id="assign-pic" class="pick-native" aria-hidden="true" tabindex="-1">
                        <option value="0" <?= !$picSelected ? 'selected' : '' ?>><?= e(t('Choose a PIC...')) ?></option>
                        <?php foreach ($staff as $sRow): ?><option value="<?= (int) $sRow['id'] ?>" <?= $picSelected === (int) $sRow['id'] ? 'selected' : '' ?>><?= e($sRow['name']) ?></option><?php endforeach; ?>
                      </select>
                      <?php $subOf = fn(array $r): string => tn((int) $r['open_count'], ':n open', ':n open') . ($r['role'] !== 'pic' ? ' · ' . role_label($r['role']) : '');
                            // Every PIC may take any internal or vendor system: the PICs come first, freest at the top; the Ketua Unit and the Ketua Bahagian follow.
                            $handlers = array_filter($staff, fn($r) => $r['role'] === 'pic'); $others = array_filter($staff, fn($r) => $r['role'] !== 'pic');
                            $picRow = null; foreach ($staff as $sRow) { if ((int) $sRow['id'] === $picSelected) { $picRow = $sRow; } } ?>
                      <div class="pick" data-for="assign-pic">
                        <button type="button" class="pick-btn" aria-haspopup="listbox" aria-expanded="false">
                          <span class="pick-label <?= $picRow ? '' : 'placeholder' ?>"><?= e($picRow ? $picRow['name'] : t('Choose a PIC...')) ?></span>
                          <?php if ($picRow): ?><span class="pick-sub"><?= e($subOf($picRow)) ?></span><?php endif; ?>
                          <svg class="pick-chev" width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M6 9l6 6 6-6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </button>
                        <div class="pick-menu" role="listbox" hidden>
                          <button type="button" class="pick-opt none <?= !$picSelected ? 'selected' : '' ?>" data-value="0" data-label="<?= e(t('Choose a PIC...')) ?>" role="option"><span class="po-name"><?= e(t('Not yet assigned')) ?></span></button>
                          <?php if ($handlers): ?><div class="pick-group"><?= e(t('PICs, freest first')) ?></div>
                          <?php foreach ($handlers as $sRow): ?>
                          <button type="button" class="pick-opt <?= $picSelected === (int) $sRow['id'] ? 'selected' : '' ?>" data-value="<?= (int) $sRow['id'] ?>" data-label="<?= e($sRow['name']) ?>" data-sub="<?= e($subOf($sRow)) ?>" role="option">
                            <span class="po-avatar"><?= e(initials($sRow['name'])) ?></span><span class="po-main"><span class="po-name"><?= e($sRow['name']) ?></span><span class="po-sub"><?= e($subOf($sRow)) ?></span></span><?php if (!empty($sRow['handles'])): ?><span class="ao-tag"><?= e(t('Looks after this system')) ?></span><?php endif; ?>
                          </button>
                          <?php endforeach; endif; ?>
                          <?php if ($others): ?><div class="pick-group"><?= e(t('Ketua Unit and Ketua Bahagian')) ?></div>
                          <?php foreach ($others as $sRow): ?>
                          <button type="button" class="pick-opt <?= $picSelected === (int) $sRow['id'] ? 'selected' : '' ?>" data-value="<?= (int) $sRow['id'] ?>" data-label="<?= e($sRow['name']) ?>" data-sub="<?= e($subOf($sRow)) ?>" role="option">
                            <span class="po-avatar"><?= e(initials($sRow['name'])) ?></span><span class="po-main"><span class="po-name"><?= e($sRow['name']) ?></span><span class="po-sub"><?= e($subOf($sRow)) ?></span></span>
                          </button>
                          <?php endforeach; endif; ?>
                        </div>
                      </div>
                      <div class="helptext"><?= e(t('Any PIC can take any system; the freest are listed first, each with the tickets they still have open. A Ketua Unit or the Ketua Bahagian can take a ticket too.')) ?></div>
                    </div>
                    <?php if (!$staff): ?><div class="assign-empty"><?= e(t('No active PIC.')) ?></div><?php endif; ?>
                  </div>
                  <div class="assign-card vendor">
                    <div class="assign-head">
                      <span class="assign-icon" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M4 20V8l8-4 8 4v12" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><path d="M9 20v-6h6v6M9 10h.01M15 10h.01" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
                      <div><div class="assign-title"><?= e(t('Vendor (external)')) ?></div><div class="assign-sub"><?= e(t('Passed to an outside company. Priority becomes High.')) ?></div></div>
                    </div>
                    <div class="assign-pick">
                      <?php $vSel = $vendorSelected ?: (int) $defaultVendor; $vendorRows = vendors(true); $vRow = null; foreach ($vendorRows as $v) { if ((int) $v['id'] === $vSel) { $vRow = $v; } } ?>
                      <select name="assign_vendor" id="assign-vendor" class="pick-native" aria-hidden="true" tabindex="-1">
                        <?php foreach ($vendorRows as $v): ?><option value="<?= (int) $v['id'] ?>" <?= $vSel === (int) $v['id'] ? 'selected' : '' ?>><?= e($v['name']) ?></option><?php endforeach; ?>
                      </select>
                      <div class="pick vendor" data-for="assign-vendor">
                        <button type="button" class="pick-btn" aria-haspopup="listbox" aria-expanded="false">
                          <span class="pick-label"><?= e($vRow ? $vRow['name'] : t('Choose the vendor...')) ?></span>
                          <?php if ($vRow && $vRow['contact_name']): ?><span class="pick-sub"><?= e($vRow['contact_name']) ?></span><?php endif; ?>
                          <svg class="pick-chev" width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M6 9l6 6 6-6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </button>
                        <div class="pick-menu" role="listbox" hidden>
                          <?php foreach ($vendorRows as $v): ?>
                          <button type="button" class="pick-opt <?= $vSel === (int) $v['id'] ? 'selected' : '' ?>" data-value="<?= (int) $v['id'] ?>" data-label="<?= e($v['name']) ?>" data-sub="<?= e((string) $v['contact_name']) ?>" role="option">
                            <span class="po-avatar"><?= e(initials($v['name'])) ?></span><span class="po-main"><span class="po-name"><?= e($v['name']) ?></span><?php if ($v['contact_name']): ?><span class="po-sub"><?= e($v['contact_name']) ?></span><?php endif; ?></span>
                            <?php if ((int) $v['id'] === (int) $defaultVendor): ?><span class="ao-tag"><?= e(t('Vendor for this system')) ?></span><?php endif; ?>
                          </button>
                          <?php endforeach; ?>
                        </div>
                      </div>
                      <div class="helptext"><?= e(t("The system's own vendor is chosen for you; change it if another company should take this one.")) ?></div>
                    </div>
                  </div>
                </div>
              </fieldset>
              <?php else: ?>
              <div class="field f-assigned"><label><?= e(t('Assigned to')) ?></label><p class="static"><?= e($ticket['assigned_to_name'] ?: t('Not yet assigned')) ?><?= $isPic ? ' <span class="muted">(' . e(t('you')) . ')</span>' : '' ?></p></div>
              <?php endif; ?>
              <div class="field span2 f-notes">
                <label for="m-resolution"><?= e($isPic ? t('Resolution notes') : t('Notes')) ?></label>
                <textarea id="m-resolution" name="resolution" placeholder="<?= e($actRole === 'pic' ? t('What was done to resolve this?') : t('Optional: a note or instruction for whoever fixes it.')) ?>"><?= e($ticket['resolution']) ?></textarea>
                <?php if ($actRole !== 'pic'): ?><div class="helptext"><?= e(t('When the PIC or vendor has fixed it, what they did appears here for you to read.')) ?></div><?php endif; ?>
              </div>
              <?php if ($actRole === 'pic'): ?>
              <div class="field span2 f-proof">
                <label><?= e(t('Screenshot of the fix (optional)')) ?></label>
                <div class="dropzone compact" id="dropzone-fix" data-l10n-pasted="<?= e(t('Screenshot pasted from clipboard')) ?>">
                  <input type="file" name="fix_screenshot" accept="image/png,image/jpeg,image/webp">
                  <strong><?= e(t('Choose an image')) ?></strong> <?= e(t('or press Ctrl+V to paste. It shows the Ketua Unit that the problem is fixed.')) ?>
                  <span class="file-name"></span>
                </div>
                <?php if (!empty($ticket['fix_screenshot_path'])): ?><div class="helptext"><a class="link-teal" href="<?= e(url($ticket['fix_screenshot_path'])) ?>" target="_blank" rel="noopener"><?= e(t('View the screenshot already attached')) ?></a> · <?= e(t('choosing a new one replaces it')) ?></div><?php endif; ?>
              </div>
              <?php endif; ?>
            </div>
            <div class="form-actions">
              <button type="submit" class="btn btn-primary" id="m-send"
                      data-label-default="<?= e(t('Send')) ?>" data-label-pic="<?= e(t('Send to PIC')) ?>" data-label-vendor="<?= e(t('Send to vendor')) ?>"
                      data-label-resolved="<?= e($actRole === 'pic' ? t('Send to Ketua Unit') : t('Save')) ?>" data-label-hold="<?= e(t('Put on hold')) ?>" data-label-save="<?= e(t('Save')) ?>"><?= e(t('Send')) ?></button>
              <a class="btn btn-secondary" href="<?= e($backHref) ?>"><?= e(t('Back')) ?></a>
            </div>
          </form>
          <?php if ($actFold): ?></details><?php endif; ?>
        <?php else: ?>
          <div class="kv-row"><span class="k"><?= e(t('Priority')) ?></span><span class="v"><?= priority_badge($ticket['priority']) ?></span></div>
          <div class="kv-row"><span class="k"><?= e(t('Assigned to')) ?></span><span class="v"><?= e($ticket['assigned_to_name'] ?: t('Not yet assigned')) ?></span></div>
          <div class="field" style="margin-top:14px;"><label><?= e(($isPic || $isVendor) ? t('Resolution notes') : t('Notes')) ?></label><p class="static pre"><?= e($ticket['resolution'] ?: (($isPic || $isVendor) ? t('No resolution notes yet.') : t('No notes yet.'))) ?></p></div>
        <?php endif; ?>
      </div>
    </div>

    <?php if ($isVendor): ?>
    <div class="panel" style="border-color:#D9CCEF;">
      <div class="panel-head"><h3><?= e(t('Your update')) ?></h3><?= status_badge($ticket['status']) ?></div>
      <div class="panel-body pad">
        <?php if ($ticket['status'] === 'With Vendor'): ?>
          <form method="post" action="<?= e(url('ticket.php', ['id' => $id])) ?>" class="form-grid">
            <?= csrf_field() ?><input type="hidden" name="action" value="vendor_update">
            <div class="field"><label for="v-ref"><?= e(t('Your reference no.')) ?></label><input id="v-ref" name="vendor_ref" type="text" maxlength="80" value="<?= e((string) $ticket['vendor_ref']) ?>"></div>
            <div class="field"><label for="v-exp"><?= e(t('Expected fix date')) ?></label><input id="v-exp" name="vendor_expected" type="date" value="<?= e((string) $ticket['vendor_expected']) ?>"></div>
            <div class="field span2" style="margin:0;"><button type="submit" class="btn btn-secondary btn-sm"><?= e(t('Save details')) ?></button></div>
          </form>
          <hr style="border:0; border-top:1px solid var(--line); margin:16px 0;">
          <form method="post" action="<?= e(url('ticket.php', ['id' => $id])) ?>" data-confirm="<?= e(t('Send :ticket back to the IT team as fixed?', ['ticket' => ticket_no($ticket)])) ?>">
            <?= csrf_field() ?><input type="hidden" name="action" value="vendor_return">
            <div class="field"><label for="v-note"><?= e(t('What was done')) ?></label><textarea id="v-note" name="note" rows="3" required minlength="3" placeholder="<?= e(t('e.g. Patched in build 4.2.1 and verified on the counter PC.')) ?>"></textarea></div>
            <div class="form-actions" style="margin:0; padding:0; border:0;"><button type="submit" class="btn btn-primary"><?= e(t('Fixed — send back to IT')) ?></button></div>
          </form>
        <?php else: ?>
          <p class="static muted"><?= e(t('This ticket is no longer with you. You can still read it and leave a note for the IT team below.')) ?></p>
        <?php endif; ?>
      </div>
    </div>
    <?php endif; ?>
        <?php $comments = ticket_comments($id, $user['role']); ?>
    <div class="panel" id="comments">
      <div class="panel-head"><h3><?= e(t('Comments')) ?><?php if ($comments): ?> <span class="badge badge-progress"><?= count($comments) ?></span><?php endif; ?></h3></div>
      <div class="panel-body pad">
        <?php if (!$comments): ?>
          <p class="static muted" style="margin-bottom:14px;"><?= e($canUpdate ? t('No comments yet. Ask the submitter a question or leave an update here; they are notified by bell and e-mail.') : ($isVendor ? t('No notes yet. Leave a note for the IT team here.') : t('No comments yet. Ask a question or add details here; your IT team is notified.'))) ?></p>
        <?php else: ?>
          <div class="comment-list">
            <?php foreach ($comments as $c): $mineC = (int) $c['user_id'] === (int) $user['id']; $adminC = is_it_role($c['author_role']); $vendorC = $c['author_role'] === 'vendor'; ?>
              <div class="comment<?= $adminC ? ' from-it' : '' ?><?= $vendorC ? ' from-vendor' : '' ?><?= $c['audience'] === 'it' ? ' internal' : '' ?><?= $c['audience'] === 'vendor' ? ' vendor-channel' : '' ?>">
                <div class="comment-head">
                  <span class="avatar sm"><?= e(initials($c['author_name'])) ?></span>
                  <strong><?= e($mineC ? t('You') : $c['author_name']) ?></strong>
                  <span class="muted"><?= e($vendorC ? t('Vendor') : ($c['author_role'] === 'pic' ? t('PIC') : ($c['author_role'] === 'ketua_unit' ? t('Ketua Unit') : ($adminC ? t('IT team') : t('Submitter'))))) ?> · <?= e(notification_when($c['created_at'])) ?></span>
                  <?php if ($c['audience'] === 'it'): ?><span class="badge badge-hold"><?= e(t('Internal note')) ?></span><?php elseif ($c['audience'] === 'vendor'): ?><span class="badge badge-vendor"><?= e(t('IT + vendor')) ?></span><?php endif; ?>
                </div>
                <div class="comment-body"><?= nl2br(e($c['body'])) ?></div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
        <?php if (!$isMerged): ?>
        <form method="post" action="<?= e(url('ticket.php', ['id' => $id])) ?>" class="comment-form">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="comment">
          <div class="field" style="margin-bottom:10px;">
            <label for="c-body" class="sr-only"><?= e(t('Write a comment')) ?></label>
            <textarea id="c-body" name="body" rows="3" required minlength="2" maxlength="<?= COMMENT_MAX_LENGTH ?>" placeholder="<?= e($canUpdate ? t('Reply to the submitter or note what you found…') : ($isVendor ? t('Note for the IT team…') : t('Ask a question or add more details…'))) ?>"></textarea>
          </div>
          <div class="form-actions" style="margin:0; padding:0; border:0; align-items:center;">
            <button type="submit" class="btn btn-primary btn-sm"><?= e(t('Post comment')) ?></button>
            <?php if ($canUpdate): ?>
              <select name="audience" aria-label="<?= e(t('Visible to')) ?>" style="width:auto; font-size:13px; padding:6px 10px;">
                <option value="all"><?= e(t('Visible to everyone')) ?></option>
                <option value="it"><?= e(t('IT only (internal note)')) ?></option>
                <?php if ($ticket['vendor_id']): ?><option value="vendor"><?= e(t('IT and the vendor')) ?></option><?php endif; ?>
              </select>
            <?php elseif ($isVendor): ?><span class="muted" style="font-size:12.5px;"><?= e(t('Seen by the IT team, not the submitter.')) ?></span><?php endif; ?>
          </div>
        </form>
        <?php endif; ?>
      </div>
    </div>

<?php if ($canManage && !$isMerged): ?>
    <div class="panel" id="merge">
      <div class="panel-head"><h3><?= e(t('Duplicate of another ticket?')) ?></h3><?php if ($duplicates): ?><span class="badge badge-medium"><?= e(tn(count($duplicates), ':n possible match', ':n possible matches')) ?></span><?php endif; ?></div>
      <div class="panel-body pad">
        <?php if ($duplicates): ?>
          <p class="static" style="margin-bottom:10px;"><?= e(t('Open tickets in this department that share wording with this one:')) ?></p>
          <div class="timeline" style="margin-bottom:14px;">
            <?php foreach ($duplicates as $d): ?>
              <div class="timeline-item dup-row">
                <div>
                  <div class="note"><a class="link-teal" href="<?= e(url('ticket.php', ['id' => $d['id']])) ?>"><?= e(ticket_no($d)) ?></a> · <?= e(ticket_module_label($d)) ?> <?= status_badge($d['status']) ?></div>
                  <div class="meta"><?= e($d['submitted_by_name']) ?> · <?= e(fmt_date($d['created_at'])) ?> · <?= e(t('shared words')) ?>: <?= e(implode(', ', $d['shared'])) ?></div>
                </div>
                <form method="post" action="<?= e(url('ticket.php', ['id' => $id])) ?>" data-confirm="<?= e(t('Close :ticket as a duplicate and merge it into :target? Its submitter will be told and will follow :target.', ['ticket' => ticket_no($ticket), 'target' => ticket_no($d)])) ?>">
                  <?= csrf_field() ?><input type="hidden" name="action" value="merge"><input type="hidden" name="target" value="<?= e(ticket_no($d)) ?>">
                  <button type="submit" class="btn btn-secondary btn-sm"><?= e(t('Merge into :target', ['target' => ticket_no($d)])) ?></button>
                </form>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
        <form method="post" action="<?= e(url('ticket.php', ['id' => $id])) ?>" class="toolbar" style="margin:0;" data-confirm="<?= e(t('Close :ticket as a duplicate and merge it into the ticket you typed? Its submitter will be told and will follow that ticket.', ['ticket' => ticket_no($ticket)])) ?>">
          <?= csrf_field() ?><input type="hidden" name="action" value="merge">
          <input type="search" name="target" required placeholder="<?= e(t('Original ticket number, e.g. :example', ['example' => department_code_example($ticket)])) ?>" aria-label="<?= e(t('Original ticket number')) ?>" style="text-transform:uppercase;">
          <button type="submit" class="btn btn-secondary btn-sm"><?= e(t('Merge this ticket into it')) ?></button>
        </form>
        <div class="helptext"><?= e(t('Merging closes this ticket, links it to the original, and keeps its submitter informed through the original.')) ?></div>
      </div>
    </div>
    <?php endif; ?>

    <?php if ($reopenable && !$isMerged): ?>
    <div class="panel">
      <div class="panel-head"><h3><?= e(t('Problem not fixed?')) ?></h3></div>
      <div class="panel-body pad">
        <p class="static" style="margin-bottom:14px;"><?= e(t('You can reopen this ticket within :n days of it being resolved. It goes straight back to your IT team with the same history.', ['n' => REOPEN_WINDOW_DAYS])) ?></p>
        <form method="post" action="<?= e(url('ticket.php', ['id' => $id])) ?>" data-confirm="<?= e(t('Reopen :ticket? Your IT team will be notified.', ['ticket' => ticket_no($ticket)])) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="reopen">
          <div class="field">
            <label for="r-reason"><?= e(t('What is still wrong?')) ?></label>
            <textarea id="r-reason" name="reason" required minlength="5" placeholder="<?= e(t('e.g. The error came back this morning after the fix.')) ?>"></textarea>
          </div>
          <div class="form-actions"><button type="submit" class="btn btn-secondary"><?= e(t('Reopen ticket')) ?></button></div>
        </form>
      </div>
    </div>
    <?php elseif ($user['role'] === 'user' && in_array($ticket['status'], ['Resolved', 'Verified', 'Closed'], true)): ?>
      <p class="muted" style="font-size:12.5px;"><?= e(t('This ticket was closed more than :n days ago and can no longer be reopened. Please submit a new ticket if the problem returns.', ['n' => REOPEN_WINDOW_DAYS])) ?></p>
    <?php endif; ?>
  </div>

  <aside class="ticket-side">
    <?php if ($canUpdate || $canManage): /* IT staff: the full timeline, every change with who and when */ ?>
    <div class="panel">
      <div class="panel-head"><h3><?= e(t('Timeline')) ?></h3><span class="muted" style="font-size:12px;"><?= e(tn(count($history), ':n entry', ':n entries')) ?></span></div>
      <div class="panel-body pad">
        <?php
        // Colour and icon for each kind of entry, so the timeline reads at a glance.
        $kindOf = function (string $note): string {
            if (str_starts_with($note, 'Ticket submitted')) return 'new';
            if (str_starts_with($note, 'Status changed to Closed') || str_starts_with($note, 'Closure confirmed') || str_starts_with($note, 'Checked and finished') || str_starts_with($note, 'Closed automatically')) return 'done';
            if (str_starts_with($note, 'Verified by') || str_starts_with($note, 'Status changed to Verified')) return 'check';
            if (str_starts_with($note, 'Status changed to Resolved') || str_starts_with($note, 'Returned from vendor') || str_starts_with($note, 'Resolution notes')) return 'fixed';
            if (str_starts_with($note, 'Sent to vendor') || str_starts_with($note, 'Status changed to With Vendor') || str_starts_with($note, 'Vendor details')) return 'vendor';
            if (str_starts_with($note, 'Returned to unit head') || str_starts_with($note, 'Sent back by') || str_starts_with($note, 'Ticket reopened') || str_starts_with($note, 'Status changed to Reopened')) return 'back';
            if (str_starts_with($note, 'Put on hold') || str_starts_with($note, 'Status changed to On Hold')) return 'hold';
            if (str_starts_with($note, 'Priority')) return 'priority';
            return 'step';   // referred, assigned, in progress, other status changes
        };
        $lastDay = '';
        ?>
        <ol class="tl">
          <?php foreach ($history as $hrow): $day = substr($hrow['created_at'], 0, 10); $kind = $kindOf($hrow['note']); ?>
          <?php if ($day !== $lastDay): $lastDay = $day; ?>
          <li class="tl-day"><?= e($longDate($day)) ?></li>
          <?php endif; ?>
          <li class="tl-item <?= $kind ?>">
            <span class="tl-dot" aria-hidden="true"></span>
            <div class="tl-body">
              <div class="tl-note"><?= e(history_note($hrow['note'])) ?></div>
              <div class="tl-meta"><span class="tl-who"><?= e($hrow['actor_name'] === 'System' ? t('System') : $hrow['actor_name']) ?></span><span class="tl-time"><?= e(date('H:i', strtotime($hrow['created_at']))) ?></span></div>
            </div>
          </li>
          <?php endforeach; ?>
        </ol>
      </div>
    </div>
    <?php else: /* submitter and vendor: the short journey */ ?>
    <div class="panel trk-panel vertical">
      <div class="panel-head"><h3><?= e(t('Ticket journey')) ?></h3></div>
      <div class="panel-body pad"><?= render_ticket_journey($ticket, ticket_journey_times([(int) $ticket['id']])[(int) $ticket['id']] ?? []) ?></div>
    </div>
    <?php endif; ?>
  </aside>
</div>
<?php require __DIR__ . '/includes/layout/footer.php';
