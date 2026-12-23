<?php
declare(strict_types=1);
require_once __DIR__ . '/partials.php';
require_once dirname(__DIR__) . '/lib/materials.php';

require_admin();
mat_schema();

/* ---------------- действия ---------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'upload') {
        $title = trim((string)($_POST['material_title'] ?? ''));
        $note  = trim((string)($_POST['material_note'] ?? ''));
        $err   = '';
        $m     = mat_upload('material_file', $title, $note, $err);
        if ($m) {
            flash('Материал «' . $m['title'] . '» добавлен в библиотеку (' . mat_size((int)$m['size']) . ').');
        } else {
            flash('Не удалось загрузить материал: ' . $err, 'err');
        }
        redirect('/admin/materials');
    }

    if ($action === 'seed') {
        $n = mat_seed();
        flash($n > 0 ? 'Импортировано материалов: ' . $n . ' шт.' : 'Новых архивов в папке data/seed-materials не найдено.');
        redirect('/admin/materials');
    }

    if ($action === 'issue_create') {
        $matId = (int)($_POST['material_id'] ?? 0);
        $usrId = (int)($_POST['user_id'] ?? 0);
        $thrId = (int)($_POST['thread_id'] ?? 0);
        $issue = mat_issue_create($matId, $usrId, $thrId, trim((string)($_POST['issue_note'] ?? '')));
        if ($issue) {
            flash('Выдача создана. Ссылка: ' . mat_issue_url($issue) . ' · Код: ' . $issue['code'] . ' — отправьте код клиенту в чате.');
        } else {
            flash('Не удалось создать выдачу: материал не найден.', 'err');
        }
        redirect('/admin/materials');
    }

    if ($action === 'issue_reset') {
        $issue = mat_issue_reset((int)($_POST['issue_id'] ?? 0));
        flash($issue ? 'Код сброшен. Новый код: ' . $issue['code'] : 'Выдача не найдена.', $issue ? 'ok' : 'err');
        redirect('/admin/materials');
    }

    if ($action === 'issue_delete') {
        mat_issue_delete((int)($_POST['issue_id'] ?? 0));
        flash('Выдача удалена.');
        redirect('/admin/materials');
    }

    if ($action === 'material_delete') {
        mat_delete((int)($_POST['material_id'] ?? 0));
        flash('Материал удалён из библиотеки.');
        redirect('/admin/materials');
    }

    redirect('/admin/materials');
}

$materials = mat_all();
$issues    = mat_issue_all();
$users     = acc_users();
$threads   = chat_threads_all(false);
$siteUrl   = rtrim((string)cfg()['site_url'], '/');
$hasSeed   = is_dir(mat_seed_dir()) && count(glob(mat_seed_dir() . '/*.zip') ?: []) > 0;

admin_header('Материалы', 'materials');
?>

<div class="panel">
    <div class="panel-head">
        <h3>Загрузка материала</h3>
        <?php if ($hasSeed): ?>
            <form method="post" style="margin:0">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="seed">
                <button type="submit" class="btn btn-ghost btn-sm">⇩ Импортировать демо из папки</button>
            </form>
        <?php endif; ?>
    </div>
    <p class="muted" style="margin:0 0 14px">ZIP-архив с готовым сайтом или кодом для клиента. Файлы лежат в <code>data/materials</code> и отдаются клиенту только по одноразовому коду.</p>
    <form method="post" enctype="multipart/form-data" class="ch-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="upload">
        <input type="text" name="material_title" maxlength="190" placeholder="Название, например «COFFEE LAB — кофейня»">
        <input type="file" name="material_file" accept=".zip,.rar,.7z,.tar,.gz" required>
        <textarea name="material_note" rows="2" maxlength="2000" placeholder="Комментарий для себя (необязательно)"></textarea>
        <button type="submit" class="btn btn-primary btn-sm">+ Добавить в библиотеку</button>
    </form>
</div>

<div class="panel">
    <div class="panel-head">
        <h3>Выдать клиенту <span class="muted">(ссылка + одноразовый код)</span></h3>
    </div>
    <?php if (!$materials): ?>
        <div class="empty-adm"><span>✦</span><p>Библиотека пуста. Загрузите архив выше — и его можно будет выдать клиенту.</p></div>
    <?php else: ?>
    <form method="post" class="ch-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="issue_create">
        <select name="material_id" required>
            <option value="">— материал —</option>
            <?php foreach ($materials as $m): ?>
                <option value="<?= (int)$m['id'] ?>"><?= e((string)$m['title']) ?> · <?= e(mat_size((int)$m['size'])) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="user_id">
            <option value="0">— без привязки к аккаунту —</option>
            <?php foreach ($users as $u): ?>
                <option value="<?= (int)$u['id'] ?>"><?= e((string)$u['name'] !== '' ? (string)$u['name'] : (string)$u['email']) ?> · <?= e((string)$u['email']) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="thread_id">
            <option value="0">— без привязки к чату —</option>
            <?php foreach ($threads as $t): ?>
                <option value="<?= (int)$t['id'] ?>">Чат #<?= (int)$t['id'] ?> · <?= e((string)$t['client_name'] !== '' ? (string)$t['client_name'] : (string)$t['title']) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-primary btn-sm">Создать ссылку и код</button>
    </form>
    <?php endif; ?>
</div>

<div class="panel">
    <div class="panel-head">
        <h3>Библиотека материалов <span class="muted">(<?= count($materials) ?>)</span></h3>
    </div>
    <?php if (!$materials): ?>
        <div class="empty-adm"><span>✦</span><p>Материалов пока нет.</p></div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="tbl">
            <thead><tr><th>Название</th><th>Слаг</th><th>Размер</th><th>Скачиваний</th><th>Файл</th><th style="text-align:right">Действия</th></tr></thead>
            <tbody>
            <?php foreach ($materials as $m): ?>
                <tr>
                    <td><b><?= e((string)$m['title']) ?></b><?php if (trim((string)$m['note']) !== ''): ?><div class="muted" style="font-size:12px"><?= e((string)$m['note']) ?></div><?php endif; ?></td>
                    <td><code><?= e((string)$m['slug']) ?></code></td>
                    <td><?= e(mat_size((int)$m['size'])) ?></td>
                    <td><?= (int)$m['downloads'] ?></td>
                    <td class="muted" style="font-size:12px"><?= e((string)$m['file']) ?></td>
                    <td style="text-align:right">
                        <form method="post" style="display:inline" data-confirm="Удалить материал и все его выдачи?">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="material_delete">
                            <input type="hidden" name="material_id" value="<?= (int)$m['id'] ?>">
                            <button type="submit" class="btn btn-ghost btn-sm">Удалить</button>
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
    <div class="panel-head">
        <h3>Выдачи <span class="muted">(<?= count($issues) ?>)</span></h3>
    </div>
    <?php if (!$issues): ?>
        <div class="empty-adm"><span>✦</span><p>Выдач пока нет. Создайте ссылку с одноразовым кодом — и отправьте её клиенту вместе с кодом.</p></div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="tbl">
            <thead><tr><th>Клиент</th><th>Материал</th><th>Ссылка для скачивания</th><th>Код</th><th>Статус</th><th style="text-align:right">Действия</th></tr></thead>
            <tbody>
            <?php foreach ($issues as $i): ?>
                <?php
                    $link = $siteUrl . mat_issue_url($i);
                    $isUsed = (string)$i['status'] === 'used';
                ?>
                <tr>
                    <td>
                        <?php if ((int)$i['user_id'] > 0): ?>
                            <?php $u = acc_user_by_id((int)$i['user_id']); ?>
                            <b><?= e($u ? (string)($u['name'] !== '' ? $u['name'] : $u['email']) : 'ID ' . (int)$i['user_id']) ?></b>
                            <div class="muted" style="font-size:12px"><?= e($u ? (string)$u['email'] : '') ?></div>
                        <?php else: ?>
                            <span class="muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td><?= e((string)$i['mat_title']) ?></td>
                    <td style="font-size:12px"><code style="word-break:break-all"><?= e($link) ?></code></td>
                    <td><b style="font-family:ui-monospace,Menlo,Consolas,monospace;letter-spacing:.1em"><?= e((string)$i['code']) ?></b></td>
                    <td>
                        <?php if ($isUsed): ?>
                            <span class="ch-pill st-done">использован</span>
                        <?php else: ?>
                            <span class="ch-pill st-work">активен</span>
                        <?php endif; ?>
                    </td>
                    <td style="text-align:right">
                        <form method="post" style="display:inline">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="issue_reset">
                            <input type="hidden" name="issue_id" value="<?= (int)$i['id'] ?>">
                            <button type="submit" class="btn btn-ghost btn-sm" title="Новый код, выдача снова активна">Сбросить</button>
                        </form>
                        <form method="post" style="display:inline" data-confirm="Удалить выдачу?">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="issue_delete">
                            <input type="hidden" name="issue_id" value="<?= (int)$i['id'] ?>">
                            <button type="submit" class="btn btn-ghost btn-sm">×</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<?php admin_footer(); ?>
