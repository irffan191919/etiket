<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_role('admin', 'superadmin');
$accountRole = 'user';
require __DIR__ . '/includes/accounts.php';
