<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/helpers.php';
require_once dirname(__DIR__) . '/lib/account.php';

admin_session();

/* Если открыт личный кабинет — выходим только из админки,
   чтобы не разлогинивать пользователя из его профиля. */
if (!empty($_SESSION['acc_uid'])) {
    unset($_SESSION['admin'], $_SESSION['admin_via_acc']);
    session_regenerate_id(true);
    acc_flash('info', 'Вы вышли из админ-панели. Профиль остаётся активным.');
    redirect('/account.php');
}

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
}
session_destroy();
redirect('/admin/login.php');