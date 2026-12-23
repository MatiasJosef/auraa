<?php
declare(strict_types=1);
require_once __DIR__ . '/partials.php';
require_once dirname(__DIR__) . '/lib/guard.php';
require_admin();

/**
 * «Защита демо» — выпуск ключей (домен/поддомен + папка демо),
 * защита и снятие защиты демо-сайтов, журнал проверок.
 */

/* ---------- действия ---------- */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');
    $folder = (string)($_POST['folder'] ?? '');
    $id     = (int)($_POST['id'] ?? 0);

    if ($action === 'protect_all') {
        $res = guard_protect_all();
        $msg = 'Защищено демо: ' . $res['ok'];
        if ($res['fail']) {
            $msg .= '. Не удалось: ' . implode('; ', array_map(static fn($f) => $f[0] . ' — ' . $f[1], $res['fail']));
            flash($msg, 'warn');
        } else {
            flash('✦ Готово: ' . $msg . '. Все демо-сайты защищены ключами.', 'ok');
        }
        set_setting('guard_boot_done', '1');
        redirect('/admin/guard.php');
    }

    if ($action === 'protect') {
        $r = guard_protect($folder);
        flash($r[1], $r[0] ? 'ok' : 'err');
        redirect('/admin/guard.php');
    }

    if ($action === 'unprotect') {
        $r = guard_unprotect($folder);
        flash($r[1], $r[0] ? 'ok' : 'err');
        redirect('/admin/guard.php');
    }

    if ($action === 'key_new') {
        $key = guard_key_issue([
            'domain'   => (string)($_POST['domain'] ?? ''),
            'folder'   => (string)($_POST['folder'] ?? '*'),
            'category' => (string)($_POST['category'] ?? ''),
            'title'    => (string)($_POST['title'] ?? ''),
            'days'     => (int)($_POST['days'] ?? 0),
        ]);
        if (!$key) {
            flash('Не удалось выпустить ключ: проверьте домен (например up.aura-assistant.ru или *.aura-assistant.ru).', 'err');
            redirect('/admin/guard.php');
        }
        $msg = 'Ключ ' . $key['key_id'] . ' выпущен для ' . $key['domain'] . ' · папка: ' . ($key['folder'] === '*' ? 'все демо' : $key['folder']) . '.';
        if (!empty($_POST['apply']) && (string)$key['folder'] !== '*') {
            $r = guard_protect((string)$key['folder'], (string)$key['key_id']);
            $msg .= ' ' . $r[1];
        }
        flash('✦ ' . $msg, 'ok');
        redirect('/admin/guard.php');
    }

    if ($action === 'key_edit') {
        $key = guard_key_update_fields(
            $id,
            (string)($_POST['title'] ?? ''),
            (string)($_POST['domain'] ?? ''),
            (string)($_POST['folder'] ?? '*'),
            (string)($_POST['category'] ?? ''),
            (int)($_POST['days'] ?? 0)
        );
        if (!$key) {
            flash('Не удалось сохранить ключ: проверьте домен.', 'err');
            redirect('/admin/guard.php');
        }
        // перевыпускаем токен у демо, привязанных к этому ключу
        $re = 0;
        foreach (guard_demo_rows() as $f => $row) {
            if ((string)$row['key_id'] === (string)$key['key_id'] && (string)$row['protected_at'] !== '') {
                $r = guard_protect((string)$f);
                if ($r[0]) $re++;
            }
        }
        flash('✦ Ключ ' . $key['key_id'] . ' сохранён' . ($re ? ', демо перезащищено: ' . $re : '') . '.', 'ok');
        redirect('/admin/guard.php');
    }

    if ($action === 'key_rotate') {
        $key = guard_key_rotate($id);
        if (!$key) {
            flash('Ключ не найден.', 'err');
            redirect('/admin/guard.php');
        }
        $re = 0;
        foreach (guard_demo_rows() as $f => $row) {
            if ((string)$row['key_id'] === (string)$key['key_id'] && (string)$row['protected_at'] !== '') {
                $r = guard_protect((string)$f);
                if ($r[0]) $re++;
            }
        }
        flash('✦ Ключ ' . $key['key_id'] . ' перегенерирован. Старые копии страниц с прежним ключом теперь показывают заглушку.' . ($re ? ' Демо перезащищено: ' . $re . '.' : ''), 'ok');
        redirect('/admin/guard.php');
    }

    if ($action === 'key_toggle') {
        $key = guard_key_by_id($id);
        if ($key) {
            $new = (int)$key['status'] === 1 ? 0 : 1;
            guard_key_set_status($id, $new);
            flash($new
                ? 'Ключ ' . $key['key_id'] . ' снова активен — демо разблокируются при следующей проверке.'
                : 'Ключ ' . $key['key_id'] . ' отозван. Демо, привязанные к нему, покажут заглушку при следующей сверке с сервером (обычно в течение 10 минут).',
                $new ? 'ok' : 'warn');
        }
        redirect('/admin/guard.php');
    }

    if ($action === 'key_apply') {
        $key = guard_key_by_id($id);
        if (!$key) {
            flash('Ключ не найден.', 'err');
            redirect('/admin/guard.php');
        }
        if ((string)$key['folder'] === '*') {
            flash('Ключ выпущен для всех папок — выберите демо в таблице демо-сайтов и нажмите «Защитить».', 'warn');
            redirect('/admin/guard.php');
        }
        $r = guard_protect((string)$key['folder'], (string)$key['key_id']);
        flash($r[1], $r[0] ? 'ok' : 'err');
        redirect('/admin/guard.php');
    }

    if ($action === 'key_delete') {
        $key = guard_key_by_id($id);
        if ($key) {
            db()->prepare('DELETE FROM guard_keys WHERE id = ?')->execute([$id]);
            // демо, привязанные к удалённому ключу, остаются защищёнными — но ключ недействителен
            db()->prepare('UPDATE guard_demos SET key_id = ? WHERE key_id = ?')->execute(['', (string)$key['key_id']]);
            flash('Ключ ' . $key['key_id'] . ' удалён. Страницы, в коде которых остался этот ключ, теперь показывают заглушку «Сайт заблокирован».', 'warn');
        }
        redirect('/admin/guard.php');
    }

    redirect('/admin/guard.php');
}

/* ---------- первый запуск: автоматически защищаем все демо ---------- */

if (guard_boot_needed()) {
    $res = guard_protect_all();
    set_setting('guard_boot_done', '1');
    if ($res['ok'] > 0 && !$res['fail']) {
        flash('✦ Защита включена: все демо-сайты (' . $res['ok'] . ' шт.) автоматически зашифрованы и получили ключи для домена ' . guard_site_host() . '.', 'ok');
    } elseif ($res['ok'] > 0) {
        flash('Защищено демо: ' . $res['ok'] . '. Не удалось: ' . implode('; ', array_map(static fn($f) => $f[0] . ' — ' . $f[1], $res['fail'])), 'warn');
    }
    redirect('/admin/guard.php');
}

/* ---------- данные ---------- */

$folders = guard_demo_folders();
$rows    = guard_demo_rows();
$keys    = guard_keys_all();

$activeKeys = 0; $hits = 0; $blocked = 0;
foreach ($keys as $k) {
    if ((int)$k['status'] === 1) $activeKeys++;
    $hits += (int)$k['hits'];
    $blocked += (int)$k['blocked'];
}

$protectedCount = 0;
$demoView = [];
foreach ($folders as $folder => $meta) {
    $raw  = (string)@file_get_contents($meta['file']);
    $isSh = guard_is_shell($raw);
    $row  = $rows[$folder] ?? null;
    $key  = null;
    if ($isSh && $row && (string)$row['key_id'] !== '') $key = guard_key_by_public_id((string)$row['key_id']);
    $title = $row && (string)$row['title'] !== '' ? (string)$row['title'] : guard_extract_title($raw);
    if ($isSh) $protectedCount++;
    $demoView[$folder] = ['meta' => $meta, 'row' => $row, 'key' => $key, 'shell' => $isSh, 'title' => $title];
}

$cats = [];
foreach (all_products() as $p) {
    $c = trim((string)$p['category']);
    if ($c !== '') $cats[$c] = true;
}
$cats = array_keys($cats);

$fmt = static function (int $ts): string { return $ts > 0 ? date('d.m.Y H:i', $ts) : '—'; };

admin_header('Защита демо', 'guard');
?>

<div class="stat-grid">
    <div class="stat-card"><b><?= $activeKeys ?></b><span>активных ключей</span></div>
    <div class="stat-card"><b><?= $protectedCount ?> / <?= count($folders) ?></b><span>демо защищено</span></div>
    <div class="stat-card"><b><?= $hits ?></b><span>проверок ключей</span></div>
    <div class="stat-card"><b><?= $blocked ?></b><span>отклонённых проверок</span></div>
</div>

<div class="panel">
    <div class="panel-head">
        <h3>Демо-сайты <span class="muted">(<?= count($folders) ?>)</span></h3>
        <form method="post" class="inline">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="protect_all">
            <button type="submit" class="btn btn-primary btn-sm">✦ Защитить все демо</button>
        </form>
    </div>
    <p class="hint">Каждое демо — это защищённая страница: исходный код зашифрован (AES-256-GCM) и лежит внутри файла <code>index.html</code>, а ключ расшифровки — подписанный токен с привязкой к домену и папке. Исходники редактируются прямо здесь: «Исходник» → сохранить → страница пересобирается и перешифровывается.</p>

    <?php if (!$folders): ?>
        <div class="empty-adm"><span>✦</span><p>В папке <code>/demo/</code> нет ни одного демо-сайта. Загрузите папку с <code>index.html</code> — и она появится здесь.</p></div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="tbl">
            <thead><tr>
                <th>Демо</th><th>Статус</th><th>Ключ</th><th>Обновлено</th><th style="text-align:right">Действия</th>
            </tr></thead>
            <tbody>
            <?php foreach ($demoView as $folder => $d): $row = $d['row']; $key = $d['key']; ?>
                <tr>
                    <td>
                        <b class="td-title"><?= e($d['title'] !== '' ? $d['title'] : $folder) ?></b>
                        <div class="td-sub"><code>/demo/<?= e($folder) ?>/</code> · <a class="demo-link" href="/demo/<?= e($folder) ?>/" target="_blank" rel="noopener">открыть ↗</a></div>
                    </td>
                    <td>
                        <?php if ($d['shell']): ?>
                            <span class="g-pill on">защищено</span>
                        <?php else: ?>
                            <span class="g-pill off">не защищено</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($d['shell'] && $key): ?>
                            <code><?= e($key['key_id']) ?></code>
                            <div class="td-sub">
                                <?= e($key['domain']) ?> · <?= (int)$key['status'] === 1 ? 'активен' : 'отозван' ?>
                            </div>
                        <?php elseif ($d['shell']): ?>
                            <span class="g-pill warn">ключ удалён</span>
                            <div class="td-sub">страница заблокирована</div>
                        <?php else: ?>
                            <span class="muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td class="td-sub"><?= $row && (string)$row['protected_at'] !== '' ? e((string)$row['protected_at']) : ($d['shell'] ? '—' : date('d.m.Y H:i', (int)$d['meta']['mtime'])) ?></td>
                    <td class="td-actions">
                        <a class="btn btn-ghost btn-sm" href="/admin/guard-demo.php?folder=<?= e(rawurlencode($folder)) ?>">Исходник</a>
                        <?php if ($d['shell'] && $key): ?>
                            <form method="post" class="inline">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="unprotect">
                                <input type="hidden" name="folder" value="<?= e($folder) ?>">
                                <button type="submit" class="btn btn-ghost btn-sm" title="Вернуть обычную статическую страницу (например, перед передачей клиенту)">Снять защиту</button>
                            </form>
                        <?php elseif ($d['shell']): ?>
                            <form method="post" class="inline">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="protect">
                                <input type="hidden" name="folder" value="<?= e($folder) ?>">
                                <button type="submit" class="btn btn-primary btn-sm" title="Ключ удалён — выпустить новый и зашифровать демо заново">Защитить заново</button>
                            </form>
                        <?php else: ?>
                            <form method="post" class="inline">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="protect">
                                <input type="hidden" name="folder" value="<?= e($folder) ?>">
                                <button type="submit" class="btn btn-primary btn-sm">Защитить</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<div class="panel">
    <div class="panel-head"><h3>Ключи защиты <span class="muted">(<?= count($keys) ?>)</span></h3></div>
    <p class="hint"><b>«⬇ Файл для клиента»</b> — скачивает зашифрованный <code>index.html</code> из демо, но с ключом выбранной записи: если ключ выдан на домен покупателя, файл заработает у него на хостинге, а отзыв / удаление / перегенерация ключа или истечение срока заблокируют сайт покупателя заглушкой. Для сайта в корне его хостинга выпускайте ключ с папкой «Все папки (*)» — иначе сработает проверка папки.</p>
    <?php if (!$keys): ?>
        <div class="empty-adm">
            <span>✦</span>
            <p>Ключей пока нет. Нажмите «Защитить все демо» — для каждого демо-сайта будет выпущен ключ, привязанный к домену <?= e(guard_site_host()) ?> и его папке.</p>
        </div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="tbl">
            <thead><tr>
                <th>Ключ</th><th>Домен / поддомен</th><th>Папка · категория</th><th>Статус</th><th>Проверки</th><th style="text-align:right">Действия</th>
            </tr></thead>
            <tbody>
            <?php foreach ($keys as $k):
                $expired = (int)$k['exp'] > 0 && time() > (int)$k['exp'];
                $st = (int)$k['status'] === 1 ? ($expired ? 'warn' : 'on') : 'off';
                $stLabel = (int)$k['status'] !== 1 ? 'отозван' : ($expired ? 'истёк ' . date('d.m.Y', (int)$k['exp']) : 'активен' . ((int)$k['exp'] > 0 ? ' до ' . date('d.m.Y', (int)$k['exp']) : ''));
            ?>
                <tr class="<?= (int)$k['status'] === 1 ? '' : 'row-off' ?>">
                    <td>
                        <b class="td-title"><?= e($k['title']) ?></b>
                        <div class="td-sub">ID: <code><?= e($k['key_id']) ?></code> · создан <?= e((string)$k['created_at']) ?></div>
                        <details class="g-token">
                            <summary>показать ключ (токен)</summary>
                            <code><?= e((string)$k['token']) ?></code>
                            <button type="button" class="btn btn-ghost btn-sm" data-copy>Копировать</button>
                        </details>
                    </td>
                    <td><code><?= e($k['domain']) ?></code></td>
                    <td>
                        <?= (string)$k['folder'] === '*' ? 'все папки' : '<code>' . e((string)$k['folder']) . '</code>' ?>
                        <?php if ((string)$k['category'] !== ''): ?><div class="td-sub"><?= e((string)$k['category']) ?></div><?php endif; ?>
                    </td>
                    <td><span class="g-pill <?= $st ?>"><?= e($stLabel) ?></span></td>
                    <td>
                        <b><?= (int)$k['hits'] ?></b>
                        <?php if ((int)$k['blocked'] > 0): ?><div class="td-sub">отказ: <?= (int)$k['blocked'] ?></div><?php endif; ?>
                        <div class="td-sub"><?= $fmt((int)$k['last_check']) ?><?= (string)$k['last_domain'] !== '' ? ' · ' . e((string)$k['last_domain']) : '' ?></div>
                    </td>
                    <td class="td-actions">
                        <?php if ((int)$k['status'] === 1 && $folders): ?>
                        <form method="post" action="/admin/guard-file.php" class="inline">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= (int)$k['id'] ?>">
                            <?php if ((string)$k['folder'] === '*'): ?>
                            <select name="folder" class="g-sel" required aria-label="Демо для файла клиента" title="Из какого демо собрать файл">
                                <?php foreach (array_keys($folders) as $f): ?><option value="<?= e($f) ?>"><?= e($f) ?></option><?php endforeach; ?>
                            </select>
                            <?php endif; ?>
                            <button type="submit" class="btn btn-primary btn-sm" title="Скачать зашифрованный index.html с этим ключом (домен/поддомен ключа) — для передачи покупателю">⬇ Файл для клиента</button>
                        </form>
                        <?php endif; ?>
                        <form method="post" class="inline">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="key_toggle">
                            <input type="hidden" name="id" value="<?= (int)$k['id'] ?>">
                            <button type="submit" class="btn btn-ghost btn-sm"><?= (int)$k['status'] === 1 ? 'Отозвать' : 'Вернуть' ?></button>
                        </form>
                        <form method="post" class="inline" data-confirm="Перегенерировать ключ <?= e($k['key_id']) ?>? Все копии страниц с прежним ключом перестанут работать (заглушка), демо на сайте будут перезащищены автоматически.">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="key_rotate">
                            <input type="hidden" name="id" value="<?= (int)$k['id'] ?>">
                            <button type="submit" class="btn btn-ghost btn-sm">Перегенерировать</button>
                        </form>
                        <?php if ((string)$k['folder'] !== '*' && isset($folders[(string)$k['folder']])): ?>
                        <form method="post" class="inline">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="key_apply">
                            <input type="hidden" name="id" value="<?= (int)$k['id'] ?>">
                            <button type="submit" class="btn btn-ghost btn-sm" title="Зашифровать демо «<?= e((string)$k['folder']) ?>» этим ключом">Применить к демо</button>
                        </form>
                        <?php endif; ?>
                        <form method="post" class="inline" data-confirm="Удалить ключ <?= e($k['key_id']) ?>? Страницы, в коде которых остался этот ключ, будут заблокированы (заглушка).">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="key_delete">
                            <input type="hidden" name="id" value="<?= (int)$k['id'] ?>">
                            <button type="submit" class="btn btn-danger btn-sm">Удалить</button>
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
    <div class="panel-head"><h3>Выпустить ключ вручную</h3></div>
    <p class="hint">Ключ настраивается на конкретный домен или поддомен (например <code>demo.aura-assistant.ru</code> или <code>*.aura-assistant.ru</code>) и на папку/категорию демо. Токен подписывается ключом сервера — изменить его без подписи нельзя: при правке или удалении токена страница показывает заглушку.</p>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="key_new">
        <div class="fld-row">
            <label class="fld">
                <span>Название (для себя)</span>
                <input type="text" name="title" maxlength="150" placeholder="Например: Демо «COFFEE LAB» на основном домене">
            </label>
            <label class="fld">
                <span>Домен или поддомен</span>
                <input type="text" name="domain" maxlength="190" required placeholder="up.aura-assistant.ru или *.aura-assistant.ru">
            </label>
        </div>
        <div class="fld-row">
            <label class="fld">
                <span>Папка демо (категория)</span>
                <select name="folder">
                    <option value="*">Все папки — любое демо</option>
                    <?php foreach (array_keys($folders) as $f): ?>
                        <option value="<?= e($f) ?>">/demo/<?= e($f) ?>/</option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="fld">
                <span>Категория (по желанию)</span>
                <input type="text" name="category" maxlength="80" list="guardCats" placeholder="например: Кофейни">
                <datalist id="guardCats">
                    <?php foreach ($cats as $c): ?><option value="<?= e($c) ?>"><?php endforeach; ?>
                </datalist>
            </label>
        </div>
        <div class="fld-row">
            <label class="fld">
                <span>Срок действия, дней (0 — бессрочно)</span>
                <input type="number" name="days" min="0" max="3650" value="0" step="1">
            </label>
            <label class="fld checkbox">
                <input type="checkbox" name="apply" value="1" checked>
                <span>Сразу применить к выбранному демо</span>
            </label>
        </div>
        <button type="submit" class="btn btn-primary">Выпустить ключ</button>
    </form>
</div>

<div class="panel">
    <div class="panel-head"><h3>Как это работает</h3></div>
    <ul class="tips">
        <li><b>Шифрование.</b> Исходный код демо шифруется AES-256-GCM и хранится внутри <code>index.html</code> в блоке <code>#aura-vault</code>. В исходнике страницы — только шифротекст и заглушка.</li>
        <li><b>Ключ внутри кода.</b> Лицензионный токен (<code>#aura-guard</code>) подписан ECDSA P-256 ключом сервера и содержит домен, папку и срок. Проверка идёт прямо в браузере, поэтому демо работают быстро и без запросов на каждый просмотр.</li>
        <li><b>Удалили или изменили ключ</b> в коде страницы — подпись не сходится, расшифровка не запускается, остаётся заглушка «Сайт заблокирован».</li>
        <li><b>Скопировали демо</b> на другой домен или в другую папку — там ключ не совпадает с адресом, снова заглушка.</li>
        <li><b>Отозвали или удалили ключ в админке</b> — демо-страница сверится с сервером (после расшифровки, ответ кэшируется на 10 минут) и покажет заглушку.</li>
        <li><b>Продажа клиенту — два варианта.</b> 1) Чистый исходник без защиты: «Снять защиту» в таблице демо → вернётся обычный HTML. 2) Файл под домен покупателя с возможностью отзыва: выпустите ключ на его домен (папка «Все папки (*)», если сайт будет в корне его хостинга), нажмите «⬇ Файл для клиента» и передайте скачанный <code>index.html</code> вместе с картинками демо. У покупателя сайт работает, а отзыв / удаление / перегенерация ключа или истечение срока блокирует его заглушкой.</li>
        <li><b>Права на запись.</b> Шифрование перезаписывает <code>/demo/&lt;папка&gt;/index.html</code> — у PHP должны быть права на запись в папки демо (обычно 755/775 владельца сайта). Если появляется ошибка записи, выдайте права на папку <code>/demo/</code> в файловом менеджере хостинга.</li>
    </ul>
</div>

<script>
document.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('[data-copy]') : null;
    if (!b) return;
    var code = b.parentNode.querySelector('code');
    if (!code) return;
    var text = code.textContent || '';
    var done = function () { var old = b.textContent; b.textContent = 'Скопировано ✓'; setTimeout(function () { b.textContent = old; }, 1500); };
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(done, function () {});
    } else {
        var r = document.createRange(); r.selectNodeContents(code);
        var s = window.getSelection(); s.removeAllRanges(); s.addRange(r);
        try { document.execCommand('copy'); done(); } catch (err) {}
    }
});
</script>

<?php admin_footer(); ?>
