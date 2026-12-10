<?php
require __DIR__ . '/includes/bootstrap.php';

if (is_post()) {
    csrf_check();
    if ($u = current_user()) {
        audit('Signed out', '—');
    }
    logout();
    session_start();
    flash('success', 'You have been signed out.');
}
redirect('login.php');
