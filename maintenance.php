<?php
declare(strict_types=1);

/**
 * AURA ✦ — страница заглушки на время технических работ.
 * Здесь же — служебный вход: разработчик входит и видит сайт.
 * Если техработы выключены, страница просто отправляет на главную.
 */

require_once __DIR__ . '/lib/account.php';

admin_session();
acc_boot();

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $email = trim((string)($_POST['email'] ?? ''));
    $pass  = (string)($_POST['password'] ?? '');

    if ($email === '' || $pass === '') {
        $error = 'Введите почту и пароль.';
    } else {
        $attempt = acc_attempt($email, $pass);

        if (!$attempt['ok']) {
            $error = !empty($attempt['unverified'])
                ? 'Почта этого аккаунта ещё не подтверждена. Подтвердите её и попробуйте снова.'
                : (string)$attempt['error'];
        } elseif (!acc_has_admin_access($attempt['user'])) {
            // Клиент может войти в свой аккаунт, но закрытый сайт ему не покажем.
            $error = 'Это аккаунт клиента. Пока сайт на технических работах, вход доступен только разработчику.';
        } else {
            acc_login_user($attempt['user']);
            redirect(acc_safe_next((string)($_POST['next'] ?? ''), '/'));
        }
    }
}

try {
    if (!maintenance_enabled() && $error === '') {
        redirect('/');
    }
} catch (Throwable $e) {
    /* настройки недоступны — показываем заглушку */
}

maintenance_render($error);
