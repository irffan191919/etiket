<?php
/**
 * Global search (JSON). Tickets are scoped to what the role can see;
 * people are included for Admin (own department) and Super Admin (everyone).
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

$q = mb_substr(get('q'), 0, 80);
if ($q === '') {
    echo json_encode(['tickets' => [], 'people' => []]);
    exit;
}

[$scope, $params] = ticket_scope($user);
$like   = '%' . $q . '%';
$tickets = fetch_tickets(
    $scope . ' AND (t.reference LIKE ? OR t.module LIKE ? OR t.submodule LIKE ? OR u.name LIKE ? OR t.description LIKE ?)',
    array_merge($params, [$like, $like, $like, $like, $like]),
    't.created_at DESC',
    5
);
$out = ['tickets' => [], 'people' => []];
foreach ($tickets as $t) {
    $out['tickets'][] = [
        'id'           => ticket_no($t),
        'module'       => ticket_module_label($t),
        'status'       => t($t['status']),
        'submitted_by' => $t['submitted_by_name'],
        'url'          => url('ticket.php', ['id' => $t['id']]),
    ];
}

if ($user['role'] !== 'user') {
    $sql = 'SELECT u.name, u.role, d.name AS department FROM users u JOIN departments d ON d.id = u.department_id
            WHERE (u.name LIKE ? OR u.email LIKE ?)';
    $p = [$like, $like];
    if ($user['role'] === 'admin') {
        if (is_central_helpdesk()) {
            $sql .= ' AND u.role IN ("user","pic")';
        } else {
            $sql .= ' AND u.department_id = ? AND u.role IN ("user","pic")';
            $p[] = (int) $user['department_id'];
        }
    } elseif (is_super($user)) {
        $sql .= ' AND u.role IN ("user","pic","vendor","admin")';
    } else {
        $sql .= ' AND 1 = 0';
    }
    $sql .= ' ORDER BY u.name LIMIT 5';
    $st = db()->prepare($sql);
    $st->execute($p);
    foreach ($st as $r) {
        $out['people'][] = ['name' => $r['name'], 'role' => role_label($r['role']), 'department' => $r['department']];
    }
}

echo json_encode($out, JSON_UNESCAPED_UNICODE);
