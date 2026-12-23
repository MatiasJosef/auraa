<?php
declare(strict_types=1);
require_once __DIR__ . '/partials.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);
    $r = $id ? find_review($id) : null;

    if ($action === 'delete' && $r) {
        db()->prepare('DELETE FROM reviews WHERE id = ?')->execute([$id]);
        flash('Отзыв удалён.');
    } elseif ($action === 'toggle_active' && $r) {
        $new = (int)$r['is_active'] ? 0 : 1;
        db()->prepare('UPDATE reviews SET is_active = ? WHERE id = ?')->execute([$new, $id]);
        flash($new ? 'Отзыв снова виден на сайте.' : 'Отзыв скрыт с сайта (не удалён).');
    }
    redirect('/admin/reviews.php');
}

$reviews = reviews_all();
admin_header('Отзывы', 'reviews');
?>

<div class="panel">
    <div class="panel-head">
        <h3>Все отзывы <span class="muted">(<?= count($reviews) ?>)</span></h3>
        <a class="btn btn-primary btn-sm" href="/admin/review.php">+ Добавить отзыв</a>
    </div>

    <?php if (!$reviews): ?>
        <div class="empty-adm">
            <span>✦</span>
            <p>Отзывов пока нет. Скопируйте первый отзыв из группы ВКонтакте — имя автора, текст и ссылку на оригинал.</p>
            <a class="btn btn-primary" href="/admin/review.php">Добавить отзыв</a>
        </div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="tbl">
            <thead><tr>
                <th>Автор / отзыв</th><th>Оценка</th><th>Дата</th><th>Оригинал</th><th>Показ</th><th style="text-align:right">Действия</th>
            </tr></thead>
            <tbody>
            <?php foreach ($reviews as $r): ?>
                <tr class="<?= (int)$r['is_active'] ? '' : 'row-off' ?>">
                    <td>
                        <a class="td-title" href="/admin/review.php?id=<?= (int)$r['id'] ?>"><?= e($r['author']) ?></a>
                        <div class="td-sub"><?= e(mb_substr((string)$r['text'], 0, 90)) ?><?= mb_strlen((string)$r['text']) > 90 ? '…' : '' ?></div>
                    </td>
                    <td><span class="rev-stars-adm"><?= str_repeat('★', max(1, min(5, (int)$r['rating']))) ?></span></td>
                    <td><?= $r['review_date'] !== '' ? e(review_date_fmt($r['review_date'])) : '<span class="muted">—</span>' ?></td>
                    <td>
                        <?php if ($r['link'] !== ''): ?><a class="demo-link" href="<?= e($r['link']) ?>" target="_blank" rel="noopener">открыть ↗</a>
                        <?php else: ?><span class="muted">—</span><?php endif; ?>
                    </td>
                    <td>
                        <form method="post" class="inline">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="toggle_active">
                            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                            <button type="submit" class="mini-switch <?= (int)$r['is_active'] ? 'on' : 'off' ?>" title="<?= (int)$r['is_active'] ? 'Скрыть с сайта' : 'Показать на сайте' ?>"><span></span></button>
                        </form>
                    </td>
                    <td class="td-actions">
                        <a class="btn btn-ghost btn-sm" href="/admin/review.php?id=<?= (int)$r['id'] ?>">Изменить</a>
                        <form method="post" class="inline" data-confirm="Удалить отзыв от «<?= e($r['author']) ?>»? Это действие нельзя отменить.">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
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
