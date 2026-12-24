<?php
declare(strict_types=1);
require_once __DIR__ . '/partials.php';
require_once dirname(__DIR__) . '/lib/vkbot.php';
require_admin();
vkbot_schema();

$errors = [];
$testResult = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'vk') {
        $token   = trim((string)($_POST['group_token'] ?? ''));
        $confirm = trim((string)($_POST['confirm_code'] ?? ''));
        $secret  = trim((string)($_POST['secret'] ?? ''));
        if (isset($_POST['enabled']) && $token === '') $errors[] = 'Чтобы включить бота, сначала укажите токен сообщества.';
        if (!$errors) {
            set_setting('vkbot_enabled', isset($_POST['enabled']) ? '1' : '0');
            set_setting('vkbot_group_token', $token);
            set_setting('vkbot_confirm_code', $confirm);
            set_setting('vkbot_secret', $secret);
            flash(isset($_POST['enabled']) ? 'Бот включён ✦ Не забудьте подтвердить адрес в настройках Callback API.' : 'Настройки подключения сохранены. Бот выключен.');
            redirect('/admin/vkbot');
        }
    } elseif ($action === 'ai') {
        $provider = (string)($_POST['provider'] ?? 'pollinations');
        if (!isset(vkbot_providers()[$provider])) $provider = 'pollinations';
        $model = trim((string)($_POST['model'] ?? ''));
        $curl  = trim((string)($_POST['custom_url'] ?? ''));
        if ($provider === 'custom' && $curl !== '' && !preg_match('#^https?://#i', $curl)) $errors[] = 'Адрес своего API должен начинаться с https://';
        if (!$errors) {
            set_setting('vkbot_provider', $provider);
            set_setting('vkbot_api_key', trim((string)($_POST['api_key'] ?? '')));
            set_setting('vkbot_model', $model);
            set_setting('vkbot_custom_url', $curl);
            flash('Настройки ИИ сохранены ✦ Проверьте работу кнопкой «Тест ответа» ниже.');
            redirect('/admin/vkbot#test');
        }
    } elseif ($action === 'messages') {
        $hours = max(1, min(72, (int)($_POST['pause_hours'] ?? 6)));
        set_setting('vkbot_greeting', trim((string)($_POST['greeting'] ?? '')));
        set_setting('vkbot_fallback', trim((string)($_POST['fallback'] ?? '')));
        set_setting('vkbot_pause_hours', (string)$hours);
        set_setting('vkbot_human_words', trim((string)($_POST['human_words'] ?? '')));
        flash('Сообщения бота сохранены ✦');
        redirect('/admin/vkbot#messages');
    } elseif ($action === 'kb') {
        $kb = trim((string)($_POST['kb'] ?? ''));
        if (mb_strlen($kb) > 60000) $errors[] = 'База знаний слишком большая — до 60 000 символов.';
        if (!$errors) {
            set_setting('vkbot_kb', $kb);
            flash('База знаний сохранена ✦ Бот сразу использует новые ответы.');
            redirect('/admin/vkbot#kb');
        }
    } elseif ($action === 'kb_reset') {
        set_setting('vkbot_kb', '');
        flash('База знаний сброшена к стандартной ✦');
        redirect('/admin/vkbot#kb');
    } elseif ($action === 'test') {
        $q = trim((string)($_POST['question'] ?? ''));
        if ($q === '') $errors[] = 'Напишите тестовый вопрос.';
        else {
            [$answer, $provider, $aiErr] = vkbot_answer($q, []);
            $testResult = ['q' => $q, 'answer' => $answer, 'provider' => $provider, 'err' => $aiErr];
        }
    } elseif ($action === 'check_token') {
        [$ok, $info] = vkbot_check_token();
        flash($info, $ok ? 'ok' : 'err');
        redirect('/admin/vkbot');
    } elseif ($action === 'resume') {
        vkbot_peer_resume((int)($_POST['peer_id'] ?? 0));
        flash('Бот снова отвечает в этом диалоге ✦');
        redirect('/admin/vkbot#log');
    } elseif ($action === 'clear_log') {
        db()->exec('DELETE FROM vkbot_log');
        flash('Журнал очищен.');
        redirect('/admin/vkbot#log');
    }
}

$providers = vkbot_providers();
$curProvider = vkbot_cfg('provider');
$webhookUrl = rtrim((string)(cfg()['site_url'] ?? ''), '/') . '/vkbot.php';

$log = db()->query('SELECT * FROM vkbot_log ORDER BY id DESC LIMIT 40')->fetchAll();
$paused = db()->query('SELECT * FROM vkbot_peers WHERE paused_until > \'' . date('Y-m-d H:i:s') . '\' ORDER BY paused_until DESC')->fetchAll();

admin_header('VK-бот', 'vkbot');
?>

<?php if ($errors): ?>
<div class="flash err"><b>Проверьте поля:</b><br><?= implode('<br>', array_map('e', $errors)) ?></div>
<?php endif; ?>

<div class="panel">
    <div class="panel-head"><h3>Как подключить бота к группе ВКонтакте</h3><span class="muted">5 минут, всё бесплатно</span></div>
    <ol class="hint" style="line-height:1.9;padding-left:20px;margin:0">
        <li>В группе: <b>Управление → Сообщения</b> — включите «Сообщения сообщества».</li>
        <li><b>Управление → Настройки → Работа с API → Ключи доступа</b>: создайте ключ с правом «Сообщения сообщества» и вставьте его ниже.</li>
        <li>Там же вкладка <b>Callback API</b>: версия API <b>5.199</b>, адрес сервера <code><?= e($webhookUrl) ?></code>. Придумайте и впишите «Секретный ключ» (тот же — в поле ниже), скопируйте «Код подтверждения» в поле ниже и нажмите «Подтвердить».</li>
        <li>Вкладка <b>Типы событий</b>: отметьте «Входящие сообщения» (message_new), «Исходящие сообщения» (message_reply — бот замолкает, когда вы отвечаете вручную) и «Разрешение на получение сообщений» (message_allow).</li>
        <li>Сохраните настройки здесь, включите бота и напишите в группу с другого аккаунта — бот ответит.</li>
    </ol>
    <p class="hint" style="margin-top:10px">Хостинг должен разрешать исходящие HTTPS-запросы (api.vk.com и сервис ИИ). Если ИИ недоступен, бот всё равно отвечает по базе знаний.</p>
</div>

<div class="panel" id="vk">
    <div class="panel-head"><h3>Подключение ВКонтакте</h3><span class="muted"><?= vkbot_enabled() ? 'бот включён' : 'бот выключен' ?></span></div>
    <form method="post">
        <?= csrf_field() ?><input type="hidden" name="action" value="vk">
        <label class="fld checkbox" style="padding-top:0"><input type="checkbox" name="enabled" value="1" <?= vkbot_cfg('enabled') === '1' ? 'checked' : '' ?>><span>Бот включён — отвечает в сообщениях сообщества</span></label>
        <label class="fld"><span>Ключ доступа сообщества (токен с правом «Сообщения сообщества»)</span><input type="password" name="group_token" value="<?= e(vkbot_cfg('group_token')) ?>" autocomplete="new-password" placeholder="vk1.a...."></label>
        <div class="fld-row">
            <label class="fld"><span>Код подтверждения (из вкладки Callback API)</span><input type="text" name="confirm_code" value="<?= e(vkbot_cfg('confirm_code')) ?>" placeholder="например, 4f7c2a91"></label>
            <label class="fld"><span>Секретный ключ (придумайте сами, тот же в Callback API)</span><input type="text" name="secret" value="<?= e(vkbot_cfg('secret')) ?>" placeholder="любая строка, например aura-bot-2026"></label>
        </div>
        <button class="btn btn-primary" type="submit">Сохранить подключение</button>
    </form>
    <form method="post" style="margin-top:10px">
        <?= csrf_field() ?><input type="hidden" name="action" value="check_token">
        <button class="btn btn-ghost" type="submit">Проверить токен</button>
    </form>
</div>

<div class="panel" id="ai">
    <div class="panel-head"><h3>ИИ для развёрнутых ответов</h3><span class="muted">все варианты бесплатные</span></div>
    <form method="post">
        <?= csrf_field() ?><input type="hidden" name="action" value="ai">
        <label class="fld"><span>Провайдер</span>
            <select name="provider">
                <?php foreach ($providers as $key => $p): ?>
                <option value="<?= e($key) ?>" <?= $curProvider === $key ? 'selected' : '' ?>><?= e($p[0]) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <div class="fld-row">
            <label class="fld"><span>API-ключ (если нужен)</span><input type="password" name="api_key" value="<?= e(vkbot_cfg('api_key')) ?>" autocomplete="new-password" placeholder="для Pollinations не нужен"></label>
            <label class="fld"><span>Модель (пусто = по умолчанию)</span><input type="text" name="model" value="<?= e(vkbot_cfg('model')) ?>" placeholder="<?= e($providers[$curProvider][2] ?? '') ?>"></label>
        </div>
        <label class="fld"><span>Адрес своего API (только для варианта «Свой OpenAI-совместимый API»)</span><input type="text" name="custom_url" value="<?= e(vkbot_cfg('custom_url')) ?>" placeholder="https://.../v1/chat/completions"></label>
        <button class="btn btn-primary" type="submit">Сохранить настройки ИИ</button>
    </form>
    <div class="hint" style="margin-top:12px;line-height:1.8">
        <?php foreach ($providers as $p): ?><b><?= e($p[0]) ?></b> — <?= e($p[1]) ?><br><?php endforeach; ?>
    </div>
</div>

<div class="panel" id="messages">
    <div class="panel-head"><h3>Сообщения бота</h3></div>
    <form method="post">
        <?= csrf_field() ?><input type="hidden" name="action" value="messages">
        <label class="fld"><span>Приветствие (первое сообщение / «привет» / разрешение сообщений)</span><textarea name="greeting" rows="3"><?= e(vkbot_cfg('greeting')) ?></textarea></label>
        <label class="fld"><span>Запасной ответ (если ИИ недоступен и база знаний не помогла)</span><textarea name="fallback" rows="2"><?= e(vkbot_cfg('fallback')) ?></textarea></label>
        <div class="fld-row">
            <label class="fld"><span>Пауза после вашего ручного ответа, часов (1–72)</span><input type="number" name="pause_hours" min="1" max="72" value="<?= e(vkbot_cfg('pause_hours')) ?>"></label>
            <label class="fld"><span>Фразы «позови человека» (через запятую)</span><input type="text" name="human_words" value="<?= e(vkbot_cfg('human_words')) ?>"></label>
        </div>
        <p class="hint">Когда вы отвечаете клиенту вручную из группы, бот автоматически замолкает в этом диалоге на указанное число часов. Фраза «позови человека» тоже ставит диалог на паузу.</p>
        <button class="btn btn-primary" type="submit">Сохранить сообщения</button>
    </form>
</div>

<div class="panel" id="kb">
    <div class="panel-head"><h3>База знаний — мини-ответы</h3><span class="muted">ИИ разворачивает их в полные ответы</span></div>
    <p class="hint">Формат: строка <b>В:</b> — вопрос клиента, строка <b>О:</b> — ваш короткий ответ. Блоки разделяйте пустой строкой. ИИ дополнит мини-ответ деталями с сайта (каталог, цены, тарифы, FAQ и контакты подтягиваются автоматически на каждый ответ). Без ИИ бот отвечает сами мини-ответы.</p>
    <form method="post">
        <?= csrf_field() ?><input type="hidden" name="action" value="kb">
        <label class="fld"><span>Вопросы и мини-ответы</span><textarea name="kb" rows="16" style="min-height:320px;font-family:ui-monospace,Consolas,monospace"><?= e(vkbot_kb_text()) ?></textarea></label>
        <button class="btn btn-primary" type="submit">Сохранить базу знаний</button>
    </form>
    <form method="post" style="margin-top:10px" data-confirm="Вернуть стандартную базу знаний? Ваши правки удалятся.">
        <?= csrf_field() ?><input type="hidden" name="action" value="kb_reset">
        <button class="btn btn-ghost" type="submit">Сбросить к стандартной</button>
    </form>
</div>

<div class="panel" id="test">
    <div class="panel-head"><h3>Тест ответа</h3><span class="muted">ничего не отправляется в ВК</span></div>
    <form method="post">
        <?= csrf_field() ?><input type="hidden" name="action" value="test">
        <label class="fld"><span>Вопрос клиента</span><input type="text" name="question" value="<?= e((string)($_POST['question'] ?? 'Сколько стоит сайт и что я получу после покупки?')) ?>" placeholder="например: сколько стоит сайт?"></label>
        <button class="btn btn-primary" type="submit">Спросить бота</button>
    </form>
    <?php if ($testResult): ?>
    <div style="margin-top:14px;padding:14px 16px;border:1px solid rgba(139,92,246,.35);border-radius:12px;background:rgba(139,92,246,.07)">
        <p class="hint" style="margin:0 0 8px"><b>Вопрос:</b> <?= e($testResult['q']) ?><br><b>Ответил:</b> <?= e($testResult['provider']) ?><?= $testResult['err'] !== '' ? ' · <span style="color:#f87171">ИИ: ' . e($testResult['err']) . '</span>' : '' ?></p>
        <div style="white-space:pre-wrap;line-height:1.7"><?= e($testResult['answer']) ?></div>
    </div>
    <?php endif; ?>
</div>

<div class="panel" id="log">
    <div class="panel-head"><h3>Журнал диалогов</h3><span class="muted">последние 40 записей</span></div>
    <?php if ($paused): ?>
    <p class="hint" style="margin-top:0"><b>Бот на паузе в диалогах:</b>
        <?php foreach ($paused as $p): ?>
        <a href="https://vk.com/im?sel=<?= (int)$p['peer_id'] ?>" target="_blank" rel="noopener">id<?= (int)$p['peer_id'] ?></a> (до <?= e($p['paused_until']) ?>)
        <form method="post" style="display:inline">
            <?= csrf_field() ?><input type="hidden" name="action" value="resume"><input type="hidden" name="peer_id" value="<?= (int)$p['peer_id'] ?>">
            <button class="btn btn-ghost btn-sm" type="submit">Включить бота</button>
        </form>&nbsp;
        <?php endforeach; ?>
    </p>
    <?php endif; ?>
    <?php if (!$log): ?>
    <p class="hint">Пока пусто. Напишите в сообщения группы с другого аккаунта — переписка появится здесь.</p>
    <?php else: ?>
    <div class="table-wrap tbl-scroll">
        <table class="tbl tbl-compact">
            <tr><th>Время</th><th>Диалог</th><th>Кто</th><th>Текст</th><th>Источник</th><th>Пометка</th></tr>
            <?php foreach ($log as $row): ?>
            <tr>
                <td style="white-space:nowrap"><?= e($row['created_at']) ?></td>
                <td><?php if ((int)$row['peer_id'] > 0): ?><a href="https://vk.com/im?sel=<?= (int)$row['peer_id'] ?>" target="_blank" rel="noopener">id<?= (int)$row['peer_id'] ?></a><?php else: ?>—<?php endif; ?></td>
                <td><?= $row['dir'] === 'in' ? 'клиент' : ($row['dir'] === 'out' ? 'бот' : 'система') ?></td>
                <td><?= e(mb_substr((string)$row['text'], 0, 140)) ?><?= mb_strlen((string)$row['text']) > 140 ? '…' : '' ?></td>
                <td><?= e((string)$row['provider']) ?></td>
                <td><?= e((string)$row['note']) ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
    </div>
    <form method="post" style="margin-top:10px" data-confirm="Удалить весь журнал диалогов?">
        <?= csrf_field() ?><input type="hidden" name="action" value="clear_log">
        <button class="btn btn-ghost btn-sm" type="submit">Очистить журнал</button>
    </form>
    <?php endif; ?>
</div>

<?php admin_footer(); ?>
