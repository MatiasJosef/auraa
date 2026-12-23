<?php
declare(strict_types=1);


require_once __DIR__ . '/lib/account.php';
require_once __DIR__ . '/lib/account_ui.php';

acc_boot();

$user  = acc_require_user();
$isDev = acc_is_dev($user);
$ip    = acc_client_ip();

$errors    = [];
$formName  = (string)$user['name'];
$formEmail = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');

    if (!acc_csrf_ok()) {
        $errors[] = 'Сессия устарела. Обновите страницу и попробуйте снова.';
    } elseif ($action === 'name') {
        $formName = trim((string)($_POST['name'] ?? ''));
        [$ok, $errs] = acc_name_update((int)$user['id'], $formName);
        if ($ok) {
            acc_flash('ok', 'Имя обновлено ✦');
            redirect('/settings_lk.php');
        }
        $errors = $errs;
    } elseif ($action === 'password') {
        [$ok, $error] = acc_change_password(
            (int)$user['id'],
            (string)($_POST['current'] ?? ''),
            (string)($_POST['new'] ?? ''),
            (string)($_POST['repeat'] ?? '')
        );
        if ($ok) {
            acc_flash('ok', 'Пароль изменён. Используйте его при следующем входе.');
            redirect('/settings_lk.php');
        }
        $errors[] = $error;
    } elseif ($action === 'avatar_upload') {
        [$ok, $error] = acc_avatar_save((int)$user['id'], $_FILES['avatar_file'] ?? []);
        if ($ok) {
            acc_flash('ok', 'Аватар обновлён ✦');
            redirect('/settings_lk.php');
        }
        $errors[] = $error;
    } elseif ($action === 'avatar_remove') {
        acc_avatar_remove((int)$user['id']);
        acc_flash('info', 'Аватар удалён — вернулись инициалы.');
        redirect('/settings_lk.php');
    } elseif ($action === 'email_start') {
        $formEmail = trim((string)($_POST['email_new'] ?? ''));
        [$ok, $error, $applied] = acc_email_change_start($user, $formEmail);
        if ($ok && $applied) {
            acc_flash('ok', 'Почта обновлена ✦ Теперь входите по новому адресу.');
            redirect('/settings_lk.php');
        }
        if ($ok) {
            acc_flash('ok', 'Код отправлен на ' . $formEmail . '. Введите его ниже — проверьте и папку «Спам».');
            redirect('/settings_lk.php');
        }
        $errors[] = $error;
    } elseif ($action === 'email_confirm') {
        if (acc_count_events('email_change_try', $ip, 15) >= 12) {
            $errors[] = 'Слишком много попыток. Подождите 15 минут или запросите новый код.';
        } else {
            acc_event('email_change_try', (int)$user['id'], (string)($user['email_new'] ?? ''));
            [$ok, $error] = acc_email_change_confirm($user, (string)($_POST['code'] ?? ''));
            if ($ok) {
                acc_flash('ok', 'Почта изменена ✦ Теперь входите по адресу ' . (string)$user['email_new'] . '.');
                redirect('/settings_lk.php');
            }
            $errors[] = $error;
        }
    } elseif ($action === 'email_resend') {
        [$ok, $error] = acc_email_change_start($user, (string)($user['email_new'] ?? ''));
        if ($ok) {
            acc_flash('ok', 'Новый код отправлен на ' . (string)$user['email_new'] . '.');
            redirect('/settings_lk.php');
        }
        $errors[] = $error;
    } elseif ($action === 'email_cancel') {
        acc_email_change_cancel((int)$user['id']);
        acc_flash('info', 'Смена почты отменена — адрес остался прежним.');
        redirect('/settings_lk.php');
    }
}

$pendingEmail = trim((string)($user['email_new'] ?? ''));
$hasAvatar    = acc_avatar_url($user) !== '';
$maxMb        = (int)(cfg()['upload_max_mb'] ?? 6);

acc_page_start([
    'title'  => 'Настройки',
    'active' => 'settings',
    'desc'   => 'Настройки профиля личного кабинета aura•sites.',
]);
?>
<div class="acc-wrap">
    <div class="acc-set-head">
        <div>
            <a class="acc-back" href="/account.php"><?= acc_icon('arrow-left', 15) ?> Мои покупки</a>
            <h1>Настройки</h1>
        </div>
        <span style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
            <?php if ($isDev): ?>
                <span class="acc-chip acc-chip--admin"><?= acc_icon('shield', 14) ?> разработчик</span>
            <?php elseif ($lkRole = acc_user_role($user)): ?>
                <span class="acc-chip acc-chip--role"><?= acc_icon('shield', 14) ?> <?= acc_h((string)$lkRole['name']) ?></span>
            <?php endif; ?>
            <?= acc_biz_chips($user) ?>
            <span class="acc-chip acc-id-chip">ID <?= (int)$user['id'] ?></span>
        </span>
    </div>

    <?php acc_alerts($errors); ?>

    <div class="acc-set-grid">

        <div class="acc-side-card">
            <h3><?= acc_icon('user', 16) ?> Аватар</h3>
            <p>Фото видно в шапке и в кабинете. Ужмём автоматически — много весить не будет.</p>
            <div class="acc-ava-row">
                <div class="acc-ava-preview" id="avaPreview" aria-hidden="true"><?= acc_avatar_inner($user) ?></div>
                <div class="acc-ava-note" id="avaNote">JPG, PNG, WEBP или GIF до <?= $maxMb ?> МБ.<br>Сервер сожмёт фото до 320×320 (≈20–40 КБ).</div>
            </div>
            <form method="post" enctype="multipart/form-data">
                <?= acc_csrf_field() ?>
                <input type="hidden" name="action" value="avatar_upload">
                <input class="acc-file" type="file" name="avatar_file" id="avatarFile" accept="image/*" required>
                <button class="btn btn-primary" type="submit"><?= acc_icon('download', 15) ?> Загрузить аватар</button>
            </form>
            <?php if ($hasAvatar): ?>
                <form method="post" style="margin-top:8px">
                    <?= acc_csrf_field() ?>
                    <input type="hidden" name="action" value="avatar_remove">
                    <button class="btn btn-ghost" type="submit">Убрать аватар</button>
                </form>
            <?php endif; ?>
        </div>

        <div class="acc-side-card">
            <h3><?= acc_icon('edit', 16) ?> Имя аккаунта</h3>
            <p>Имя видно в шапке сайта и в личном кабинете. От 2 до 60 символов.</p>
            <form method="post">
                <?= acc_csrf_field() ?>
                <input type="hidden" name="action" value="name">
                <label class="acc-field">
                    <span class="acc-label">Имя</span>
                    <input class="acc-input" type="text" name="name" value="<?= acc_h($formName) ?>" required minlength="2" maxlength="60" autocomplete="name">
                </label>
                <button class="btn btn-ghost" type="submit">Сохранить имя</button>
            </form>
        </div>

        <div class="acc-side-card">
            <h3><?= acc_icon('mail', 16) ?> Почта</h3>
            <p>Почта — ваш логин. Сейчас: <b><?= acc_h((string)$user['email']) ?></b>.<?php if (acc_mail_verify_on()): ?> Новый адрес подтверждается кодом из письма.<?php endif; ?></p>

            <?php if ($pendingEmail !== ''): ?>
                <div class="acc-pending-mail">
                    <?= acc_icon('mail', 16) ?>
                    <span>Код отправлен на <b><?= acc_h($pendingEmail) ?></b>. Пока он не введён, почта и вход остаются прежними.</span>
                </div>
                <form method="post" class="acc-form">
                    <?= acc_csrf_field() ?>
                    <input type="hidden" name="action" value="email_confirm">
                    <label class="acc-field">
                        <span class="acc-label">Код из письма</span>
                        <input class="acc-input" type="text" name="code" inputmode="numeric" autocomplete="one-time-code"
                               maxlength="6" pattern="[0-9]{6}" placeholder="••••••" required
                               style="text-align:center;font-size:20px;letter-spacing:8px;font-weight:700">
                    </label>
                    <button class="btn btn-primary" type="submit">Подтвердить новую почту</button>
                </form>
                <div class="acc-inline-forms">
                    <form method="post">
                        <?= acc_csrf_field() ?>
                        <input type="hidden" name="action" value="email_resend">
                        <button class="btn btn-ghost" type="submit">Код ещё раз</button>
                    </form>
                    <form method="post">
                        <?= acc_csrf_field() ?>
                        <input type="hidden" name="action" value="email_cancel">
                        <button class="btn btn-ghost" type="submit">Отменить</button>
                    </form>
                </div>
                <p class="acc-small acc-muted" style="margin-top:12px">Код действует 30 минут. Повторная отправка — раз в минуту.</p>
            <?php else: ?>
                <form method="post" class="acc-form">
                    <?= acc_csrf_field() ?>
                    <input type="hidden" name="action" value="email_start">
                    <label class="acc-field">
                        <span class="acc-label">Новая почта</span>
                        <input class="acc-input" type="email" name="email_new" value="<?= acc_h($formEmail) ?>" required maxlength="190" autocomplete="email" placeholder="new@example.com">
                    </label>
                    <button class="btn btn-ghost" type="submit"><?= acc_icon('mail', 15) ?> Отправить код</button>
                </form>
                <?php if ($isDev && !acc_mail_verify_on()): ?>
                    <p class="acc-small acc-muted" style="margin-top:12px">SMTP не настроен (Настройки → Почта в админке) — почта сменится сразу, без кода.</p>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <div class="acc-side-card">
            <h3><?= acc_icon('key', 16) ?> Пароль</h3>
            <p>Пароль от личного кабинета. Минимум 8 символов.</p>
            <form method="post" class="acc-form">
                <?= acc_csrf_field() ?>
                <input type="hidden" name="action" value="password">
                <label class="acc-field">
                    <span class="acc-label">Текущий пароль</span>
                    <input class="acc-input" type="password" name="current" required autocomplete="current-password">
                </label>
                <label class="acc-field">
                    <span class="acc-label">Новый пароль</span>
                    <input class="acc-input" type="password" name="new" required minlength="8" maxlength="72" autocomplete="new-password">
                </label>
                <label class="acc-field">
                    <span class="acc-label">Новый пароль ещё раз</span>
                    <input class="acc-input" type="password" name="repeat" required minlength="8" maxlength="72" autocomplete="new-password">
                </label>
                <button class="btn btn-primary" type="submit">Обновить пароль</button>
            </form>
        </div>

        <div class="acc-side-card acc-set-card--wide">
            <h3><?= acc_icon('spark', 16) ?> Нужна помощь?</h3>
            <p>Не нашли покупку, сменили почту или нужен доступ к материалам — напишите, разберёмся.</p>
            <div class="acc-inline-forms">
                <?php if (vk_url() !== ''): ?>
                    <a class="btn btn-ghost" href="<?= acc_h(vk_url()) ?>" target="_blank" rel="noopener">Написать ВКонтакте</a>
                <?php endif; ?>
                <?php if (tg_url() !== ''): ?>
                    <a class="btn btn-ghost" href="<?= acc_h(tg_url()) ?>" target="_blank" rel="noopener">Написать в Telegram</a>
                <?php endif; ?>
            </div>
        </div>

    </div>
</div>

<script>
(function () {
    'use strict';
    var input = document.getElementById('avatarFile');
    if (!input) return;
    var preview = document.getElementById('avaPreview');
    var note = document.getElementById('avaNote');

    function showPreview(url) {
        if (!preview) return;
        preview.innerHTML = '';
        var im = document.createElement('img');
        im.src = url;
        im.alt = '';
        preview.appendChild(im);
    }

    input.addEventListener('change', function () {
        if (input.__avaBusy) return;
        var f = input.files && input.files[0];
        if (!f || !/^image\//.test(f.type)) return;
        var url = URL.createObjectURL(f);
        var img = new Image();
        img.onload = function () {
            try {
                var side = Math.min(img.naturalWidth, img.naturalHeight);
                var sx = (img.naturalWidth - side) / 2;
                var sy = (img.naturalHeight - side) / 2;
                var c = document.createElement('canvas');
                c.width = 512; c.height = 512;
                c.getContext('2d').drawImage(img, sx, sy, side, side, 0, 0, 512, 512);
                c.toBlob(function (blob) {
                    if (!blob) { showPreview(url); return; }
                    try {
                        var file = new File([blob], 'avatar.jpg', { type: 'image/jpeg' });
                        var dt = new DataTransfer();
                        dt.items.add(file);
                        input.__avaBusy = true;
                        input.files = dt.files;
                        input.__avaBusy = false;
                    } catch (e) { /* отправим оригинал — сервер сожмёт */ }
                    showPreview(URL.createObjectURL(blob));
                    if (note) note.textContent = 'Фото готово: ≈ ' + Math.max(1, Math.round(blob.size / 1024)) + ' КБ. Нажмите «Загрузить аватар».';
                }, 'image/jpeg', 0.85);
            } catch (e) { showPreview(url); }
        };
        img.onerror = function () { showPreview(url); };
        img.src = url;
    });
})();
</script>
<?php acc_page_end(); ?>
