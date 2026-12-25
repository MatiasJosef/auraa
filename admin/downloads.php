<?php
declare(strict_types=1);
require_once __DIR__ . '/partials.php';
require_once dirname(__DIR__) . '/lib/dist.php';
require_admin();

/**
 * «Выдача сайтов» — архивы из /dist и одноразовые ключи.
 * Ссылка для клиента: /dist/<slug>-<key>
 */

/* ---------- отдача архива админу (без списания ключа) ---------- */
if (isset($_GET['file'])) {
    $pkg = dist_package((string)$_GET['file']);
    if (!$pkg) {
        http_response_code(404);
        exit('Сайт не найден в /dist.');
    }
    $zip = dist_ensure_zip($pkg);
    if (!$zip['ok'] || !is_file((string)$pkg['zip'])) {
        http_response_code(500);
        exit(e($zip['msg']));
    }
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    @set_time_limit(0);
    $name = (string)$pkg['slug'] . '.zip';
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $name . '"');
    header('Content-Length: ' . (string)filesize((string)$pkg['zip']));
    header('Cache-Control: no-store');
    readfile((string)$pkg['zip']);
    exit;
}

/* ---------- действия ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'create_key') {
        $slug = trim((string)($_POST['slug'] ?? ''));
        $userQuery = trim((string)($_POST['user'] ?? ''));
        $userId = 0;
        if ($userQuery !== '') {
            $u = acc_find_user($userQuery);
            if (!$u) {
                flash('Пользователь «' . $userQuery . '» не найден. Проверьте ID или email.', 'err');
                redirect('/admin/downloads');
            }
            $userId = (int)$u['id'];
        }
        $issue = dist_issue([
            'slug'        => $slug,
            'user_id'     => $userId,
            'purchase_id' => (int)($_POST['purchase_id'] ?? 0),
            'thread_id'   => (int)($_POST['thread_id'] ?? 0),
            'days'        => (int)($_POST['days'] ?? 30),
            'max_uses'    => (int)($_POST['max_uses'] ?? 1),
            'note'        => (string)($_POST['note'] ?? ''),
            'created_by'  => (function_exists('chat_staff_identity') ? chat_staff_identity()['name'] : 'admin'),
        ]);
        if (!$issue['ok']) {
            flash($issue['error'], 'err');
            redirect('/admin/downloads');
        }
        flash('✦ Ключ выпущен. Ссылка для клиента: ' . $issue['link'], 'ok');
        redirect('/admin/downloads?new=' . (int)$issue['row']['id']);
    }

    if ($action === 'rebuild') {
        $r = dist_rebuild_zip((string)($_POST['slug'] ?? ''));
        flash(($r['ok'] ? '✦ ' : '') . $r['msg'], $r['ok'] ? 'ok' : 'err');
        redirect('/admin/downloads');
    }

    if ($action === 'revoke') {
        dist_key_revoke((int)($_POST['id'] ?? 0));
        flash('Ключ отозван — ссылка больше не откроет скачивание.', 'warn');
        redirect('/admin/downloads');
    }

    if ($action === 'delete') {
        dist_key_delete((int)($_POST['id'] ?? 0));
        flash('Ключ и его журнал скачиваний удалены.', 'warn');
        redirect('/admin/downloads');
    }

    redirect('/admin/downloads');
}

/* ---------- данные ---------- */
$packages = dist_packages(true);
$q        = trim((string)($_GET['q'] ?? ''));
$keys     = dist_keys_all(500, $q);
$stats    = dist_stats();
$newKey   = null;
if (isset($_GET['new'])) {
    $st = db()->prepare('SELECT * FROM dist_keys WHERE id = ? LIMIT 1');
    $st->execute([(int)$_GET['new']]);
    $newKey = $st->fetch() ?: null;
}
$demoDirs = dirname(__DIR__) . '/demo';

admin_header('Выдача сайтов', 'downloads');
?>

<div class="stat-grid">
    <div class="stat-card"><b><?= (int)$stats['packages'] ?></b><span>сайтов в /dist</span></div>
    <div class="stat-card"><b><?= (int)$stats['keys'] ?></b><span>ключей выпущено</span></div>
    <div class="stat-card"><b><?= (int)$stats['active'] ?></b><span>активных ключей</span></div>
    <div class="stat-card"><b><?= (int)$stats['downloads'] ?></b><span>скачиваний</span></div>
</div>

<?php if ($newKey): $newLink = dist_key_link($newKey); ?>
<div class="panel" style="border-color:rgba(52,211,153,.35);background:linear-gradient(180deg,rgba(52,211,153,.06),transparent)">
    <div class="panel-head"><h3>✦ Ключ создан</h3></div>
    <p class="hint">Скопируйте ссылку и отправьте клиенту в чате, Telegram или ВКонтакте. Одна ссылка = один сайт.</p>
    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-top:12px">
        <input type="text" readonly value="<?= e($newLink) ?>" style="flex:1;min-width:260px;height:44px;padding:0 12px;border-radius:10px;border:1px solid rgba(255,255,255,.13);background:#0b0b14;color:#e9e9f6;font:600 13px/1 ui-monospace,Menlo,Consolas,monospace" onclick="this.select()">
        <button type="button" class="btn btn-primary btn-sm" data-copy="<?= e($newLink) ?>">Копировать ссылку</button>
        <a class="btn btn-ghost btn-sm" href="<?= e($newLink) ?>" target="_blank" rel="noopener">Открыть</a>
    </div>
    <p class="hint" style="margin-top:10px">Сайт: <b><?= e((string)$newKey['title']) ?></b> · ключ <code><?= e((string)$newKey['key_code']) ?></code> · скачиваний: <?= (int)$newKey['max_uses'] ?> · действует до: <?= (string)$newKey['expires_at'] !== '' ? e(ru_date(substr((string)$newKey['expires_at'], 0, 10))) : 'бессрочно' ?></p>
</div>
<?php endif; ?>

<div class="panel">
    <div class="panel-head"><h3>Сайты в /dist <span class="muted">(<?= count($packages) ?>)</span></h3></div>
    <p class="hint">Чистые исходники для клиента: <code>index.html</code>, <code>assets/css</code>, <code>assets/js</code>, <code>img</code>, шрифты. В футере — маленький логотип aura•sites с подсказкой. Прямой доступ к папке закрыт, архив отдаётся только по ключу.</p>
    <?php if (!$packages): ?>
        <div class="empty-adm"><span>✦</span><p>В папке <code>/dist</code> нет сайтов. Загрузите папку с <code>index.html</code> — она появится здесь.</p></div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="tbl">
            <thead><tr><th>Сайт</th><th>Состав</th><th>Архив</th><th>Обновлён</th><th style="text-align:right">Действия</th></tr></thead>
            <tbody>
            <?php foreach ($packages as $pkg): ?>
                <tr>
                    <td>
                        <b class="td-title"><?= e((string)$pkg['title']) ?></b>
                        <div class="td-sub"><code>/dist/<?= e((string)$pkg['slug']) ?>/</code></div>
                    </td>
                    <td class="td-sub"><?= (int)$pkg['files'] ?> файлов · <?= e(dist_format_size((int)$pkg['bytes'])) ?></td>
                    <td>
                        <?php if ((int)$pkg['zip_size'] > 0): ?>
                            <code><?= e(dist_format_size((int)$pkg['zip_size'])) ?></code>
                        <?php else: ?>
                            <span class="g-pill warn">нет архива</span>
                        <?php endif; ?>
                    </td>
                    <td class="td-sub"><?= (int)$pkg['mtime'] > 0 ? date('d.m.Y H:i', (int)$pkg['mtime']) : '—' ?></td>
                    <td class="td-actions">
                        <?php if (is_dir($demoDirs . '/' . $pkg['slug'])): ?>
                            <a class="btn btn-ghost btn-sm" href="/demo/<?= e((string)$pkg['slug']) ?>/" target="_blank" rel="noopener">Демо ↗</a>
                        <?php endif; ?>
                        <a class="btn btn-ghost btn-sm" href="/admin/downloads?file=<?= e(rawurlencode((string)$pkg['slug'])) ?>">Скачать</a>
                        <form method="post" class="inline">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="rebuild">
                            <input type="hidden" name="slug" value="<?= e((string)$pkg['slug']) ?>">
                            <button class="btn btn-ghost btn-sm" type="submit" title="Пересобрать zip из актуальных исходников">Пересобрать</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<div class="panel">
    <div class="panel-head"><h3>Выпустить одноразовый ключ</h3></div>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create_key">
        <div class="fld-row">
            <label class="fld">
                <span>Сайт из /dist</span>
                <select name="slug" class="acc-adm-select" required>
                    <option value="">— выберите сайт —</option>
                    <?php foreach ($packages as $pkg): ?>
                        <option value="<?= e((string)$pkg['slug']) ?>"><?= e((string)$pkg['title']) ?> · <?= (int)$pkg['files'] ?> файлов</option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="fld">
                <span>Клиент: ID или email (необязательно)</span>
                <input type="text" name="user" placeholder="например, 12 или client@mail.ru">
                <small class="hint" style="display:block;margin-top:6px">Если указать — ключ будет привязан к аккаунту клиента.</small>
            </label>
        </div>
        <div class="fld-row">
            <label class="fld">
                <span>Покупка № (необязательно)</span>
                <input type="number" name="purchase_id" min="0" placeholder="например, 14">
            </label>
            <label class="fld">
                <span>Чат № (необязательно)</span>
                <input type="number" name="thread_id" min="0" placeholder="например, 7">
            </label>
        </div>
        <div class="fld-row">
            <label class="fld">
                <span>Срок действия</span>
                <select name="days" class="acc-adm-select">
                    <option value="7">7 дней</option>
                    <option value="30" selected>30 дней</option>
                    <option value="90">90 дней</option>
                    <option value="0">бессрочно</option>
                </select>
            </label>
            <label class="fld">
                <span>Скачиваний по ключу</span>
                <select name="max_uses" class="acc-adm-select">
                    <option value="1" selected>1 — одноразовый</option>
                    <option value="2">2</option>
                    <option value="3">3</option>
                    <option value="5">5</option>
                </select>
            </label>
        </div>
        <label class="fld">
            <span>Комментарий (необязательно)</span>
            <input type="text" name="note" maxlength="500" placeholder="например, клиент Иван · заказ A-1042">
        </label>
        <p class="hint">После выпуска появится готовая ссылка вида <code>/dist/wedding-k7m3p9q2x4tz</code>. Её можно отправить в чат, Telegram или ВКонтакте.</p>
        <button class="btn btn-primary" type="submit">✦ Выпустить ключ</button>
    </form>
</div>

<div class="panel">
    <div class="panel-head">
        <h3>Ключи <span class="muted">(<?= count($keys) ?>)</span></h3>
        <form method="get" class="inline" style="display:flex;gap:6px">
            <input type="text" name="q" value="<?= e($q) ?>" placeholder="поиск по ключу или сайту" style="height:34px;padding:0 10px;border-radius:9px;border:1px solid rgba(255,255,255,.12);background:#0b0b14;color:#e9e9f6;font-size:12.5px">
            <button class="btn btn-ghost btn-sm" type="submit">Найти</button>
        </form>
    </div>
    <?php if (!$keys): ?>
        <div class="empty-adm"><span>✦</span><p>Ключей пока нет. Выпустите первый в форме выше — или выдайте сайт прямо в чате / покупке.</p></div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="tbl">
            <thead><tr><th>Ключ</th><th>Сайт</th><th>Клиент / привязка</th><th>Создан</th><th>Скачиваний</th><th>Статус</th><th style="text-align:right">Действия</th></tr></thead>
            <tbody>
            <?php foreach ($keys as $k):
                $link = dist_key_link($k);
                $st = dist_status_view($k);
                $user = (int)$k['user_id'] > 0 ? acc_user_by_id((int)$k['user_id']) : null;
                $bind = [];
                if ($user) $bind[] = (string)$user['email'];
                if ((int)$k['purchase_id'] > 0) $bind[] = 'покупка #' . (int)$k['purchase_id'];
                if ((int)$k['thread_id'] > 0) $bind[] = 'чат #' . (int)$k['thread_id'];
                if ((int)$k['order_id'] > 0) $bind[] = 'заказ #' . (int)$k['order_id'];
            ?>
                <tr>
                    <td><code><?= e((string)$k['key_code']) ?></code><div class="td-sub"><a href="<?= e($link) ?>" target="_blank" rel="noopener">открыть ссылку ↗</a></div></td>
                    <td><b class="td-title"><?= e((string)$k['title']) ?></b><div class="td-sub">/dist/<?= e((string)$k['slug']) ?>/</div></td>
                    <td class="td-sub"><?= $bind ? e(implode(' · ', $bind)) : '—' ?><?php if ((string)$k['note'] !== ''): ?><div><?= e((string)$k['note']) ?></div><?php endif; ?></td>
                    <td class="td-sub"><?= e(ru_date(substr((string)$k['created_at'], 0, 10))) ?><div><?= e(substr((string)$k['created_at'], 11, 5)) ?></div></td>
                    <td><b><?= (int)$k['uses'] ?> / <?= (int)$k['max_uses'] ?></b><div class="td-sub"><?= (string)$k['expires_at'] !== '' ? 'до ' . e(ru_date(substr((string)$k['expires_at'], 0, 10))) : 'бессрочно' ?></div></td>
                    <td><span class="g-pill <?= e($st['class']) ?>"><?= e($st['label']) ?></span></td>
                    <td class="td-actions">
                        <button type="button" class="btn btn-ghost btn-sm" data-copy="<?= e($link) ?>">Копировать</button>
                        <?php if ($st['label'] === 'активен'): ?>
                        <form method="post" class="inline" data-confirm="Отозвать ключ? Ссылка перестанет работать.">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="revoke">
                            <input type="hidden" name="id" value="<?= (int)$k['id'] ?>">
                            <button class="btn btn-ghost btn-sm" type="submit">Отозвать</button>
                        </form>
                        <?php endif; ?>
                        <form method="post" class="inline" data-confirm="Удалить ключ и журнал скачиваний?">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int)$k['id'] ?>">
                            <button class="btn btn-danger btn-sm" type="submit">×</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<script>
document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-copy]');
    if (!b) return;
    var text = b.getAttribute('data-copy') || '';
    var done = function () {
        var old = b.textContent;
        b.textContent = 'Скопировано ✓';
        setTimeout(function () { b.textContent = old; }, 1500);
    };
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(done, function () {});
    }
});
</script>

<?php admin_footer(); ?>
