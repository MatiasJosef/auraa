<?php
declare(strict_types=1);
require_once __DIR__ . '/partials.php';
require_admin();
biz_schema();

$status = (string)($_GET['status'] ?? '');
if (!isset(order_statuses()[$status])) $status = '';

$all = orders_all();
$rows = $status !== '' ? orders_all($status) : $all;
$counts = array_fill_keys(array_keys(order_statuses()), 0);
foreach ($all as $o) $counts[$o['status']] = ($counts[$o['status']] ?? 0) + 1;
$activeSum = 0;
foreach ($all as $o) {
    if (in_array($o['status'], ['new', 'work', 'review'], true)) $activeSum += (int)$o['price'];
}

admin_header('Заказы', 'orders');
?>

<div class="panel">
    <div class="panel-head">
        <h3>Все заказы <span class="muted">(<?= count($all) ?>)</span></h3>
        <a class="btn btn-primary btn-sm" href="/admin/order.php">+ Новый заказ</a>
    </div>
    <p class="hint" style="margin:-8px 0 16px">Активных: <?= $counts['new'] + $counts['work'] + $counts['review'] ?> на сумму <?= money($activeSum) ?>. Внутри заказа — ТЗ, ход работы и заметки.</p>

    <div class="fchips">
        <a class="fchip <?= $status === '' ? 'active' : '' ?>" href="/admin/orders.php">Все <b><?= count($all) ?></b></a>
        <?php foreach (order_statuses() as $k => $label): ?>
        <a class="fchip st-<?= $k ?> <?= $status === $k ? 'active' : '' ?>" href="/admin/orders.php?status=<?= $k ?>"><?= e($label) ?> <b><?= $counts[$k] ?></b></a>
        <?php endforeach; ?>
    </div>

    <?php if (!$rows): ?>
        <div class="empty-adm">
            <span>✦</span>
            <p><?= $status !== '' ? 'Заказов с таким статусом нет.' : 'Заказов пока нет. Продублируйте сюда заказ клиента: контакты, ТЗ, сумму — и ведите его до сдачи.' ?></p>
            <?php if ($status === ''): ?><a class="btn btn-primary" href="/admin/order.php">Создать заказ</a><?php endif; ?>
        </div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="tbl">
            <thead><tr>
                <th>№</th><th>Клиент</th><th>Заказ</th><th>Сумма</th><th>Статус</th><th>Дедлайн</th><th style="text-align:right">Действия</th>
            </tr></thead>
            <tbody>
            <?php foreach ($rows as $o): $late = order_is_late($o); ?>
                <tr class="<?= in_array($o['status'], ['done', 'cancel'], true) ? 'row-off' : '' ?>">
                    <td>
                        <b>№<?= (int)$o['id'] ?></b>
                        <div class="td-sub"><?= e(ru_date($o['created_at'])) ?></div>
                    </td>
                    <td>
                        <a class="td-title" href="/admin/order.php?id=<?= (int)$o['id'] ?>"><?= e($o['client_name']) ?></a>
                        <?php if ($o['contact'] !== ''): ?><div class="td-sub"><?= e($o['contact']) ?></div><?php endif; ?>
                    </td>
                    <td class="td-item"><?= e($o['item']) ?></td>
                    <td>
                        <b><?= money((int)$o['price']) ?></b>
                        <?php if ((int)$o['prepay'] > 0): ?><div class="td-sub">аванс <?= money((int)$o['prepay']) ?></div><?php endif; ?>
                    </td>
                    <td><span class="st-pill st-<?= e($o['status']) ?>"><?= e(order_status_label($o['status'])) ?></span></td>
                    <td>
                        <?php if ($o['deadline'] !== ''): ?>
                            <span class="<?= $late ? 'deadline-late' : '' ?>"><?= e(ru_date($o['deadline'])) ?></span>
                            <?php if ($late): ?><div class="td-sub deadline-late">просрочен</div><?php endif; ?>
                        <?php else: ?><span class="muted">—</span><?php endif; ?>
                    </td>
                    <td class="td-actions">
                        <a class="btn btn-ghost btn-sm" href="/admin/order.php?id=<?= (int)$o['id'] ?>">Открыть</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<?php admin_footer(); ?>
