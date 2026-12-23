<?php
declare(strict_types=1);
require_once __DIR__ . '/partials.php';
require_admin();
biz_schema();

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$editing = $id > 0;
$o = $editing ? find_order($id) : null;
if ($editing && !$o) { flash('Заказ не найден.', 'err'); redirect('/admin/orders.php'); }

$val = [
    'client_name' => $o['client_name'] ?? '',
    'contact'     => $o['contact'] ?? '',
    'item'        => $o['item'] ?? '',
    'price'       => $o ? (string)(int)$o['price'] : '',
    'prepay'      => $o && (int)$o['prepay'] > 0 ? (string)(int)$o['prepay'] : '',
    'status'      => $o['status'] ?? 'new',
    'deadline'    => $o['deadline'] ?? '',
    'tz'          => $o['tz'] ?? '',
    'notes'       => $o['notes'] ?? '',
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'delete' && $o) {
        db()->prepare('DELETE FROM order_events WHERE order_id = ?')->execute([$id]);
        db()->prepare('DELETE FROM orders WHERE id = ?')->execute([$id]);
        db()->prepare('UPDATE sales SET order_id = 0 WHERE order_id = ?')->execute([$id]);
        flash('Заказ №' . $id . ' удалён. Записи в статистике сохранены.');
        redirect('/admin/orders.php');
    }

    if ($action === 'add_event' && $o) {
        $text = trim((string)($_POST['event_text'] ?? ''));
        if ($text === '' || mb_strlen($text) > 1000) {
            flash('Запись в журнале — от 1 до 1000 символов.', 'err');
        } else {
            add_order_event($id, 'note', $text);
            db()->prepare('UPDATE orders SET updated_at = ? WHERE id = ?')->execute([date('Y-m-d H:i:s'), $id]);
            flash('Запись добавлена в ход работы ✦');
        }
        redirect('/admin/order.php?id=' . $id . '#timeline');
    }

    if ($action === 'delete_event' && $o) {
        $eid = (int)($_POST['event_id'] ?? 0);
        db()->prepare("DELETE FROM order_events WHERE id = ? AND order_id = ? AND kind = 'note'")->execute([$eid, $id]);
        flash('Запись удалена.');
        redirect('/admin/order.php?id=' . $id . '#timeline');
    }

    if ($action === 'save') {
        foreach ($val as $k => $v) $val[$k] = trim((string)($_POST[$k] ?? ''));
        if ($val['client_name'] === '' || mb_strlen($val['client_name']) > 160) $errors[] = 'Имя клиента обязательно (до 160 символов).';
        if ($val['item'] === '' || mb_strlen($val['item']) > 255) $errors[] = 'Укажите, что заказано (до 255 символов).';
        if (mb_strlen($val['contact']) > 255) $errors[] = 'Контакт — до 255 символов.';
        if ($val['price'] !== '' && !ctype_digit($val['price'])) $errors[] = 'Сумма должна быть целым числом (например, 14990).';
        if ($val['prepay'] !== '' && !ctype_digit($val['prepay'])) $errors[] = 'Аванс должен быть целым числом.';
        if (!isset(order_statuses()[$val['status']])) $val['status'] = 'new';
        if ($val['deadline'] !== '') {
            $d = DateTime::createFromFormat('Y-m-d', $val['deadline']);
            if (!$d || $d->format('Y-m-d') !== $val['deadline']) $errors[] = 'Дедлайн — корректная дата или пусто.';
        }
        $price = (int)($val['price'] ?: 0);
        $prepay = (int)($val['prepay'] ?: 0);
        if ($prepay > $price && $price > 0) $errors[] = 'Аванс не может быть больше суммы заказа.';

        if (!$errors) {
            $now = date('Y-m-d H:i:s');
            $fields = [$val['client_name'], $val['contact'], $val['item'], $price, $prepay, $val['status'], $val['deadline'], $val['tz'], $val['notes'], $now];
            if ($o) {
                $fields[] = $id;
                db()->prepare('UPDATE orders SET client_name=?, contact=?, item=?, price=?, prepay=?, status=?, deadline=?, tz=?, notes=?, updated_at=? WHERE id=?')
                    ->execute($fields);

                // авто-записи в журнал: статус, деньги, правки
                if ($val['status'] !== $o['status']) {
                    add_order_event($id, 'status', 'Статус: «' . order_status_label($o['status']) . '» → «' . order_status_label($val['status']) . '»');
                }
                if ($price !== (int)$o['price']) {
                    add_order_event($id, 'pay', 'Сумма: ' . money((int)$o['price']) . ' → ' . money($price));
                }
                if ($prepay !== (int)$o['prepay']) {
                    add_order_event($id, 'pay', 'Аванс: ' . money((int)$o['prepay']) . ' → ' . money($prepay));
                }
                $changed = array_diff_assoc(
                    array_map('strval', array_intersect_key($val, array_flip(['client_name', 'contact', 'item', 'deadline', 'tz', 'notes']))),
                    array_map('strval', array_intersect_key($o, array_flip(['client_name', 'contact', 'item', 'deadline', 'tz', 'notes'])))
                );
                if ($changed) add_order_event($id, 'edit', 'Данные заказа обновлены (' . implode(', ', array_map(fn($k) => [
                    'client_name' => 'клиент', 'contact' => 'контакт', 'item' => 'заказ', 'deadline' => 'дедлайн', 'tz' => 'ТЗ', 'notes' => 'заметки',
                ][$k] ?? $k, array_keys($changed))) . ')');

                flash($val['status'] === 'done' && $o['status'] !== 'done'
                    ? 'Заказ завершён ✦ Не забудьте добавить продажу в статистику.'
                    : 'Изменения сохранены ✦');
                redirect('/admin/order.php?id=' . $id);
            } else {
                $fields[] = $now;
                db()->prepare('INSERT INTO orders (client_name, contact, item, price, prepay, status, deadline, tz, notes, updated_at, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
                    ->execute($fields);
                $newId = (int)db()->lastInsertId();
                add_order_event($newId, 'create', 'Заказ создан' . ($prepay > 0 ? ' · аванс ' . money($prepay) : ''));
                flash('Заказ №' . $newId . ' создан ✦');
                redirect('/admin/order.php?id=' . $newId);
            }
        }
    }
}

$events = $o ? order_events($id) : [];
$eventIcon = ['create' => '✦', 'status' => '⇄', 'pay' => '₽', 'note' => '✎', 'edit' => '⚙'];
$products = all_products();
$late = $o ? order_is_late($o) : false;
$rest = $o ? max(0, (int)$o['price'] - (int)$o['prepay']) : 0;

admin_header($o ? 'Заказ №' . $id : 'Новый заказ', 'orders');
?>

<?php if ($errors): ?>
<div class="flash err"><b>Проверьте поля:</b><br><?= implode('<br>', array_map('e', $errors)) ?></div>
<?php endif; ?>

<?php if ($o): ?>
<div class="order-meta">
    <span class="st-pill st-<?= e($o['status']) ?>"><?= e(order_status_label($o['status'])) ?></span>
    <span>создан <?= e(ru_date($o['created_at'], true)) ?></span>
    <span>обновлён <?= e(ru_date($o['updated_at'], true)) ?></span>
    <?php if ($o['deadline'] !== ''): ?><span class="<?= $late ? 'deadline-late' : '' ?>">дедлайн <?= e(ru_date($o['deadline'])) ?><?= $late ? ' · просрочен' : '' ?></span><?php endif; ?>
    <?php if ((int)$o['price'] > 0): ?><span>к доплате <b><?= money($rest) ?></b></span><?php endif; ?>
    <a class="btn btn-ghost btn-sm" href="/admin/stats.php?order_id=<?= $id ?>#saleForm">＋ В статистику</a>
</div>
<?php endif; ?>

<div class="form-cols">
    <div class="panel">
        <div class="panel-head">
            <h3><?= $o ? 'Данные заказа' : 'О заказе' ?></h3>
            <a class="btn btn-ghost btn-sm" href="/admin/orders.php">← К списку</a>
        </div>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <?php if ($o): ?><input type="hidden" name="id" value="<?= $id ?>"><?php endif; ?>

            <div class="fld-row">
                <label class="fld">
                    <span>Клиент *</span>
                    <input type="text" name="client_name" maxlength="160" required value="<?= e($val['client_name']) ?>" placeholder="Имя, как в переписке">
                </label>
                <label class="fld">
                    <span>Контакт</span>
                    <input type="text" name="contact" maxlength="255" value="<?= e($val['contact']) ?>" placeholder="vk.com/… , @telegram, телефон">
                </label>
            </div>
            <label class="fld">
                <span>Что заказано *</span>
                <input type="text" name="item" maxlength="255" required list="orderItems" value="<?= e($val['item']) ?>" placeholder="Лендинг для кофейни + адаптив">
                <datalist id="orderItems">
                    <?php foreach ($products as $p): ?><option value="<?= e($p['title']) ?>"><?php endforeach; ?>
                </datalist>
            </label>
            <div class="fld-row">
                <label class="fld">
                    <span>Сумма, ₽</span>
                    <input type="number" name="price" min="0" step="1" value="<?= e($val['price']) ?>" placeholder="14990">
                </label>
                <label class="fld">
                    <span>Аванс, ₽</span>
                    <input type="number" name="prepay" min="0" step="1" value="<?= e($val['prepay']) ?>" placeholder="5000">
                </label>
            </div>
            <div class="fld-row">
                <label class="fld">
                    <span>Статус</span>
                    <select name="status" id="statusSelect" class="st-select st-<?= e($val['status']) ?>">
                        <?php foreach (order_statuses() as $k => $label): ?>
                        <option value="<?= $k ?>" <?= $val['status'] === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="fld">
                    <span>Дедлайн</span>
                    <input type="date" name="deadline" value="<?= e($val['deadline']) ?>">
                </label>
            </div>
            <label class="fld">
                <span>ТЗ клиента</span>
                <textarea name="tz" rows="6" placeholder="Пожелания, референсы, структура, тексты — всё, что прислал клиент"><?= e($val['tz']) ?></textarea>
            </label>
            <label class="fld">
                <span>Внутренние заметки</span>
                <textarea name="notes" rows="3" placeholder="Для себя: договорённости, доступы, нюансы"><?= e($val['notes']) ?></textarea>
            </label>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?= $o ? 'Сохранить изменения' : 'Создать заказ' ?></button>
            </div>
        </form>
        <?php if ($o): ?>
        <form method="post" style="margin-top:14px" data-confirm="Удалить заказ №<?= $id ?> вместе с ходом работы? Записи в статистике останутся.">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?= $id ?>">
            <button type="submit" class="btn btn-danger btn-sm">Удалить заказ</button>
        </form>
        <?php endif; ?>
    </div>

    <div class="panel" id="timeline">
        <div class="panel-head"><h3>Ход работы <span class="muted">(<?= count($events) ?>)</span></h3></div>
        <?php if (!$o): ?>
            <p class="muted">Сохраните заказ — и здесь появится журнал: создание, смена статуса, оплаты и ваши записи.</p>
        <?php else: ?>
        <form method="post" class="tl-add">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add_event">
            <input type="hidden" name="id" value="<?= $id ?>">
            <label class="fld" style="margin-bottom:10px">
                <span>Новая запись</span>
                <textarea name="event_text" rows="2" maxlength="1000" required placeholder="Отправил первый вариант, ждём правки…"></textarea>
            </label>
            <button type="submit" class="btn btn-primary btn-sm">+ Добавить запись</button>
        </form>
        <?php if (!$events): ?>
            <p class="muted">Журнал пуст.</p>
        <?php else: ?>
        <div class="tl">
            <?php foreach ($events as $ev): ?>
            <div class="tl-item tl-<?= e($ev['kind']) ?>">
                <span class="tl-dot"><?= $eventIcon[$ev['kind']] ?? '·' ?></span>
                <div class="tl-body">
                    <div class="tl-text"><?= nl2br(e($ev['text'])) ?></div>
                    <div class="tl-time"><?= e(ru_date($ev['created_at'], true)) ?></div>
                </div>
                <?php if ($ev['kind'] === 'note'): ?>
                <form method="post" class="tl-del" data-confirm="Удалить эту запись?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete_event">
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <input type="hidden" name="event_id" value="<?= (int)$ev['id'] ?>">
                    <button type="submit" title="Удалить запись">×</button>
                </form>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<?php admin_footer(); ?>
