<?php
declare(strict_types=1);

require_once __DIR__ . '/lib/account.php';
require_once __DIR__ . '/lib/account_ui.php';

acc_boot();

if (acc_user()) {
    redirect('/account.php');
}

if (!acc_reg_open()) {
    acc_page_start([
        'title'  => 'Регистрация временно закрыта',
        'active' => 'register',
        'desc'   => 'Создание новых аккаунтов aura•sites временно приостановлено.',
    ]);
    acc_maint(
        'Регистрация на паузе',
        acc_setting('accounts_reg_note', 'Сейчас новые аккаунты не создаются — на сайте идут технические работы. Совсем скоро вернёмся ✦'),
        'lock'
    );
    acc_page_end();
    exit;
}

$errors = [];
$old    = ['name' => '', 'email' => ''];
$ip     = acc_client_ip();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['name']  = trim((string)($_POST['name'] ?? ''));
    $old['email'] = trim((string)($_POST['email'] ?? ''));

    if (!acc_csrf_ok()) {
        $errors[] = 'Сессия устарела. Обновите страницу и попробуйте снова.';
    } elseif (trim((string)($_POST['website'] ?? '')) !== '') {
        $errors[] = 'Не удалось создать аккаунт. Попробуйте ещё раз.';
    } elseif (acc_count_events('register', $ip, 60) >= 5) {
        $errors[] = 'Слишком много регистраций с этого адреса. Попробуйте через час или напишите мне.';
    } else {
        $result = acc_register($_POST);

        if (!$result['ok']) {
            $errors = array_values($result['errors']);
        } elseif (!$result['user']) {
            $errors[] = 'Аккаунт создан, но не удалось войти. Попробуйте войти вручную.';
        } elseif ((int)($result['user']['email_verified'] ?? 1) === 0) {
            [$mok, $merr] = acc_send_verify($result['user']);
            acc_flash($mok ? 'info' : 'err', $mok
                ? 'Код подтверждения отправлен на ' . $result['user']['email'] . '. Введите его или нажмите кнопку в письме.'
                : 'Аккаунт создан, но письмо не отправилось (' . $merr . '). Запросите код ещё раз.');
            redirect('/verify.php?email=' . urlencode((string)$result['user']['email']));
        } else {
            acc_login_user($result['user']);
            acc_flash('ok', 'Аккаунт создан. Добро пожаловать в aura•sites ✦');
            redirect('/account.php');
        }
    }
}

acc_page_start([
    'title'  => 'Регистрация',
    'active' => 'register',
    'desc'   => 'Создайте личный кабинет aura•sites: покупки, материалы и статусы заказов в одном месте.',
]);
?>
<div class="acc-wrap">
    <div class="acc-auth">
        <?php acc_auth_side(
            'новый аккаунт',
            'Ваши сайты.<br><span class="grad">Ваш кабинет.</span>',
            'Создайте профиль за минуту — и все покупки будут собраны в одном месте, с датами, статусами и ссылками на файлы.',
            [
                ['icon' => 'bag', 'title' => 'История покупок', 'text' => 'Готовые сайты и сборки под заказ — всё видно в одном списке.'],
                ['icon' => 'key', 'title' => 'Доступ по ID', 'text' => 'Сообщите мне ID из кабинета — я добавлю покупку после оплаты.'],
                ['icon' => 'spark', 'title' => 'Без лишнего', 'text' => 'Никаких рассылок и обязательств. Только ваши заказы и материалы.'],
            ]
        ); ?>

        <div class="acc-card acc-auth-card">
            <h1 class="acc-h1">Регистрация</h1>
            <p class="acc-lead">Почта будет вашим логином для входа.</p>

            <?php acc_alerts($errors); ?>

            <form method="post" class="acc-form" novalidate>
                <?= acc_csrf_field() ?>

                <div class="acc-hp" aria-hidden="true">
                    <label>Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label>
                </div>

                <label class="acc-field">
                    <span class="acc-label">Как вас зовут</span>
                    <input class="acc-input" type="text" name="name" value="<?= acc_h($old['name']) ?>"
                           placeholder="Имя" required maxlength="60" autocomplete="name" autofocus>
                </label>

                <label class="acc-field">
                    <span class="acc-label">Email</span>
                    <input class="acc-input" type="email" name="email" value="<?= acc_h($old['email']) ?>"
                           placeholder="you@example.ru" required maxlength="190" autocomplete="email">
                </label>

                <label class="acc-field">
                    <span class="acc-label">Пароль <button type="button" class="acc-reveal" data-toggle-pass="regPass">показать</button></span>
                    <input class="acc-input" id="regPass" type="password" name="password" placeholder="Минимум 8 символов"
                           required minlength="8" maxlength="72" autocomplete="new-password">
                </label>

                <label class="acc-field">
                    <span class="acc-label">Пароль ещё раз</span>
                    <input class="acc-input" type="password" name="password2" placeholder="Повторите пароль"
                           required minlength="8" maxlength="72" autocomplete="new-password">
                </label>

                <label class="acc-check" style="margin:4px 0 18px">
                    <input type="checkbox" name="agree" value="1" required>
                    <span>Согласен с <a href="/privacy.php" target="_blank" rel="noopener">политикой конфиденциальности</a>
                        и <a href="/offer.php" target="_blank" rel="noopener">условиями оферты</a>.</span>
                </label>

                <button class="btn btn-primary btn-lg" type="submit" style="width:100%">Создать аккаунт</button>

                <p class="acc-auth-alt">Уже есть аккаунт? <a href="/login.php">Войти</a></p>
            </form>
        </div>
    </div>
</div>
<?php acc_page_end(); ?>