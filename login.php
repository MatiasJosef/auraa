<?php
declare(strict_types=1);

require_once __DIR__ . '/lib/account.php';
require_once __DIR__ . '/lib/account_ui.php';

acc_boot();

$next = acc_safe_next((string)($_POST['next'] ?? $_GET['next'] ?? ''));

/* Уже вошли — дальше по адресу. */
if ($user = acc_user()) {
    if (str_starts_with($next, '/admin')) {
        if (acc_has_admin_access($user) || is_admin()) {
            $_SESSION['admin'] = true;
            if (acc_has_admin_access($user)) $_SESSION['admin_via_acc'] = true;
            redirect($next);
        }
        acc_flash('err', 'Для админ-панели нужен профиль разработчика или роль с доступом к разделам.');
        redirect('/account.php');
    }
    redirect('/account.php');
}

$loginOpen = acc_login_open();
$devMode   = isset($_GET['dev']) || isset($_POST['dev']);
$errors    = [];
$email     = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim((string)($_POST['email'] ?? ''));
    $pass  = (string)($_POST['password'] ?? '');

    if (!acc_csrf_ok()) {
        $errors[] = 'Сессия устарела. Обновите страницу и попробуйте снова.';
    } elseif ($email === '' || $pass === '') {
        $errors[] = 'Введите почту и пароль.';
    } else {
        $attempt = acc_attempt($email, $pass);

        if (!$attempt['ok']) {
            if (!empty($attempt['unverified']) && $attempt['user']) {
                acc_send_verify($attempt['user']);
                acc_flash('info', 'Почта не подтверждена — мы отправили свежий код на ' . $attempt['user']['email'] . '.');
                redirect('/verify.php?email=' . urlencode((string)$attempt['user']['email']));
            }
            $errors[] = $attempt['error'];
        } elseif (!$loginOpen && !acc_has_admin_access($attempt['user'])) {
            $errors[] = acc_setting(
                'accounts_login_note',
                'Вход в личный кабинет временно недоступен из-за технических работ. Попробуйте немного позже ✦'
            );
        } else {
            acc_login_user($attempt['user']);
            acc_flash('ok', 'С возвращением, ' . ($attempt['user']['name'] !== '' ? $attempt['user']['name'] : 'друг') . ' ✦');
            redirect($next !== '' ? $next : '/account.php');
        }
    }
}

if (!$loginOpen && !$devMode && !$errors) {
    acc_page_start([
        'title'  => 'Вход временно недоступен',
        'active' => 'login',
        'desc'   => 'Вход в личный кабинет aura•sites временно недоступен.',
    ]);
    acc_maint('Технические работы', acc_setting('accounts_login_note', 'Вход временно недоступен. Попробуйте позже ✦'), 'lock');
    ?>
    <p class="acc-small acc-muted acc-center" style="margin-top:14px">
        <a class="acc-link" href="/login.php?dev=1">Вход для команды</a>
    </p>
    <?php
    acc_page_end();
    exit;
}

acc_page_start([
    'title'  => 'Вход в личный кабинет',
    'active' => 'login',
    'desc'   => 'Войдите в личный кабинет aura•sites, чтобы видеть свои покупки и материалы.',
]);
?>
<div class="acc-wrap">
    <div class="acc-auth">
        <?php acc_auth_side(
            'личный кабинет',
            'С возвращением<br><span class="grad">в ваш кабинет</span>',
            'Здесь хранятся ваши покупки, ссылки на материалы и статусы заказов. Один профиль — и всё под рукой.',
            [
                ['icon' => 'bag', 'title' => 'Все покупки в одном месте', 'text' => 'Даты, суммы, номера заказов и статусы — без переписок и поиска в почте.'],
                ['icon' => 'download', 'title' => 'Материалы сразу', 'text' => 'После оплаты я добавляю покупку по вашему ID — ссылка появляется в кабинете.'],
            ]
        ); ?>

        <div class="acc-card acc-auth-card">
            <h1 class="acc-h1">Вход</h1>
            <p class="acc-lead">Введите почту и пароль от вашего аккаунта.</p>

            <?php acc_alerts($errors); ?>

            <?php if (!$loginOpen): ?>
                <div class="acc-alert acc-alert--info" role="status">
                    <span class="acc-alert-ico"><?= acc_icon('lock', 17) ?></span>
                    <span>Обычный вход временно закрыт. Разработчик и сотрудники с ролью могут войти в любом случае.</span>
                </div>
            <?php endif; ?>

            <form method="post" class="acc-form">
                <?= acc_csrf_field() ?>
                <input type="hidden" name="next" value="<?= acc_h($next) ?>">
                <?php if ($devMode): ?><input type="hidden" name="dev" value="1"><?php endif; ?>

                <label class="acc-field">
                    <span class="acc-label">Email</span>
                    <input class="acc-input" type="email" name="email" value="<?= acc_h($email) ?>"
                           placeholder="you@example.ru" required autofocus autocomplete="username">
                </label>

                <label class="acc-field">
                    <span class="acc-label">Пароль</span>
                    <input class="acc-input" type="password" name="password" placeholder="••••••••"
                           required autocomplete="current-password">
                </label>

                <button class="btn btn-primary btn-lg" type="submit" style="width:100%">Войти</button>

                <div class="acc-form-foot">
                    <span class="acc-forgot">Забыли пароль? <a href="/reset.php">Сбросить пароль</a></span>
                </div>
            </form>

            <p class="acc-auth-alt">Нет аккаунта? <?php if (acc_reg_open()): ?><a href="/register.php">Зарегистрироваться</a><?php else: ?><span class="acc-muted">Регистрация временно закрыта</span><?php endif; ?></p>
        </div>
    </div>
</div>
<?php acc_page_end(); ?>