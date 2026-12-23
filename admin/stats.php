<?php
declare(strict_types=1);
require_once __DIR__ . '/partials.php';
require_admin();
biz_schema();

$month = (string)($_GET['month'] ?? '');
if (!preg_match('/^\d{4}-\d{2}$/', $month)) $month = '';

$editId = (int)($_GET['edit'] ?? 0);
$editing = $editId > 0;
$sale = $editing ? find_sale($editId) : null;
if ($editing && !$sale) { flash('Запись не найдена.', 'err'); redirect('/admin/stats.php'); }

$val = [
    'sale_date' => $sale['sale_date'] ?? date('Y-m-d'),
    'item'      => $sale['item'] ?? '',
    'client'    => $sale['client'] ?? '',
    'amount'    => $sale ? (string)(int)$sale['amount'] : '',
    'order_id'  => (int)($sale['order_id'] ?? 0),
    'note'      => $sale['note'] ?? '',
];
$errors = [];
$fromOrder = null;

/* предзаполнение из заказа: /admin/stats.php?order_id=N */
if (!$editing && !empty($_GET['order_id'])) {
    $fromOrder = find_order((int)$_GET['order_id']);
    if ($fromOrder) {
        $val['item']     = $fromOrder['item'];
        $val['client']   = $fromOrder['client_name'];
        $val['amount']   = (string)(int)$fromOrder['price'];
        $val['order_id'] = (int)$fromOrder['id'];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);

    if ($action === 'delete') {
        $s = $id ? find_sale($id) : null;
        if ($s) {
            db()->prepare('DELETE FROM sales WHERE id = ?')->execute([$id]);
            flash('Запись «' . $s['item'] . '» удалена из статистики.');
        }
        redirect('/admin/stats.php' . ($month !== '' ? '?month=' . $month : ''));
    }

    if ($action === 'save') {
        $sale = $id ? find_sale($id) : null;
        $editing = (bool)$sale;
        foreach ($val as $k => $v) $val[$k] = trim((string)($_POST[$k] ?? ''));
        $val['order_id'] = (int)($_POST['order_id'] ?? 0);

        $d = DateTime::createFromFormat('Y-m-d', $val['sale_date']);
        if (!$d || $d->format('Y-m-d') !== $val['sale_date']) $errors[] = 'Укажите корректную дату продажи.';
        if ($val['item'] === '' || mb_strlen($val['item']) > 255) $errors[] = 'Название товара/услуги обязательно (до 255 символов).';
        if ($val['amount'] === '' || !ctype_digit($val['amount']) || (int)$val['amount'] <= 0) $errors[] = 'Сумма должна быть целым числом больше нуля (например, 4990).';
        if (mb_strlen($val['client']) > 160) $errors[] = 'Имя клиента — до 160 символов.';
        if (mb_strlen($val['note']) > 500) $errors[] = 'Заметка — до 500 символов.';
        if ($val['order_id'] && !find_order($val['order_id'])) $val['order_id'] = 0;

        if (!$errors) {
            if ($editing) {
                db()->prepare('UPDATE sales SET sale_date=?, item=?, client=?, amount=?, order_id=?, note=? WHERE id=?')
                    ->execute([$val['sale_date'], $val['item'], $val['client'], (int)$val['amount'], $val['order_id'], $val['note'], (int)$sale['id']]);
                flash('Запись обновлена ✦');
            } else {
                db()->prepare('INSERT INTO sales (sale_date, item, client, amount, order_id, note, created_at) VALUES (?,?,?,?,?,?,?)')
                    ->execute([$val['sale_date'], $val['item'], $val['client'], (int)$val['amount'], $val['order_id'], $val['note'], date('Y-m-d H:i:s')]);
                flash('Продажа добавлена в статистику ✦');
            }
            redirect('/admin/stats.php');
        }
    }
}

$all = sales_all();
$rows = $month !== '' ? sales_all($month) : $all;
$totalAll = sales_total($all);
$monthNow = date('Y-m');
$totalMonth = sales_total(array_filter($all, fn($r) => substr($r['sale_date'], 0, 7) === $monthNow));
$avg = $all ? (int)round($totalAll / count($all)) : 0;
$chart = sales_by_month();
$chartMax = max(1, max(array_column($chart, 'sum')));
$top = sales_top_items();
$topMax = $top ? max(1, (int)$top[0]['total']) : 1;
$orders = orders_all();
$ordersById = [];
foreach ($orders as $o) $ordersById[(int)$o['id']] = $o;
$itemNames = array_values(array_unique(array_merge(
    array_map(fn($p) => $p['title'], all_products()),
    array_map(fn($o) => $o['item'], $orders)
)));

admin_header('Статистика', 'stats');
?>

<?php if ($errors): ?>
<div class="flash err"><b>Проверьте поля:</b><br><?= implode('<br>', array_map('e', $errors)) ?></div>
<?php endif; ?>

<div class="stat-grid">
    <div class="stat-card"><b><?= money($totalAll) ?></b><span>выручка за всё время</span></div>
    <div class="stat-card"><b><?= count($all) ?></b><span>продаж всего</span></div>
    <div class="stat-card"><b><?= $avg ? money($avg) : '—' ?></b><span>средний чек</span></div>
    <div class="stat-card"><b><?= money($totalMonth) ?></b><span>выручка за <?= e(ru_month($monthNow)) ?></span></div>
</div>

<div class="cols">
    <div class="panel">
        <div class="panel-head"><h3>Выручка по месяцам</h3><span class="muted" style="font-size:12px">последние 6 месяцев</span></div>
        <?php if (!$totalAll): ?>
            <p class="muted">Пока пусто — добавьте первую продажу, и здесь появится график.</p>
        <?php else: ?>
        <div class="chart">
            <?php foreach ($chart as $c): $h = $c['sum'] ? max(6, (int)round($c['sum'] / $chartMax * 100)) : 2; ?>
            <div class="chart-col <?= $c['m'] === $monthNow ? 'now' : '' ?>" title="<?= e(ru_month($c['m'])) ?>: <?= money($c['sum']) ?>">
                <span class="chart-sum"><?= $c['sum'] ? money($c['sum']) : '' ?></span>
                <div class="chart-bar" style="height:<?= $h ?>%"></div>
                <span class="chart-lbl"><?= e($c['label']) ?></span>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
    <div class="panel">
        <div class="panel-head"><h3>Лидеры продаж</h3><span class="muted" style="font-size:12px">по выручке</span></div>
        <?php if (!$top): ?>
            <p class="muted">Здесь появится топ товаров и услуг по выручке.</p>
        <?php else: ?>
        <div class="top-list">
            <?php foreach ($top as $t): ?>
            <div class="top-row">
                <div class="top-line"><b><?= e($t['item']) ?></b><span><?= money((int)$t['total']) ?> · <?= (int)$t['cnt'] ?> шт.</span></div>
                <div class="top-track"><div class="top-bar" style="width:<?= max(4, (int)round((int)$t['total'] / $topMax * 100)) ?>%"></div></div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<div class="stats-work">
    <div class="panel" id="saleForm">
        <div class="panel-head">
            <h3><?= $editing ? 'Редактирование записи' : 'Новая продажа' ?></h3>
            <?php if ($editing): ?><a class="btn btn-ghost btn-sm" href="/admin/stats.php">Отменить</a><?php endif; ?>
        </div>
        <?php if ($fromOrder && !$editing): ?>
        <p class="hint">Данные подставлены из <a href="/admin/order.php?id=<?= (int)$fromOrder['id'] ?>" style="color:var(--c)">заказа №<?= (int)$fromOrder['id'] ?></a> — проверьте сумму и сохраните.</p>
        <?php endif; ?>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <?php if ($editing): ?><input type="hidden" name="id" value="<?= (int)$sale['id'] ?>"><?php endif; ?>

            <div class="fld-row">
                <label class="fld">
                    <span>Дата *</span>
                    <input type="date" name="sale_date" required value="<?= e($val['sale_date']) ?>">
                </label>
                <label class="fld">
                    <span>Сумма, ₽ *</span>
                    <input type="number" name="amount" min="1" step="1" required value="<?= e($val['amount']) ?>" placeholder="4990">
                </label>
            </div>
            <label class="fld">
                <span>Товар / услуга *</span>
                <input type="text" name="item" maxlength="255" required list="saleItems" value="<?= e($val['item']) ?>" placeholder="Сайт-визитка COFFEE LAB">
                <datalist id="saleItems">
                    <?php foreach ($itemNames as $n): ?><option value="<?= e($n) ?>"><?php endforeach; ?>
                </datalist>
            </label>
            <div class="fld-row">
                <label class="fld">
                    <span>Клиент</span>
                    <input type="text" name="client" maxlength="160" value="<?= e($val['client']) ?>" placeholder="Имя или ник">
                </label>
                <label class="fld">
                    <span>Заказ</span>
                    <select name="order_id">
                        <option value="0">— Без привязки —</option>
                        <?php foreach ($orders as $o): ?>
                        <option value="<?= (int)$o['id'] ?>" <?= $val['order_id'] === (int)$o['id'] ? 'selected' : '' ?>>№<?= (int)$o['id'] ?> · <?= e(mb_substr($o['item'], 0, 40)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>
            <label class="fld">
                <span>Заметка</span>
                <input type="text" name="note" maxlength="500" value="<?= e($val['note']) ?>" placeholder="Оплата целиком, пришёл по рекомендации…">
            </label>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?= $editing ? 'Сохранить изменения' : '+ Добавить продажу' ?></button>
            </div>
        </form>
    </div>

    <div class="panel">
        <div class="panel-head">
            <h3>Журнал продаж <span class="muted">(<?= count($rows) ?><?= $month !== '' ? ' · ' . money(sales_total($rows)) : '' ?>)</span></h3>
        </div>
        <?php if (sales_months()): ?>
        <div class="fchips">
            <a class="fchip <?= $month === '' ? 'active' : '' ?>" href="/admin/stats.php">Все</a>
            <?php foreach (sales_months() as $m): ?>
            <a class="fchip <?= $month === $m ? 'active' : '' ?>" href="/admin/stats.php?month=<?= e($m) ?>"><?= e(ru_month($m)) ?></a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <?php if (!$rows): ?>
            <div class="empty-adm">
                <span>✦</span>
                <p><?= $month !== '' ? 'В этом месяце записей нет.' : 'Записей пока нет. Добавьте первую продажу слева — выручка, средний чек и график посчитаются сами.' ?></p>
            </div>
        <?php else: ?>
        <div class="table-wrap">
            <table class="tbl tbl-compact">
                <thead><tr><th>Дата</th><th>Товар / услуга</th><th>Сумма</th><th style="text-align:right">Действия</th></tr></thead>
                <tbody>
                <?php foreach ($rows as $r): $oid = (int)$r['order_id']; ?>
                    <tr>
                        <td class="td-date"><?= e(ru_date($r['sale_date'])) ?></td>
                        <td>
                            <b><?= e($r['item']) ?></b>
                            <div class="td-sub">
                                <?= $r['client'] !== '' ? e($r['client']) : '' ?>
                                <?= $r['client'] !== '' && ($oid || $r['note'] !== '') ? ' · ' : '' ?>
                                <?php if ($oid && isset($ordersById[$oid])): ?><a class="demo-link" href="/admin/order.php?id=<?= $oid ?>">заказ №<?= $oid ?></a><?php endif; ?>
                                <?= $r['note'] !== '' ? ($oid ? ' · ' : '') . e($r['note']) : '' ?>
                            </div>
                        </td>
                        <td><b><?= money((int)$r['amount']) ?></b></td>
                        <td class="td-actions">
                            <a class="btn btn-ghost btn-sm" href="/admin/stats.php?edit=<?= (int)$r['id'] ?><?= $month !== '' ? '&month=' . e($month) : '' ?>#saleForm">Изменить</a>
                            <form method="post" class="inline" data-confirm="Удалить запись «<?= e($r['item']) ?>» из статистики?">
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
</div>

<?php admin_footer(); ?>
