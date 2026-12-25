<?php
declare(strict_types=1);

/**
 * Подписание договора заказчиком: ПЭП по e-mail или скан с собственноручной
 * подписью. Все подсказки — на этой странице, шаг за шагом.
 */

require_once __DIR__ . '/lib/account.php';
require_once __DIR__ . '/lib/account_ui.php';
require_once __DIR__ . '/lib/chat.php';
require_once __DIR__ . '/lib/signing.php';

acc_boot();
chat_schema();
ctr_schema();
sign_schema();

$user = acc_require_user();
$cid  = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$ctx  = sign_context($cid, $user);

if (!$ctx) {
    acc_page_start(['title' => 'Договор не найден', 'active' => 'chats', 'desc' => 'Подписание договора.']);
    ?>
    <div class="acc-wrap acc-wrap--narrow" style="margin-top:20px">
        <div class="acc-card acc-card--center">
            <div class="acc-maint-ico"><?= acc_icon('lock', 26) ?></div>
            <h1 class="acc-h1">Договор не найден</h1>
            <p class="acc-lead">Возможно, ссылка устарела или договор относится к другому аккаунту. Откройте договор из чата по заказу.</p>
            <div class="acc-actions acc-actions--center">
                <a class="btn btn-primary" href="/account#chats">Мои чаты</a>
                <a class="btn btn-ghost" href="/account">В личный кабинет</a>
            </div>
        </div>
    </div>
    <?php
    acc_page_end();
    exit;
}

$c      = $ctx['contract'];
$thread = $ctx['thread'];
$sig    = sign_state($cid);

$errors = [];
$notice = '';
$email  = trim((string)($c['client_email'] ?? ''));
if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $email = trim((string)($user['email'] ?? ''));
}
if (!empty($_POST['email'])) $email = trim((string)$_POST['email']);

/* ------------------------------ POST ------------------------------ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!acc_csrf_ok()) {
        $errors[] = 'Сессия устарела. Обновите страницу и попробуйте ещё раз.';
    } elseif ($sig) {
        $errors[] = 'Договор уже подписан — повторное подписание не требуется.';
    } else {
        $action = (string)($_POST['action'] ?? '');
        if ($action === 'send_code') {
            [$ok, $msg] = sign_send_code($c, $thread, $user, $email);
            if ($ok) $notice = $msg; else $errors[] = $msg;
        } elseif ($action === 'sign_code') {
            $consentDoc = (string)($_POST['consent_doc'] ?? '') === '1';
            $consentPes = (string)($_POST['consent_pes'] ?? '') === '1';
            if (!$consentDoc || !$consentPes) {
                $errors[] = 'Отметьте оба согласия — без них подписание невозможно.';
            } else {
                [$ok, $msg] = sign_verify_code($c, $thread, $user, (string)($_POST['code'] ?? ''));
                if ($ok) redirect('/sign?id=' . $cid . '&ok=1' . (str_contains($msg, 'не пересобрались') ? '&warn=1' : ''));
                $errors[] = $msg;
            }
        } elseif ($action === 'upload_scan') {
            $consentScan = (string)($_POST['consent_scan'] ?? '') === '1';
            $consentOrig = (string)($_POST['consent_orig'] ?? '') === '1';
            if (!$consentScan || !$consentOrig) {
                $errors[] = 'Подтвердите оба пункта — это обязательное условие подписания.';
            } else {
                [$ok, $msg] = sign_upload_scan($c, $thread, $user);
                if ($ok) redirect('/sign?id=' . $cid . '&ok=1' . (str_contains($msg, 'не пересобрались') ? '&warn=1' : ''));
                $errors[] = $msg;
            }
        }
    }
    $sig = sign_state($cid);
}

$pending = sign_pending($cid, (int)$user['id']);
$pendingPes = $pending && (string)$pending['method'] === 'pes' && (string)$pending['code_hash'] !== '';
$justSigned = isset($_GET['ok']);
$backUrl = $thread ? '/chat?id=' . (int)$thread['id'] : '/account';
$pdfUrl  = '/contract?id=' . $cid . '&fmt=pdf';
$docxUrl = '/contract?id=' . $cid . '&fmt=docx';
$limitMb = min(10, max(1, (int)(cfg()['upload_max_mb'] ?? 6)));

acc_page_start([
    'title'  => 'Подписание договора № ' . (string)$c['num'],
    'active' => 'chats',
    'desc'   => 'Подпишите договор простой электронной подписью или загрузите скан с подписью.',
    'css'    => ['/assets/css/sign.min.css?v=' . (@filemtime(__DIR__ . '/assets/css/sign.min.css') ?: 1) . '-4'],
]);
?>
<div class="acc-wrap sgn-page">

    <div class="sgn-top">
        <a class="sgn-back" href="<?= e($backUrl) ?>"><?= acc_icon('arrow-left', 14) ?> <?= $thread ? 'Вернуться в чат' : 'В личный кабинет' ?></a>
        <div class="sgn-top-row">
            <div>
                <h1 class="sgn-h1"><?= $sig ? 'Договор подписан' : 'Подписание договора' ?></h1>
                <p class="sgn-sub">№ <?= e((string)$c['num']) ?> от <?= e(ctr_ru_date((string)$c['doc_date'])) ?> · <?= e((string)$c['service_name']) ?></p>
            </div>
            <?php if ($sig): ?>
                <span class="sgn-stamp"><?= acc_icon('check', 15) ?> Подписан</span>
            <?php else: ?>
                <span class="sgn-stamp sgn-stamp--wait">Ожидает подписи</span>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($errors): ?>
        <div class="sgn-alert sgn-alert--err">
            <b>Не получилось:</b>
            <ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>
    <?php if ($notice !== ''): ?>
        <div class="sgn-alert sgn-alert--ok"><?= acc_icon('mail', 16) ?><span><?= e($notice) ?></span></div>
    <?php endif; ?>
    <?php if ($justSigned && $sig): ?>
        <div class="sgn-alert sgn-alert--ok"><?= acc_icon('check', 16) ?><span>Готово! Подписанный экземпляр уже сформирован — скачайте его себе.</span></div>
    <?php endif; ?>
    <?php if (isset($_GET['warn']) && $sig): ?>
        <div class="sgn-alert sgn-alert--warn">Подпись сохранена, но PDF не пересобрался. Напишите нам в чат — файл обновим вручную, подпись при этом останется действительной.</div>
    <?php endif; ?>

    <?php if ($sig): ?>
        <?php
        $isPes = (string)$sig['method'] === 'pes';
        ?>
        <div class="sgn-done-grid">
            <section class="sgn-done">
                <div class="sgn-done-head">
                    <div class="sgn-done-ico"><?= acc_icon('check', 30) ?></div>
                    <div>
                        <span class="sgn-done-kicker">Готово</span>
                        <h2>Договор № <?= e((string)$c['num']) ?> подписан</h2>
                        <p class="sgn-done-lead">
                            <?= $isPes
                                ? 'Подпись проставлена простой электронной подписью. В PDF добавлены отметка о подписании и протокол подписания с контрольной суммой документа.'
                                : 'Ваш скан включён в договор отдельной страницей «Лист подписания». Скан-копия равнозначна оригиналу (п. 9.2 договора).' ?>
                        </p>
                    </div>
                </div>

                <dl class="sgn-facts">
                    <div><dt>Способ</dt><dd><?= e(sign_method_label((string)$sig['method'])) ?></dd></div>
                    <div><dt>Дата и время</dt><dd><?= e(sign_dt((string)$sig['signed_at'])) ?></dd></div>
                    <div><dt>Подписант</dt><dd><?= e((string)$sig['signer_name']) ?></dd></div>
                    <?php if ($isPes): ?><div><dt>E-mail</dt><dd><?= e((string)$sig['signer_email']) ?></dd></div><?php endif; ?>
                </dl>

                <?php if (!empty($sig['doc_hash'])): ?>
                    <div class="sgn-hashbox">
                        <span class="sgn-hashbox-l">Отпечаток документа SHA-256</span>
                        <code><?= e((string)$sig['doc_hash']) ?></code>
                    </div>
                <?php endif; ?>

                <div class="sgn-actions">
                    <a class="btn btn-primary" href="<?= e($pdfUrl) ?>" target="_blank" rel="noopener"><?= acc_icon('download', 15) ?> Открыть PDF с подписью</a>
                    <a class="btn btn-ghost" href="<?= e($docxUrl) ?>" target="_blank" rel="noopener"><?= acc_icon('download', 15) ?> Скачать Word</a>
                    <a class="btn btn-ghost" href="<?= e($backUrl) ?>"><?= $thread ? 'Вернуться в чат' : 'В личный кабинет' ?></a>
                </div>
                <p class="sgn-note">Сохраните PDF-файл себе: это ваш экземпляр договора. Протокол подписания и архивная копия версии до подписания хранятся у исполнителя не менее 3 лет.</p>
            </section>

            <aside class="sgn-done-side">
                <div class="sgn-side-card sgn-side-card--ok">
                    <div class="sgn-side-h"><?= acc_icon('check', 15) ?> Экземпляр готов</div>
                    <ul>
                        <li>PDF уже обновлён — с отметкой и протоколом подписания.</li>
                        <li>Копия доступна в любой момент в чате и личном кабинете.</li>
                        <li>Протокол хранится у исполнителя не менее 3 лет.</li>
                    </ul>
                </div>
                <div class="sgn-side-card sgn-side-card--help">
                    <div class="sgn-side-h"><?= acc_icon('chat', 15) ?> Нужна помощь?</div>
                    <p>Нужен оригинал на бумаге или что-то не открывается — напишите в чат по заказу.</p>
                    <a class="btn btn-ghost btn-sm" href="<?= e($backUrl) ?>">Открыть чат</a>
                </div>
            </aside>
        </div>

    <?php else: ?>

        <div class="sgn-grid">
            <main class="sgn-main">

                <!-- Документ -->
                <section class="sgn-card">
                    <div class="sgn-card-h">
                        <span class="sgn-num">01</span>
                        <div>
                            <h2>Проверьте документ</h2>
                            <p>Откройте PDF и прочитайте условия. Если что-то нужно поправить — напишите в чат до подписания.</p>
                        </div>
                    </div>
                    <dl class="sgn-facts">
                        <div><dt>Договор</dt><dd>№ <?= e((string)$c['num']) ?> от <?= e(ctr_ru_date((string)$c['doc_date'])) ?></dd></div>
                        <div><dt>Предмет</dt><dd><?= e((string)$c['service_name']) ?></dd></div>
                        <div><dt>Сумма</dt><dd><?= e(ctr_money_fmt((int)$c['price_kop'])) ?></dd></div>
                        <div><dt>Заказчик</dt><dd><?= e(($c['client_type'] === 'ooo' && trim((string)$c['client_signer']) !== '') ? (string)$c['client_signer'] : (string)$c['client_name']) ?></dd></div>
                    </dl>
                    <div class="sgn-doc-actions">
                        <a class="sgn-doc-btn" href="<?= e($pdfUrl) ?>" target="_blank" rel="noopener">
                            <span class="sgn-doc-ico">PDF</span>
                            <span><b>Открыть договор</b><i>для чтения и печати</i></span>
                        </a>
                        <a class="sgn-doc-btn" href="<?= e($docxUrl) ?>" target="_blank" rel="noopener">
                            <span class="sgn-doc-ico sgn-doc-ico--w">DOC</span>
                            <span><b>Скачать Word</b><i>если нужен редактируемый файл</i></span>
                        </a>
                    </div>
                </section>

                <!-- Способ 1: ПЭП -->
                <section class="sgn-card" id="pes">
                    <div class="sgn-card-h">
                        <span class="sgn-num">02</span>
                        <div>
                            <h2>Подписать онлайн <span class="sgn-tag">ЭП по e-mail</span></h2>
                            <p>Отправим код на вашу почту. Ввод кода = ваша простая электронная подпись: она имеет юридическую силу (ст. 6 ФЗ-63, п. 9.6 договора).</p>
                        </div>
                    </div>

                    <?php if ($pendingPes): ?>
                        <div class="sgn-code-sent">
                            <?= acc_icon('mail', 18) ?>
                            <div>
                                <b>Код отправлен на <?= e((string)$pending['signer_email']) ?></b>
                                <span>Письмо придёт в течение минуты. Проверьте папку «Спам». Код действует 15 минут.</span>
                            </div>
                        </div>
                        <form method="post" action="<?= e(acc_form_url('/sign.php')) ?>" class="sgn-form" autocomplete="off">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                            <input type="hidden" name="action" value="sign_code">
                            <input type="hidden" name="email" value="<?= e((string)$pending['signer_email']) ?>">
                            <label class="sgn-label" for="sgnCode">Код из письма</label>
                            <input class="sgn-input sgn-input--code" id="sgnCode" name="code" type="text" inputmode="numeric" autocomplete="one-time-code"
                                   pattern="[0-9]{6}" maxlength="6" required placeholder="000000">
                            <label class="sgn-check">
                                <input type="checkbox" name="consent_doc" value="1" required>
                                <span>Я ознакомился(ась) с условиями договора № <?= e((string)$c['num']) ?> и принимаю их, реквизиты проверены.</span>
                            </label>
                            <label class="sgn-check">
                                <input type="checkbox" name="consent_pes" value="1" required>
                                <span>Я согласен(на) на использование простой электронной подписи на условиях Приложения № 1 к договору и подтверждаю, что указанный адрес электронной почты принадлежит мне.</span>
                            </label>
                            <details class="sgn-details">
                                <summary>Что такое ПЭП и как это работает юридически</summary>
                                <p>Простая электронная подпись — это одноразовый код, который подтверждает, что документ подписал именно владелец почты (ст. 5 Федерального закона № 63-ФЗ «Об электронной подписи»).</p>
                                <ul>
                                    <li>Договор считается подписанным с момента ввода верного кода (п. 2 ст. 160, п. 2 ст. 434 ГК РФ, п. 9.6 договора).</li>
                                    <li>В протокол попадают дата и время, e-mail, IP-адрес и отпечаток SHA-256 версии документа до подписания.</li>
                                    <li>Код действует 15 минут и подходит только для одного подписания. Никому его не передавайте.</li>
                                    <li>Полный текст соглашения — Приложение № 1 к договору (в PDF).</li>
                                </ul>
                            </details>
                            <button type="submit" class="btn btn-primary btn-block">Подписать договор</button>
                        </form>
                        <form method="post" action="<?= e(acc_form_url('/sign.php')) ?>" class="sgn-resend">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                            <input type="hidden" name="action" value="send_code">
                            <input type="hidden" name="email" value="<?= e((string)$pending['signer_email']) ?>">
                            <button type="submit" class="sgn-linkbtn">Отправить код ещё раз</button>
                        </form>
                    <?php elseif (!mail_smtp_on()): ?>
                        <div class="sgn-alert sgn-alert--warn">Отправка писем на сайте временно не настроена. Выберите подпись на бумаге ниже — или напишите нам в чат.</div>
                    <?php else: ?>
                        <form method="post" action="<?= e(acc_form_url('/sign.php')) ?>" class="sgn-form">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                            <input type="hidden" name="action" value="send_code">
                            <label class="sgn-label" for="sgnEmail">Ваша электронная почта</label>
                            <input class="sgn-input" id="sgnEmail" name="email" type="email" required value="<?= e($email) ?>" placeholder="you@example.ru">
                            <p class="sgn-hint">На этот адрес придёт одноразовый код. Проверьте адрес — письмо с кодом нельзя переслать.</p>
                            <button type="submit" class="btn btn-primary btn-block">Получить код на e-mail</button>
                        </form>
                        <ul class="sgn-steps">
                            <li><b>1.</b> Нажмите «Получить код» — письмо придёт за минуту.</li>
                            <li><b>2.</b> Введите 6 цифр из письма на этой странице.</li>
                            <li><b>3.</b> Отметьте согласия и нажмите «Подписать договор».</li>
                        </ul>
                    <?php endif; ?>
                </section>

                <!-- Способ 2: бумага -->
                <section class="sgn-card" id="scan">
                    <div class="sgn-card-h">
                        <span class="sgn-num">03</span>
                        <div>
                            <h2>Подписать на бумаге <span class="sgn-tag sgn-tag--scan">скан или фото</span></h2>
                            <p>Распечатайте последний лист договора, поставьте подпись и загрузите скан. Скан-копия равнозначна оригиналу (п. 9.2 договора).</p>
                        </div>
                    </div>

                    <ol class="sgn-ol">
                        <li>
                            <b>Откройте и распечатайте последний лист.</b>
                            Это раздел 10 «Реквизиты и подписи сторон». Кнопка «Открыть договор» выше — в PDF-просмотрщике выберите печать и укажите последнюю страницу.
                        </li>
                        <li>
                            <b>Подпишитесь в поле «ЗАКАЗЧИК».</b>
                            Поставьте подпись рядом со своей фамилией и укажите дату. Если у вас есть печать — поставьте её рядом с подписью.
                        </li>
                        <li>
                            <b>Сфотографируйте лист целиком.</b>
                            При хорошем свете, без бликов и обрезки краёв. Подойдёт сканер или камера телефона.
                        </li>
                        <li>
                            <b>Загрузите файл.</b>
                            JPG, PNG или WEBP, до <?= (int)$limitMb ?> МБ. Скан автоматически вставится в договор.
                        </li>
                    </ol>

                    <div class="sgn-tip">
                        <?= acc_icon('spark', 15) ?>
                        <span><b>Нет принтера?</b> Напишите от руки на белом листе: «С договором № <?= e((string)$c['num']) ?> ознакомлен(а), экземпляр получил(а)», ФИО, дату и подпись — и загрузите фото этого листа.</span>
                    </div>

                    <form method="post" action="<?= e(acc_form_url('/sign.php')) ?>" class="sgn-form" enctype="multipart/form-data" id="sgnScanForm">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                        <input type="hidden" name="action" value="upload_scan">
                        <label class="sgn-drop" for="sgnScan">
                            <input id="sgnScan" name="scan" type="file" accept="image/jpeg,image/png,image/webp" required>
                            <span class="sgn-drop-ico"><?= acc_icon('download', 22) ?></span>
                            <span class="sgn-drop-main"><b>Выберите файл</b><i>или перетащите фото сюда</i></span>
                        </label>
                        <div class="sgn-prev" id="sgnPrev" hidden>
                            <img id="sgnPrevImg" alt="Предпросмотр скана">
                            <span id="sgnPrevName"></span>
                        </div>
                        <label class="sgn-check">
                            <input type="checkbox" name="consent_scan" value="1" required>
                            <span>Я собственноручно подписал(а) лист договора, скан которого загружаю, и подтверждаю, что он соответствует оригиналу.</span>
                        </label>
                        <label class="sgn-check">
                            <input type="checkbox" name="consent_orig" value="1" required>
                            <span>Я принимаю условия договора № <?= e((string)$c['num']) ?> и подтверждаю свои полномочия на его подписание.</span>
                        </label>
                        <button type="submit" class="btn btn-primary btn-block">Загрузить скан и подписать</button>
                    </form>
                </section>

            </main>

            <aside class="sgn-side">
                <div class="sgn-side-card">
                    <div class="sgn-side-h"><?= acc_icon('shield', 15) ?> Что будет после подписи</div>
                    <ul>
                        <li>PDF договора обновится автоматически: появится отметка о вашей подписи.</li>
                        <li>Для ЭП добавится протокол: дата, время, e-mail, IP и отпечаток документа SHA-256.</li>
                        <li>Для бумаги — страница «Лист подписания» с вашим сканом.</li>
                        <li>Копию можно скачать в любой момент в чате и в личном кабинете.</li>
                    </ul>
                </div>
                <div class="sgn-side-card">
                    <div class="sgn-side-h"><?= acc_icon('lock', 15) ?> Это безопасно</div>
                    <p>Код действует 15 минут и только для одного подписания. Мы не видим ваш пароль от почты и не храним его. Скан доступен только вам и исполнителю.</p>
                </div>
                <div class="sgn-side-card sgn-side-card--help">
                    <div class="sgn-side-h"><?= acc_icon('chat', 15) ?> Нужна помощь?</div>
                    <p>Что-то непонятно или не открывается файл — напишите в чат по заказу, поможем.</p>
                    <a class="btn btn-ghost btn-sm" href="<?= e($backUrl) ?>">Открыть чат</a>
                </div>
            </aside>
        </div>

    <?php endif; ?>
</div>

<?php if (!$sig): ?>
<script>
(function () {
    var input = document.getElementById('sgnScan');
    var box = document.getElementById('sgnPrev');
    var img = document.getElementById('sgnPrevImg');
    var nm = document.getElementById('sgnPrevName');
    if (!input || !box) return;
    input.addEventListener('change', function () {
        var f = input.files && input.files[0];
        if (!f) { box.hidden = true; return; }
        nm.textContent = f.name + ' · ' + (f.size / 1048576).toFixed(1) + ' МБ';
        if (f.type.indexOf('image/') === 0) {
            var url = URL.createObjectURL(f);
            img.src = url;
            img.onload = function () { URL.revokeObjectURL(url); };
            box.hidden = false;
        } else {
            box.hidden = true;
        }
    });
    var drop = document.querySelector('.sgn-drop');
    if (drop) {
        ['dragenter', 'dragover'].forEach(function (e) { drop.addEventListener(e, function (ev) { ev.preventDefault(); drop.classList.add('is-drag'); }); });
        ['dragleave', 'drop'].forEach(function (e) { drop.addEventListener(e, function () { drop.classList.remove('is-drag'); }); });
    }
    var code = document.getElementById('sgnCode');
    if (code) { code.addEventListener('input', function () { code.value = code.value.replace(/\D+/g, '').slice(0, 6); }); }
})();
</script>
<?php endif; ?>
<?php acc_page_end(); ?>
