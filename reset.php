<?php
declare(strict_types=1);

require_once __DIR__ . '/lib/account.php';
require_once __DIR__ . '/lib/account_ui.php';

acc_boot();

if (acc_user()) {
    redirect('/account.php');
}

$errors = [];
$token  = trim((string)($_GET['token'] ?? $_POST['token'] ?? ''));
$reset  = $token !== '' ? acc_reset_by_token($token) : null;
$ip     = acc_client_ip();

if ($token !== '' && !$reset) {
    acc_flash('err', 'Ссылка сброса устарела или уже использована. Запросите новую.');
    redirect('/reset.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!acc_csrf_ok()) {
        $errors[] = 'Сессия устарела. Обновите страницу и попробуйте снова.';
    } elseif ($reset) {
        $pass  = (string)($_POST['password'] ?? '');
        $pass2 = (string)($_POST['password2'] ?? '');
        if (mb_strlen($pass, 'UTF-8') < 8) {
            $errors[] = 'Пароль — минимум 8 символов.';
        } elseif (mb_strlen($pass, 'UTF-8') > 72) {
            $errors[] = 'Пароль слишком длинный — максимум 72 символа.';
        } elseif ($pass !== $pass2) {
            $errors[] = 'Пароли не совпадают.';
        } else {
            acc_set_new_password((int)$reset['id'], $pass);
            acc_event('reset_done', (int)$reset['id'], (string)$reset['email']);
            acc_flash('ok', 'Пароль обновлён. Войдите с новым паролем ✦');
            redirect('/login.php');
        }
    } else {
        $email = mb_strtolower(trim((string)($_POST['email'] ?? '')), 'UTF-8');
        if (!acc_mail_verify_on()) {
            $errors[] = 'Сброс по почте пока не настроен. Напишите мне — помогу вручную: ' . vk_url();
        } elseif ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Введите почту, на которую зарегистрирован аккаунт.';
        } elseif (acc_count_events('reset_req', $ip, 60) >= 5) {
            $errors[] = 'Слишком много запросов. Попробуйте через час.';
        } else {
            acc_event('reset_req', null, $email);
            $u = acc_user_by_email($email);
            if ($u && (int)$u['status'] === 1) {
                acc_send_reset($u);
            }
            acc_flash('info', 'Если аккаунт с такой почтой есть, мы отправили письмо со ссылкой для сброса. Проверьте и папку «Спам».');
            redirect('/login.php');
        }
    }
}

acc_page_start([
    'title'  => $reset ? 'Новый пароль' : 'Сброс пароля',
    'active' => 'login',
    'desc'   => 'Восстановление доступа к кабинету aura•sites.',
]);
?>
<div class="acc-wrap acc-wrap--narrow">
    <div class="acc-card">
        <?php if ($reset): ?>
            <h1 class="acc-h1">Новый пароль</h1>
            <p class="acc-lead">Задайте новый пароль для <b><?= acc_h((string)$reset['email']) ?></b>. Старый перестанет работать.</p>
            <?php acc_alerts($errors); ?>
            <form method="post" class="acc-form">
                <?= acc_csrf_field() ?>
                <input type="hidden" name="token" value="<?= acc_h($token) ?>">
                <label class="acc-field">
                    <span class="acc-label">Новый пароль</span>
                    <input class="acc-input" type="password" name="password" placeholder="Минимум 8 символов"
                           required autofocus autocomplete="new-password" minlength="8" maxlength="72">
                </label>
                <label class="acc-field">
                    <span class="acc-label">Повторите пароль</span>
                    <input class="acc-input" type="password" name="password2" placeholder="Ещё раз"
                           required autocomplete="new-password" minlength="8" maxlength="72">
                </label>
                <button class="btn btn-primary btn-lg" type="submit" style="width:100%">Сохранить пароль</button>
            </form>
        <?php else: ?>
            <h1 class="acc-h1">Сброс пароля</h1>
            <p class="acc-lead">Введите почту аккаунта — пришлём ссылку, по которой можно задать новый пароль.</p>
            <?php acc_alerts($errors); ?>
            <form method="post" class="acc-form">
                <?= acc_csrf_field() ?>
                <label class="acc-field">
                    <span class="acc-label">Email</span>
                    <input class="acc-input" type="email" name="email" placeholder="you@example.ru"
                           required autofocus autocomplete="username">
                </label>
                <button class="btn btn-primary btn-lg" type="submit" style="width:100%">Прислать ссылку</button>
            </form>
            <p class="acc-small acc-muted" style="margin-top:14px">Письмо приходит с адреса <?= acc_h(setting('smtp_from', 'support@aura-assistant.ru')) ?>. Ссылка действует 30 минут и срабатывает один раз.</p>
        <?php endif; ?>
        <p class="acc-center" style="margin-top:10px"><a class="acc-link" href="/login.php">← Ко входу</a></p>
    </div>
</div>
<?php acc_page_end(); ?>
