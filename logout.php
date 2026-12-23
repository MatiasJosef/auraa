<?php
declare(strict_types=1);

require_once __DIR__ . '/lib/account.php';

admin_session();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && acc_csrf_ok()) {
    acc_logout_user();
    redirect('/login.php');
}

redirect(acc_is_user() ? '/account.php' : '/');