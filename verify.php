<?php
declare(strict_types=1);

require_once __DIR__ . '/lib/account.php';
require_once __DIR__ . '/lib/account_ui.php';

acc_boot();

if (acc_user()) {
    redirect('/account.php');
}

$email  = mb_strtolower(trim((string)($_POST['email'] ?? $_GET['email'] ?? '')), 'UTF-8');
$errors = [];
$ip     = acc_client_ip();

if (isset($_GET['token']) && $_GET['token'] !== '') {
    $st = db()->prepare('SELECT * FROM account_users WHERE verify_token = ? AND email_verified = 0 LIMIT 1');
    $st->execute([(string)$_GET['token']]);
    $u = $st->fetch();
    if ($u && strtotime((string)$u['verify_sent_at']) > time() - 1800) {
        acc_mark_verified((int)$u['id']);
        acc_login_user($u);
        acc_flash('ok', 'Почта подтверждена. Добро пожаловать в aura•sites ✦');
        redirect('/account.php');
    }
    acc_flash('err', 'Ссылка устарела или уже использована. Запросите новый код.');
    redirect($u ? '/verify.php?email=' . urlencode((string)$u['email']) : '/login.php');
}

$user = $email !== '' ? acc_user_by_email($email) : null;
if (!$user) {
    acc_flash('err', 'Аккаунт с такой почтой не найден.');
    redirect('/register.php');
}
if ((int)($user['email_verified'] ?? 1) === 1) {
    acc_flash('info', 'Почта уже подтверждена — просто войдите.');
    redirect('/login.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!acc_csrf_ok()) {
        $errors[] = 'Сессия устарела. Обновите страницу и попробуйте снова.';
    } elseif ((string)($_POST['action'] ?? '') === 'resend') {
        [$ok, $err] = acc_send_verify($user);
        if ($ok) {
            acc_flash('ok', 'Новый код отправлен на ' . $email . '. Проверьте и папку «Спам».');
            redirect('/verify.php?email=' . urlencode($email));
        }
        $errors[] = $err;
    } else {
        $code = preg_replace('/\D/', '', (string)($_POST['code'] ?? ''));
        if (acc_count_events('verify_try', $ip, 15) >= 12) {
            $errors[] = 'Слишком много попыток. Подождите 15 минут или запросите новый код.';
        } else {
            acc_event('verify_try', (int)$user['id'], $email);
            $sent = strtotime((string)($user['verify_sent_at'] ?? '')) ?: 0;
            if ($code === '' || strlen($code) !== 6) {
                $errors[] = 'Введите 6 цифр из письма.';
            } elseif ($sent < time() - 1800) {
                $errors[] = 'Код устарел — запросите новый.';
            } elseif (!hash_equals((string)$user['verify_code'], $code)) {
                $errors[] = 'Код не совпадает. Проверьте письмо ещё раз.';
            } else {
                acc_mark_verified((int)$user['id']);
                acc_login_user($user);
                acc_flash('ok', 'Почта подтверждена. Добро пожаловать в aura•sites ✦');
                redirect('/account.php');
            }
        }
    }
}

acc_page_start([
    'title'  => 'Подтверждение почты',
    'active' => 'register',
    'desc'   => 'Подтверждение почты аккаунта aura•sites.',
]);
?>
<div class="acc-wrap acc-wrap--narrow">
    <div class="acc-card">
        <h1 class="acc-h1">Подтвердите почту</h1>
        <p class="acc-lead">Мы отправили письмо с кодом на <b><?= acc_h($email) ?></b>. Введите код ниже — или просто нажмите кнопку в письме.</p>

        <?php acc_alerts($errors); ?>

        <form method="post" class="acc-form">
            <?= acc_csrf_field() ?>
            <input type="hidden" name="email" value="<?= acc_h($email) ?>">
            <label class="acc-field">
                <span class="acc-label">Код из письма</span>
                <input class="acc-input" type="text" name="code" inputmode="numeric" autocomplete="one-time-code"
                       maxlength="6" pattern="[0-9]{6}" placeholder="••••••" required autofocus
                       style="text-align:center;font-size:22px;letter-spacing:10px;font-weight:700">
            </label>
            <button class="btn btn-primary btn-lg" type="submit" style="width:100%">Подтвердить и войти</button>
        </form>

        <form method="post" style="margin-top:12px">
            <?= acc_csrf_field() ?>
            <input type="hidden" name="email" value="<?= acc_h($email) ?>">
            <input type="hidden" name="action" value="resend">
            <button class="btn btn-ghost" type="submit" style="width:100%">Отправить код ещё раз</button>
        </form>

        <p class="acc-small acc-muted" style="margin-top:14px">Код действует 30 минут. Письмо приходит с адреса <?= acc_h(setting('smtp_from', 'support@aura-assistant.ru')) ?> — если его нет во «Входящих», проверьте «Спам».</p>
        <p class="acc-center" style="margin-top:10px"><a class="acc-link" href="/login.php">← Ко входу</a></p>
    </div>
</div>
<?php acc_page_end(); ?>
