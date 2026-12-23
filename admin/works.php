<?php
declare(strict_types=1);
require_once __DIR__ . '/partials.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);
    $w = $id ? find_work($id) : null;

    if ($action === 'delete' && $w) {
        db()->prepare('DELETE FROM works WHERE id = ?')->execute([$id]);
        flash('Работа удалена.');
    } elseif ($action === 'toggle_active' && $w) {
        $new = (int)$w['is_active'] ? 0 : 1;
        db()->prepare('UPDATE works SET is_active = ? WHERE id = ?')->execute([$new, $id]);
        flash($new ? 'Работа снова видна на сайте.' : 'Работа скрыта с сайта (не удалена).');
    }
    redirect('/admin/works.php');
}

$works = works_all();
admin_header('Наши работы', 'works');
?>

<div class="panel">
    <div class="panel-head">
        <h3>Все работы <span class="muted">(<?= count($works) ?>)</span></h3>
        <a class="btn btn-primary btn-sm" href="/admin/work.php">+ Добавить работу</a>
    </div>

    <?php if (!$works): ?>
        <div class="empty-adm">
            <span>✦</span>
            <p>Работ пока нет. Добавьте сайт, который вы уже сделали: название, скриншот и ссылку. Пока список пуст, блок «Наши работы» на главной не показывается.</p>
            <a class="btn btn-primary" href="/admin/work.php">Добавить работу</a>
        </div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="tbl">
            <thead><tr>
                <th>Работа</th><th>Тип</th><th>Сайт</th><th>Показ</th><th style="text-align:right">Действия</th>
            </tr></thead>
            <tbody>
            <?php foreach ($works as $w): ?>
                <tr class="<?= (int)$w['is_active'] ? '' : 'row-off' ?>">
                    <td>
                        <a class="td-title" href="/admin/work.php?id=<?= (int)$w['id'] ?>"><?= e($w['title']) ?></a>
                        <div class="td-sub"><?= e(mb_substr((string)$w['description'], 0, 90)) ?><?= mb_strlen((string)$w['description']) > 90 ? '…' : '' ?></div>
                    </td>
                    <td><?= $w['tag'] !== '' ? e($w['tag']) : '<span class="muted">—</span>' ?></td>
                    <td>
                        <?php if ($w['url'] !== ''): ?><a class="demo-link" href="<?= e($w['url']) ?>" target="_blank" rel="noopener">открыть ↗</a>
                        <?php else: ?><span class="muted">—</span><?php endif; ?>
                    </td>
                    <td>
                        <form method="post" class="inline">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="toggle_active">
                            <input type="hidden" name="id" value="<?= (int)$w['id'] ?>">
                            <button type="submit" class="mini-switch <?= (int)$w['is_active'] ? 'on' : 'off' ?>" title="<?= (int)$w['is_active'] ? 'Скрыть с сайта' : 'Показать на сайте' ?>"><span></span></button>
                        </form>
                    </td>
                    <td class="td-actions">
                        <a class="btn btn-ghost btn-sm" href="/admin/work.php?id=<?= (int)$w['id'] ?>">Изменить</a>
                        <form method="post" class="inline" data-confirm="Удалить работу «<?= e($w['title']) ?>»? Это действие нельзя отменить.">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int)$w['id'] ?>">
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

<?php admin_footer(); ?>
