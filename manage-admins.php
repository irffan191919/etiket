<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_role('superadmin');
$accountRole = 'admin';
require __DIR__ . '/includes/accounts.php';
