<?php
declare(strict_types=1);
require_once __DIR__ . '/partials.php';
require_once dirname(__DIR__) . '/lib/notify.php';
require_once dirname(__DIR__) . '/lib/ai.php';
require_admin();

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'general') {
        $vk = trim((string)($_POST['vk_url'] ?? ''));
        $tg = trim((string)($_POST['tg_url'] ?? ''));
        $tgch = trim((string)($_POST['tg_channel_url'] ?? ''));
        $pause = trim((string)($_POST['pause_message'] ?? ''));
        if ($vk !== '' && !preg_match('#^https?://#i', $vk)) $errors[] = 'Ссылка ВКонтакте должна начинаться с https:// (или оставьте поле пустым — будет личка по умолчанию).';
        if (mb_strlen($pause) > 160) $errors[] = 'Текст баннера — до 160 символов.';
        if ($tg !== '' && !preg_match('#^(@[A-Za-z0-9_]{3,32}|https?://\S+)$#i', $tg)) $errors[] = 'Телеграм (личка): укажите @username или ссылку вида https://t.me/aurasites';
        if ($tgch !== '' && !preg_match('#^(@[A-Za-z0-9_]{3,32}|https?://\S+)$#i', $tgch)) $errors[] = 'Телеграм-канал: укажите @username или ссылку вида https://t.me/aurasite';
        if (!$errors) {
            set_setting('vk_url', $vk);
            set_setting('tg_url', $tg);
            set_setting('tg_channel_url', $tgch);
            set_setting('pause_message', $pause !== '' ? $pause : 'Заказы временно не принимаются');
            set_setting('ny_mode', isset($_POST['ny_mode']) ? '1' : '0');
            flash('Настройки сохранены ✦');
            redirect('/admin/settings');
        }
    } elseif ($action === 'nav') {
        $allowed = admin_nav_keys();
        $hidden = [];
        foreach ((array)($_POST['nav_hidden'] ?? []) as $k) {
            $k = (string)$k;
            if (in_array($k, $allowed, true)) {
                $hidden[] = $k;
            }
        }
        set_setting('adm_nav_hidden', json_encode(array_values(array_unique($hidden))));
        flash('Меню админки настроено ✦');
        redirect('/admin/settings#nav');
    } elseif ($action === 'integrations') {
        $metrika = trim((string)($_POST['metrika_id'] ?? ''));
        $token   = trim((string)($_POST['tg_bot_token'] ?? ''));
        $chat    = trim((string)($_POST['tg_chat_id'] ?? ''));
        if ($metrika !== '' && !preg_match('/^\d{5,12}$/', $metrika)) $errors[] = 'Номер счётчика Метрики — только цифры (5–12 знаков).';
        if ($token !== '' && !preg_match('/^\d{5,16}:[A-Za-z0-9_-]{20,64}$/', $token)) $errors[] = 'Токен бота выглядит некорректно. Скопируйте его целиком у @BotFather — формат вида 123456789:AAE…';
        if ($chat !== '' && !preg_match('/^-?\d{4,20}$/', $chat)) $errors[] = 'Chat ID — это число, например 123456789 (для групп — с минусом). Свой личный ID покажет @userinfobot.';
        if (($token === '') !== ($chat === '')) $errors[] = 'Для уведомлений заполните оба поля: токен бота и chat ID. Чтобы отключить Telegram — очистите оба.';
        if (!$errors) {
            set_setting('metrika_id', $metrika);
            set_setting('tg_bot_token', $token);
            set_setting('tg_chat_id', $chat);
            flash('Интеграции сохранены ✦');
            redirect('/admin/settings#integrations');
        }
    } elseif ($action === 'ai_bot') {
        $prov = (string)($_POST['ai_provider'] ?? 'auto');
        if (!in_array($prov, ['auto', 'gigachat', 'yandexgpt', 'pollinations'], true)) $prov = 'auto';
        $vkTok = trim((string)($_POST['vk_bot_token'] ?? ''));
        if ($vkTok !== '' && !preg_match('/^[A-Za-z0-9._-]{40,300}$/', $vkTok)) $errors[] = 'Ключ доступа ВК выглядит некорректно — скопируйте его целиком (Управление → Работа с API → Ключи доступа).';
        if (!$errors) {
            set_setting('vk_bot_enabled', isset($_POST['vk_bot_enabled']) ? '1' : '0');
            set_setting('vk_bot_token', $vkTok);
            set_setting('vk_bot_confirm', trim((string)($_POST['vk_bot_confirm'] ?? '')));
            set_setting('vk_bot_secret', trim((string)($_POST['vk_bot_secret'] ?? '')));
            set_setting('ai_provider', $prov);
            set_setting('ai_gigachat_key', trim((string)($_POST['ai_gigachat_key'] ?? '')));
            set_setting('ai_gigachat_token', ''); // сброс кэша токена при смене ключа
            set_setting('ai_yandex_key', trim((string)($_POST['ai_yandex_key'] ?? '')));
            set_setting('ai_yandex_folder', trim((string)($_POST['ai_yandex_folder'] ?? '')));
            // ключи удалённых провайдеров больше не используются — чистим настройки
            set_setting('ai_openrouter_key', '');
            set_setting('ai_gemini_key', '');
            set_setting('ai_gemini_base', '');
            set_setting('ai_site_chat', isset($_POST['ai_site_chat']) ? '1' : '0');
            set_setting('ai_site_analysis', isset($_POST['ai_site_analysis']) ? '1' : '0');
            set_setting('ai_prompt', trim((string)($_POST['ai_prompt'] ?? '')));
            require_once dirname(__DIR__) . '/lib/ai.php';
            ai_kb_save(trim((string)($_POST['ai_kb'] ?? '')));
            flash('ИИ и VK-бот сохранены ✦');
            redirect('/admin/settings#ai');
        }
    } elseif ($action === 'livechat_settings') {
        $greet = trim((string)($_POST['livechat_greet'] ?? ''));
        $chips = trim((string)($_POST['livechat_chips'] ?? ''));
        if (mb_strlen($greet, 'UTF-8') > 600) $errors[] = 'Приветствие онлайн-чата — до 600 символов.';
        if (mb_strlen($chips, 'UTF-8') > 600) $errors[] = 'Подсказки онлайн-чата — до 600 символов.';
        if (!$errors) {
            set_setting('livechat_enabled', isset($_POST['livechat_enabled']) ? '1' : '0');
            set_setting('livechat_ai', isset($_POST['livechat_ai']) ? '1' : '0');
            set_setting('livechat_greet', $greet);
            set_setting('livechat_chips', $chips);
            flash('Онлайн-чат сохранён ✦');
            redirect('/admin/settings#livechat');
        }
    } elseif ($action === 'ai_site_refresh') {
        require_once dirname(__DIR__) . '/lib/ai.php';
        $txt = ai_site_context(true);
        flash($txt !== '' ? 'Кэш сайта обновлён ✦ (' . mb_strlen($txt) . ' символов текста главной страницы)' : 'Не удалось получить текст сайта — проверьте, что главная страница открывается. Бот пока отвечает по базе знаний.', $txt !== '' ? 'ok' : 'err');
        redirect('/admin/settings#ai');
    } elseif ($action === 'ai_test') {
        require_once dirname(__DIR__) . '/lib/ai.php';
        $r = ai_test();
        if ($r['ok']) {
            flash('ИИ ответил (' . $r['provider'] . '): ' . mb_substr($r['text'], 0, 300), 'ok');
        } else {
            flash('ИИ не ответил. ' . mb_substr(implode(' | ', $r['errors']), 0, 400), 'err');
        }
        redirect('/admin/settings#ai');
    } elseif ($action === 'smtp_save') {
        $h  = trim((string)($_POST['smtp_host'] ?? ''));
        $p  = (int)($_POST['smtp_port'] ?? 465);
        $u  = trim((string)($_POST['smtp_user'] ?? ''));
        $pw = (string)($_POST['smtp_pass'] ?? '');
        $f  = trim((string)($_POST['smtp_from'] ?? ''));
        $sec = (string)($_POST['smtp_secure'] ?? 'ssl') === 'starttls' ? 'starttls' : 'ssl';
        $en = isset($_POST['smtp_enabled']) ? '1' : '0';
        if ($en === '1' && ($h === '' || $u === '' || $pw === '')) $errors[] = 'Для включения SMTP заполните хост, логин и пароль.';
        if ($p < 1 || $p > 65535) $errors[] = 'Порт SMTP — число от 1 до 65535.';
        if ($f !== '' && !filter_var($f, FILTER_VALIDATE_EMAIL)) $errors[] = 'Адрес отправителя выглядит некорректно.';
        if (!$errors) {
            set_setting('smtp_enabled', $en);
            set_setting('smtp_host', $h);
            set_setting('smtp_port', (string)$p);
            set_setting('smtp_secure', $sec);
            set_setting('smtp_user', $u);
            set_setting('smtp_pass', $pw);
            set_setting('smtp_from', $f !== '' ? $f : 'support@aura-assistant.ru');
            flash('Настройки SMTP сохранены ✦');
            redirect('/admin/settings#smtp');
        }
    } elseif ($action === 'smtp_test') {
        if (!mail_smtp_on()) {
            $errors[] = 'Сначала включите SMTP и сохраньте хост, логин и пароль.';
        } else {
            $to = (string)setting('smtp_from', 'support@aura-assistant.ru');
            [$ok, $err] = smtp_send($to, 'Тест SMTP — ' . (string)(cfg()['brand'] ?? 'aura•sites'), verify_mail_html('Никита', '123456', rtrim((string)cfg()['site_url'], '/') . '/verify'));
            if ($ok) {
                flash('Тестовое письмо отправлено на ' . $to . ' — проверьте почту ✦');
                redirect('/admin/settings#smtp');
            }
            $errors[] = 'SMTP: ' . $err;
        }
    } elseif ($action === 'tg_test') {
        if (!tg_notify_enabled()) {
            $errors[] = 'Сначала заполните и сохраните токен бота и chat ID в блоке «Заявки и аналитика».';
        } else {
            $site = rtrim((string)(cfg()['site_url'] ?? ''), '/');
            $text = "✅ <b>Тестовое сообщение</b>\nTelegram-уведомления о заявках с сайта настроены и работают.";
            if ($site !== '') $text .= "\n" . htmlspecialchars($site, ENT_QUOTES);
            [$ok, $err] = tg_send($text);
            if ($ok) {
                flash('Тестовое сообщение отправлено — проверьте Telegram ✦');
                redirect('/admin/settings#integrations');
            }
            $hint = '';
            if (stripos($err, 'chat not found') !== false || stripos($err, 'chat_id is empty') !== false) {
                $hint = ' Откройте своего бота в Telegram, нажмите «Запустить» (/start) и напишите ему любое сообщение — бот не может писать первым. Затем повторите тест.';
            } elseif (stripos($err, 'Unauthorized') !== false) {
                $hint = ' Токен бота неверный — скопируйте его заново у @BotFather и сохраните настройки.';
            } elseif (stripos($err, 'bot was blocked') !== false) {
                $hint = ' Бот заблокирован в вашем Telegram — разблокируйте его и повторите тест.';
            }
            $errors[] = 'Telegram не принял сообщение: ' . $err . $hint;
        }
    } elseif ($action === 'docs') {
        $seller  = trim((string)($_POST['seller_full'] ?? ''));
        $address = trim((string)($_POST['seller_address'] ?? ''));
        $email   = trim((string)($_POST['seller_email'] ?? ''));
        $updated = trim((string)($_POST['docs_updated'] ?? ''));
        $vkGroup = trim((string)($_POST['vk_group_url'] ?? ''));
        if (mb_strlen($seller) > 220) $errors[] = 'Реквизиты продавца — до 220 символов.';
        if (mb_strlen($address) > 220) $errors[] = 'Адрес — до 220 символов.';
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Укажите корректный email или оставьте поле пустым.';
        if ($updated !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $updated)) $errors[] = 'Дата редакции документов — в формате ГГГГ-ММ-ДД.';
        if ($vkGroup !== '' && !preg_match('#^https?://#i', $vkGroup)) $errors[] = 'Ссылка на группу ВКонтакте должна начинаться с https://';
        if (!$errors) {
            set_setting('seller_full', $seller);
            set_setting('seller_address', $address);
            set_setting('seller_email', $email);
            set_setting('docs_updated', $updated !== '' ? $updated : date('Y-m-d'));
            set_setting('vk_group_url', $vkGroup);
            flash('Реквизиты и документы сохранены ✦');
            redirect('/admin/settings#docs');
        }
    } elseif ($action === 'blocks') {
        if (isset($_POST['blocks_reset'])) {
            set_setting('home_blocks', '');
            flash('Порядок блоков сброшен к стандартному ✦');
            redirect('/admin/settings#blocks');
        }
        $defs = array_keys(home_block_defs());
        $arr  = json_decode((string)($_POST['home_blocks'] ?? '[]'), true);
        $out  = [];
        if (is_array($arr)) {
            foreach ($arr as $id) {
                $id = (string)$id;
                if (in_array($id, $defs, true) && !in_array($id, $out, true)) $out[] = $id;
            }
        }
        foreach ($defs as $id) {
            if (!in_array($id, $out, true)) $out[] = $id;
        }
        set_setting('home_blocks', json_encode($out, JSON_UNESCAPED_UNICODE));
        flash('Порядок блоков главной сохранён ✦');
        redirect('/admin/settings#blocks');
    } elseif ($action === 'lists') {
        $parse = function (string $json, int $maxLen): array {
            $arr = json_decode($json, true);
            if (!is_array($arr)) return [];
            $out = [];
            foreach ($arr as $v) {
                $v = mb_substr(trim((string)$v), 0, $maxLen);
                if ($v !== '' && !in_array($v, $out, true)) $out[] = $v;
                if (count($out) >= 40) break;
            }
            return $out;
        };
        set_setting('cat_list', json_encode($parse((string)($_POST['cat_list'] ?? '[]'), 64), JSON_UNESCAPED_UNICODE));
        set_setting('badge_list', json_encode($parse((string)($_POST['badge_list'] ?? '[]'), 40), JSON_UNESCAPED_UNICODE));
        flash('Списки категорий и бейджей сохранены ✦');
        redirect('/admin/settings#lists');
    } elseif ($action === 'password') {
        if (!admin_is_full()) $errors[] = 'Пароль админки может менять только разработчик.';
        $cur = (string)($_POST['current'] ?? '');
        $new = (string)($_POST['new'] ?? '');
        $rep = (string)($_POST['repeat'] ?? '');
        $hash = setting('admin_password_hash', '');
        if (!$errors && (!$hash || !password_verify($cur, $hash))) $errors[] = 'Текущий пароль неверный.';
        elseif (strlen($new) < 8) $errors[] = 'Новый пароль — минимум 8 символов.';
        elseif ($new !== $rep) $errors[] = 'Новые пароли не совпадают.';
        if (!$errors) {
            set_setting('admin_password_hash', password_hash($new, PASSWORD_DEFAULT));
            flash('Пароль админки обновлён.');
            redirect('/admin/settings');
        }
    }
}

admin_header('Настройки', 'settings');
?>

<?php if ($errors): ?>
<div class="flash err"><b>Проверьте поля:</b><br><?= implode('<br>', array_map('e', $errors)) ?></div>
<?php endif; ?>

<div class="panel" id="nav">
    <div class="panel-head"><h3>Меню админки</h3><span class="muted">сворачиваемые разделы</span></div>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="nav">
        <p class="hint">Отметьте разделы, которыми пользуетесь редко — в левом меню они свернутся в компактную группу <b>«Свёрнутые разделы»</b> со стрелочкой. Одно нажатие по стрелочке — и группа развернулась. Если открыт раздел из свёрнутой группы, она раскроется сама.</p>
        <?php $navHiddenCfg = admin_nav_collapsed(); $navSecs = admin_sections(); ?>
        <div class="nav-fold-grid">
            <?php foreach (admin_nav_keys() as $navKey): $navSec = $navSecs[$navKey] ?? null; if (!$navSec || !admin_can($navKey)) continue; ?>
            <label class="nav-fold-item">
                <input type="checkbox" name="nav_hidden[]" value="<?= e($navKey) ?>"<?= in_array($navKey, $navHiddenCfg, true) ? ' checked' : '' ?>>
                <span class="nav-fold-ico" aria-hidden="true"><?= e($navSec['icon']) ?></span>
                <span class="nav-fold-name"><?= e($navSec['label']) ?></span>
            </label>
            <?php endforeach; ?>
        </div>
        <button type="submit" class="btn btn-primary" style="margin-top:14px">Сохранить меню</button>
    </form>
</div>

<div class="panel" id="blocks">
    <div class="panel-head"><h3>Блоки главной страницы</h3></div>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="blocks">
        <input type="hidden" name="home_blocks" id="homeBlocksInput" value="<?= e(json_encode(home_blocks(), JSON_UNESCAPED_UNICODE)) ?>">
        <div class="block-sorter" data-input="homeBlocksInput">
            <div class="bs-list">
                <?php $bsOrder = home_blocks(); $bsDefs = home_block_defs(); foreach ($bsOrder as $bsI => $bsId): $bsDef = $bsDefs[$bsId]; ?>
                <div class="bs-row" draggable="true" data-block="<?= e($bsId) ?>">
                    <span class="bs-grip" aria-hidden="true">⠿</span>
                    <span class="bs-num"><?= $bsI + 1 ?></span>
                    <span class="bs-ico" aria-hidden="true"><?= e($bsDef[0]) ?></span>
                    <span class="bs-name"><b><?= e($bsDef[1]) ?></b><small><?= e($bsDef[2]) ?></small></span>
                    <span class="bs-move">
                        <button type="button" class="bs-up" title="Поднять выше" aria-label="Поднять блок «<?= e($bsDef[1]) ?>»">↑</button>
                        <button type="button" class="bs-down" title="Опустить ниже" aria-label="Опустить блок «<?= e($bsDef[1]) ?>»">↓</button>
                    </span>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="bs-actions">
            <button type="submit" class="btn btn-primary">Сохранить порядок</button>
            <button type="submit" name="blocks_reset" value="1" class="btn btn-ghost">Сбросить к стандартному</button>
        </div>
    </form>
</div>

<div class="panel" id="lists">
    <div class="panel-head"><h3>Категории и бейджи</h3></div>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="lists">
        <div class="fld-row">
            <div class="fld">
                <span>Категории</span>
                <div class="chip-editor" data-input="catListInput" data-placeholder="Новая категория…" data-max="64"></div>
                <input type="hidden" name="cat_list" id="catListInput" value="<?= e(json_encode(list_setting('cat_list', category_defaults()), JSON_UNESCAPED_UNICODE)) ?>">
            </div>
            <div class="fld">
                <span>Бейджи</span>
                <div class="chip-editor" data-input="badgeListInput" data-placeholder="Новый бейдж…" data-max="40"></div>
                <input type="hidden" name="badge_list" id="badgeListInput" value="<?= e(json_encode(list_setting('badge_list', badge_defaults()), JSON_UNESCAPED_UNICODE)) ?>">
            </div>
        </div>
        <button type="submit" class="btn btn-primary">Сохранить списки</button>
    </form>
</div>

<div class="panel" id="integrations">
    <div class="panel-head"><h3>Заявки и аналитика</h3></div>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="integrations">
        <label class="fld">
            <span>Номер счётчика Яндекс.Метрики</span>
            <input type="text" name="metrika_id" maxlength="12" value="<?= e((string)setting('metrika_id', '')) ?>" placeholder="98765432">
        </label>
        <p class="hint">Создайте счётчик на <b>metrika.yandex.ru</b> для up.aura-assistant.ru и вставьте сюда его номер — код счётчика появится на сайте автоматически (вебвизор, карта кликов, отслеживание ссылок).</p>
        <div class="fld-row">
            <div class="fld">
                <span>Токен Telegram-бота</span>
                <input type="text" name="tg_bot_token" value="<?= e((string)setting('tg_bot_token', '')) ?>" placeholder="123456789:AA…">
            </div>
            <div class="fld">
                <span>Ваш chat ID (куда слать заявки)</span>
                <input type="text" name="tg_chat_id" value="<?= e((string)setting('tg_chat_id', '')) ?>" placeholder="123456789">
            </div>
        </div>
        <p class="hint">1) Создайте бота у <b>@BotFather</b> (/newbot) и скопируйте токен. 2) Узнайте свой chat ID у <b>@userinfobot</b>. 3) Напишите своему боту любое сообщение (иначе он не сможет вам писать). 4) Сохраните настройки и нажмите «Отправить тест». Каждая заявка с формы на сайте также сохраняется в «Заказы» — даже если Telegram недоступен.</p>
        <button type="submit" class="btn btn-primary">Сохранить интеграции</button>
    </form>
    <form method="post" style="margin-top:10px">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="tg_test">
        <button type="submit" class="btn btn-ghost">Отправить тестовое сообщение в Telegram</button>
    </form>
</div>

<div class="panel" id="ai">
    <div class="panel-head"><h3>ИИ и VK-бот</h3><span class="muted">бот в сообщениях сообщества ВК + автоответы в чатах сайта</span></div>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="ai_bot">
        <label class="fld" style="display:flex;align-items:center;gap:8px">
            <input type="checkbox" name="vk_bot_enabled" value="1" <?= setting('vk_bot_enabled', '0') === '1' ? 'checked' : '' ?>>
            <span>VK-бот включён (Callback API → <b>https://up.aura-assistant.ru/vk-bot.php</b>)</span>
        </label>
        <div class="fld-row">
            <label class="fld"><span>Ключ доступа ВК (сообщения сообщества)</span>
                <input type="text" name="vk_bot_token" value="<?= e((string)setting('vk_bot_token', '')) ?>" placeholder="vk1.a.…"></label>
            <label class="fld"><span>Строка подтверждения (из Callback API)</span>
                <input type="text" name="vk_bot_confirm" value="<?= e((string)setting('vk_bot_confirm', '')) ?>" placeholder="a1b2c3d4"></label>
        </div>
        <label class="fld"><span>Секретный ключ (придумайте сами и вставьте в Callback API)</span>
            <input type="text" name="vk_bot_secret" value="<?= e((string)setting('vk_bot_secret', '')) ?>" placeholder="например aura-secret-2026"></label>
        <p class="hint">В группе <b>vk.ru/aursites</b>: Управление → Сообщения → включить; Настройки → Работа с API → Callback API: адрес выше, ваш секретный ключ, типы событий <b>message_new, message_allow, message_deny</b>, версия <b>5.199</b>. Ключ доступа — там же, вкладка «Ключи доступа», право «сообщения сообщества». Команды в диалоге: «оператор» — позвать вас (бот замолчит), «бот» — вернуть ИИ.</p>
        <label class="fld"><span>Основной ИИ-провайдер</span>
            <select name="ai_provider">
                <?php $cur = (string)setting('ai_provider', 'auto');
                $opts = ['auto' => 'Авто: GigaChat → YandexGPT → Pollinations (без ключа)',
                         'gigachat' => 'GigaChat (Сбер) — бесплатно, работает в РФ ✦ рекомендую',
                         'yandexgpt' => 'YandexGPT Lite — работает в РФ',
                         'pollinations' => 'Pollinations — без ключа (резерв)'];
                foreach ($opts as $k => $label): ?>
                <option value="<?= e($k) ?>" <?= $cur === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select></label>
        <label class="fld"><span>GigaChat — Authorization key (developers.sber.ru → GigaChat API → «для физических лиц», бесплатно)</span>
            <input type="text" name="ai_gigachat_key" value="<?= e((string)setting('ai_gigachat_key', '')) ?>" placeholder="Basic-ключ (длинная строка)"></label>
        <div class="fld-row">
            <label class="fld"><span>YandexGPT — Api-ключ (Yandex Cloud)</span>
                <input type="text" name="ai_yandex_key" value="<?= e((string)setting('ai_yandex_key', '')) ?>" placeholder="AQVN…"></label>
            <label class="fld"><span>YandexGPT — Folder ID (каталог)</span>
                <input type="text" name="ai_yandex_folder" value="<?= e((string)setting('ai_yandex_folder', '')) ?>" placeholder="b1g…"></label>
        </div>
        <label class="fld" style="display:flex;align-items:center;gap:8px">
            <input type="checkbox" name="ai_site_chat" value="1" <?= setting('ai_site_chat', '0') === '1' ? 'checked' : '' ?>>
            <span>ИИ автоответы в чатах сайта (от имени «Аура • ИИ», пока вы не ответили лично)</span>
        </label>
        <label class="fld"><span>Системный промпт (пусто = встроенный: правила, факты, цены от 990/1990/2990 ₽, контакты, типовые ответы)</span>
            <textarea name="ai_prompt" rows="4" placeholder="Ты — Аура, помощник студии aura•sites…"><?= e((string)setting('ai_prompt', '')) ?></textarea></label>
        <p class="hint">К любому промпту автоматически добавляется главная цель: <b>проконсультировать → привести к заказу</b>. Не знает ответа — бот аккуратно отправляет к мастеру. Когда клиент готов заказать — бот направляет его к вам и шлёт <b>уведомление в Telegram</b> (не чаще раза в 6 часов на диалог; Telegram настраивается во вкладке «Интеграции»). В чатах сайта дополнительно появляется внутренняя заметка «клиент готов к заказу».</p>
        <label class="fld"><span>База знаний бота: «В: вопрос» → «О: мини-ответ». Бот подберёт подходящие пары и развернёт мини-ответ в подробный</span>
            <textarea name="ai_kb" rows="10" placeholder="В: Сколько стоит сайт с нуля?&#10;О: От 2 990 ₽, 1–3 дня."><?= e(ai_kb_get()) ?></textarea></label>
        <p class="hint">Формат: строка «В: вопрос», с новой строки «О: короткий ответ», между парами — пустая строка. Сохраняется также в файл <b>data/ai-kb.txt</b> — можно править прямо по FTP. Пустое поле = встроенная база (цены, сроки, заказ, демо, хостинг…).</p>
        <label class="fld" style="display:flex;align-items:center;gap:8px">
            <input type="checkbox" name="ai_site_analysis" value="1" <?= setting('ai_site_analysis', '1') === '1' ? 'checked' : '' ?>>
            <span>Анализировать сайт: бот читает главную страницу (витрина, работы, цены) и отвечает по ней. Кэш обновляется каждые 6 часов</span>
        </label>
        <button type="submit" class="btn btn-primary">Сохранить ИИ и VK-бот</button>
    </form>
    <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:10px">
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="ai_test">
            <button type="submit" class="btn btn-ghost">Проверить ИИ (тестовый запрос)</button>
        </form>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="ai_site_refresh">
            <button type="submit" class="btn btn-ghost">Обновить кэш сайта сейчас</button>
        </form>
    </div>
</div>

<div class="panel" id="livechat">
    <div class="panel-head"><h3>Онлайн-чат на сайте</h3><span class="muted">кнопка в правом нижнем углу · консультирует ИИ · диалоги в разделе «Онлайн-чат»</span></div>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="livechat_settings">
        <label class="fld" style="display:flex;align-items:center;gap:8px">
            <input type="checkbox" name="livechat_enabled" value="1" <?= setting('livechat_enabled', '1') === '1' ? 'checked' : '' ?>>
            <span>Онлайн-чат включён (аккуратная кнопка видна на всех страницах сайта)</span>
        </label>
        <label class="fld" style="display:flex;align-items:center;gap:8px">
            <input type="checkbox" name="livechat_ai" value="1" <?= setting('livechat_ai', '1') === '1' ? 'checked' : '' ?>>
            <span>ИИ отвечает клиентам (GigaChat / YandexGPT — ключи из блока «ИИ и VK-бот»)</span>
        </label>
        <label class="fld"><span>Приветствие (пусто = стандартное)</span>
            <input type="text" name="livechat_greet" value="<?= e((string)setting('livechat_greet', '')) ?>" placeholder="Здравствуйте! Я Аура — ИИ-помощник aura•sites…"></label>
        <label class="fld"><span>Быстрые кнопки — по одной на строке (пусто = стандартные)</span>
            <textarea name="livechat_chips" rows="4" placeholder="Сколько стоит сайт?&#10;Показать работы&#10;Хочу сайт под свой бизнес"><?= e((string)setting('livechat_chips', '')) ?></textarea></label>
        <p class="hint">Новые сообщения клиентов приходят вам в <b>Telegram</b> (бот и chat ID настраиваются в блоке «Заявки и аналитика»). Когда клиент готов заказать, ИИ предлагает оставить заявку прямо в чате или написать в Telegram/ВК. Отвечать клиентам — в разделе <a href="/admin/livechat">Онлайн-чат</a>.</p>
        <button type="submit" class="btn btn-primary">Сохранить онлайн-чат</button>
    </form>
</div>

<div class="panel" id="smtp">
    <div class="panel-head"><h3>Почта (SMTP)</h3></div>
    <form method="post">
        <?= csrf_field() ?><input type="hidden" name="action" value="smtp_save">
        <label class="fld checkbox" style="padding-top:0"><input type="checkbox" name="smtp_enabled" value="1" <?= setting('smtp_enabled', '0') === '1' ? 'checked' : '' ?>><span>Требовать подтверждение почты при регистрации</span></label>
        <div class="fld-row">
            <label class="fld"><span>SMTP-хост</span><input type="text" name="smtp_host" value="<?= e((string)setting('smtp_host', '')) ?>" placeholder="smtp.example.ru"></label>
            <label class="fld"><span>Порт</span><input type="number" name="smtp_port" value="<?= e((string)setting('smtp_port', '465')) ?>" placeholder="465"></label>
        </div>
        <div class="fld-row">
            <label class="fld"><span>Шифрование</span><select name="smtp_secure"><option value="ssl" <?= setting('smtp_secure', 'ssl') === 'ssl' ? 'selected' : '' ?>>SSL (обычно порт 465)</option><option value="starttls" <?= setting('smtp_secure', 'ssl') === 'starttls' ? 'selected' : '' ?>>STARTTLS (обычно порт 587)</option></select></label>
            <label class="fld"><span>Адрес отправителя</span><input type="email" name="smtp_from" value="<?= e((string)setting('smtp_from', 'support@aura-assistant.ru')) ?>" placeholder="support@aura-assistant.ru"></label>
        </div>
        <div class="fld-row">
            <label class="fld"><span>Логин SMTP</span><input type="text" name="smtp_user" value="<?= e((string)setting('smtp_user', '')) ?>" placeholder="support@aura-assistant.ru" autocomplete="off"></label>
            <label class="fld"><span>Пароль SMTP</span><input type="password" name="smtp_pass" value="<?= e((string)setting('smtp_pass', '')) ?>" autocomplete="new-password"></label>
        </div>
        <button class="btn btn-primary" type="submit">Сохранить SMTP</button>
    </form>
    <form method="post" style="margin-top:10px">
        <?= csrf_field() ?><input type="hidden" name="action" value="smtp_test">
        <button type="submit" class="btn btn-ghost">Отправить тестовое письмо</button>
    </form>
</div>

<div class="panel" id="docs">
    <div class="panel-head"><h3>Документы и реквизиты</h3></div>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="docs">
        <label class="fld">
            <span>Продавец / оператор (ФИО, статус, ИНН)</span>
            <input type="text" name="seller_full" maxlength="220" value="<?= e(seller_full()) ?>" placeholder="Иванов Иван Иванович, самозанятый, ИНН 123456789012">
        </label>
        <div class="fld-row">
            <div class="fld">
                <span>Адрес (необязательно)</span>
                <input type="text" name="seller_address" maxlength="220" value="<?= e(seller_address()) ?>" placeholder="Город, регион — если хотите указать">
            </div>
            <div class="fld">
                <span>Email для обращений (необязательно)</span>
                <input type="text" name="seller_email" value="<?= e(seller_email()) ?>" placeholder="mail@example.ru">
            </div>
        </div>
        <div class="fld-row">
            <div class="fld">
                <span>Дата редакции документов</span>
                <input type="date" name="docs_updated" value="<?= e((string)setting('docs_updated', date('Y-m-d'))) ?>">
            </div>
            <div class="fld">
                <span>Ссылка на сообщество ВКонтакте (иконка и контакты)</span>
                <input type="text" name="vk_group_url" value="<?= e(vk_group_url()) ?>" placeholder="https://vk.ru/aurasites">
            </div>
        </div>
        <button type="submit" class="btn btn-primary">Сохранить реквизиты</button>
    </form>
</div>

<div class="cols">
    <div class="panel">
        <div class="panel-head"><h3>Связь, пауза и оформление</h3></div>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="general">
            <label class="fld">
                <span>ВКонтакте — личка (сюда ведут кнопки «Купить»)</span>
                <input type="text" name="vk_url" value="<?= e(vk_url()) ?>" placeholder="https://vk.ru/alvaroh">
            </label>
            <label class="fld">
                <span>Telegram — личные сообщения (заказы)</span>
                <input type="text" name="tg_url" value="<?= e(tg_url()) ?>" placeholder="@aurasites">
            </label>
            <label class="fld">
                <span>Telegram-канал с новостями</span>
                <input type="text" name="tg_channel_url" value="<?= e(tg_channel_url()) ?>" placeholder="@aurasite">
            </label>
            <label class="fld">
                <span>Текст баннера при паузе продаж</span>
                <input type="text" name="pause_message" maxlength="160" value="<?= e(pause_message()) ?>">
            </label>
            <label class="fld checkbox ny-check">
                <input type="checkbox" name="ny_mode" <?= ny_enabled() ? 'checked' : '' ?>>
                <span>🎄 Новогоднее оформление сайта</span>
            </label>
            <button type="submit" class="btn btn-primary">Сохранить</button>
        </form>
    </div>

    <div class="panel">
        <div class="panel-head"><h3>Пароль админки</h3><span class="muted">резервный вход</span></div>
        <?php if (admin_is_full()): ?>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="password">
            <label class="fld"><span>Текущий пароль</span><input type="password" name="current" required autocomplete="current-password"></label>
            <label class="fld"><span>Новый пароль (мин. 8 символов)</span><input type="password" name="new" required minlength="8" autocomplete="new-password"></label>
            <label class="fld"><span>Повторите новый</span><input type="password" name="repeat" required minlength="8" autocomplete="new-password"></label>
            <button type="submit" class="btn btn-primary">Сменить пароль</button>
        </form>
        <?php else: ?>
        <p class="hint">Сменить резервный пароль может только разработчик.</p>
        <?php endif; ?>
    </div>
</div>

<?php admin_footer(); ?>
