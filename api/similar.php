<?php
/**
 * Live duplicate check for the submit form (JSON). Returns open tickets in the
 * caller's department that resemble the text typed so far. Only a few safe
 * fields are exposed because a submitter cannot open other people's tickets.
 */
require __DIR__ . '/../includes/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$user = current_user();
if (!$user) {
    http_response_code(401);
    echo json_encode(['error' => 'Not signed in']);
    exit;
}
$system = mb_substr(get('system'), 0, 120);
$module = mb_substr(get('module'), 0, 120);
$text   = mb_substr(get('text'), 0, 2000);
$out = [];
if (mb_strlen(trim($text)) >= 15 || ($system !== '' && $module !== '')) {
    $subject = ($system !== '' && $module !== '') ? $system . ' / ' . $module : '';
    foreach (similar_tickets((int) $user['department_id'], $subject, $system . ' ' . $module . ' ' . $text) as $t) {
        $mine = (int) $t['submitted_by'] === (int) $user['id'];
        $out[] = [
            'reference'    => ticket_no($t),
            'module'       => ticket_subject($t),
            'status'       => t($t['status']),
            'submitted_by' => $mine ? t('you') : $t['submitted_by_name'],
            'date'         => fmt_date($t['created_at']),
            'shared'       => $t['shared'],
            'url'          => $mine ? url('ticket.php', ['id' => $t['id']]) : null,
        ];
    }
}
echo json_encode(['matches' => $out], JSON_UNESCAPED_UNICODE);
