<?php
/**
 * Server-side CSV export for lists a role manages.
 *   export.php?type=tickets&q=&status=   (Admin: own department · Super Admin: all)
 *   export.php?type=audit&q=             (Super Admin only)
 */
require __DIR__ . '/includes/bootstrap.php';
$user = require_login();
$type = get('type');

if ($type === 'tickets') {
    if (!in_array($user['role'], ['admin', 'superadmin'], true)) {
        flash('error', t('You do not have access to that export.'));
        redirect('dashboard.php');
    }
    $rows = filtered_manage_tickets($user, get('q'), get('status'), in_array(get('view'), ['assigned', 'unassigned'], true) ? get('view') : '');
    audit('Exported tickets to CSV', plural(count($rows), 'row'));
    send_csv('eticket-tickets-' . date('Ymd') . '.csv', [
        t('Ticket')       => fn($t) => ticket_no($t),
        t('System')       => fn($t) => $t['system'],
        t('Module')       => fn($t) => $t['module'],
        t('Sub-module')       => fn($t) => $t['submodule'] ?? '',
        t('Priority')     => fn($t) => $t['priority'] ? t($t['priority']) : t('Needs triage'),
        t('Status')       => fn($t) => t($t['status']),
        t('Submitted by') => fn($t) => $t['submitted_by_name'],
        t('Department')   => fn($t) => $t['department_name'],
        t('Assigned to')  => fn($t) => $t['assigned_to_name'] ?? '',
        t('Date')         => fn($t) => fmt_datetime($t['created_at']),
        t('Overdue')      => fn($t) => is_overdue($t) ? t('Yes') : t('No'),
        t('Escalated')    => fn($t) => is_escalated($t) ? t('Yes') : t('No'),
        t('Times reopened') => fn($t) => (int) $t['reopen_count'],
        t('Vendor')       => fn($t) => $t['vendor_name'] ?? '',
        t("Vendor's reference") => fn($t) => $t['vendor_ref'] ?? '',
        t('Time with vendor (hours)') => fn($t) => $t['vendor_id'] || (int) $t['vendor_seconds'] ? round(sla_vendor_seconds($t) / 3600, 1) : '',
        t('Auto-triage') => fn($t) => $t['rule_priority'] ? t($t['rule_priority']) : t(AUTO_TRIAGE_DEFAULT),
        t('Problem description') => fn($t) => $t['description'],
        t('Resolution notes')    => fn($t) => $t['resolution'] ?? '',
    ], $rows);
}

if ($type === 'audit') {
    if (!is_super($user)) {
        flash('error', t('You do not have access to that export.'));
        redirect('dashboard.php');
    }
    $q = get('q');
    $where = '1 = 1';
    $params = [];
    if ($q !== '') {
        $like = '%' . $q . '%';
        $where = '(user_name LIKE ? OR action LIKE ? OR target LIKE ? OR department_name LIKE ?)';
        $params = [$like, $like, $like, $like];
    }
    $st = db()->prepare('SELECT * FROM audit_log WHERE ' . $where . ' ORDER BY created_at DESC, id DESC');
    $st->execute($params);
    $rows = $st->fetchAll();
    audit('Exported audit log to CSV', plural(count($rows), 'row'));
    send_csv('eticket-audit-log-' . date('Ymd') . '.csv', [
        t('Timestamp')  => fn($r) => fmt_datetime($r['created_at']),
        t('User')       => fn($r) => $r['user_name'],
        t('Action')     => fn($r) => $r['action'],
        t('Target')     => fn($r) => $r['target'],
        t('Department') => fn($r) => $r['department_name'],
        t('IP address') => fn($r) => $r['ip_address'] ?? '',
    ], $rows);
}

flash('error', t('Unknown export type.'));
redirect('dashboard.php');
