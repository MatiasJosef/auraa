<?php
declare(strict_types=1);

/**
 * Заказы и статистика продаж.
 * Таблицы создаются автоматически при первом открытии вкладки —
 * отдельная установка не нужна (работает и на MySQL, и на SQLite).
 */

function biz_schema(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    if (setting('biz_schema', '0') === '1') return;

    $sqlite = db_driver() === 'sqlite';
    $pk  = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT AUTO_INCREMENT PRIMARY KEY';
    $opt = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';

    db()->exec("CREATE TABLE IF NOT EXISTS orders (
        id $pk,
        created_at VARCHAR(19) NOT NULL DEFAULT '',
        updated_at VARCHAR(19) NOT NULL DEFAULT '',
        client_name VARCHAR(160) NOT NULL DEFAULT '',
        contact VARCHAR(255) NOT NULL DEFAULT '',
        item VARCHAR(255) NOT NULL DEFAULT '',
        price INT NOT NULL DEFAULT 0,
        prepay INT NOT NULL DEFAULT 0,
        status VARCHAR(16) NOT NULL DEFAULT 'new',
        deadline VARCHAR(10) NOT NULL DEFAULT '',
        tz TEXT,
        notes TEXT
    )$opt");

    db()->exec("CREATE TABLE IF NOT EXISTS order_events (
        id $pk,
        order_id INT NOT NULL DEFAULT 0,
        created_at VARCHAR(19) NOT NULL DEFAULT '',
        kind VARCHAR(16) NOT NULL DEFAULT 'note',
        text VARCHAR(1000) NOT NULL DEFAULT ''
    )$opt");
    try { db()->exec('CREATE INDEX idx_events_order ON order_events (order_id)'); } catch (Throwable $e) {} // индекс уже есть

    db()->exec("CREATE TABLE IF NOT EXISTS sales (
        id $pk,
        sale_date VARCHAR(10) NOT NULL DEFAULT '',
        item VARCHAR(255) NOT NULL DEFAULT '',
        client VARCHAR(160) NOT NULL DEFAULT '',
        amount INT NOT NULL DEFAULT 0,
        order_id INT NOT NULL DEFAULT 0,
        note VARCHAR(500) NOT NULL DEFAULT '',
        created_at VARCHAR(19) NOT NULL DEFAULT ''
    )$opt");
    try { db()->exec('CREATE INDEX idx_sales_date ON sales (sale_date)'); } catch (Throwable $e) {}

    set_setting('biz_schema', '1');
}

/* ---------- заказы ---------- */

function order_statuses(): array
{
    return [
        'new'    => 'Новый',
        'work'   => 'В работе',
        'review' => 'На согласовании',
        'done'   => 'Завершён',
        'cancel' => 'Отменён',
    ];
}

function order_status_label(string $s): string
{
    return order_statuses()[$s] ?? $s;
}

function orders_all(?string $status = null): array
{
    if ($status !== null && isset(order_statuses()[$status])) {
        $st = db()->prepare('SELECT * FROM orders WHERE status = ? ORDER BY id DESC');
        $st->execute([$status]);
        return $st->fetchAll();
    }
    return db()->query('SELECT * FROM orders ORDER BY id DESC')->fetchAll();
}

function orders_active_count(): int
{
    return (int)db()->query("SELECT COUNT(*) FROM orders WHERE status IN ('new','work','review')")->fetchColumn();
}

function find_order(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM orders WHERE id = ?');
    $st->execute([$id]);
    $o = $st->fetch();
    return $o ?: null;
}

function order_events(int $orderId): array
{
    $st = db()->prepare('SELECT * FROM order_events WHERE order_id = ? ORDER BY id DESC');
    $st->execute([$orderId]);
    return $st->fetchAll();
}

function add_order_event(int $orderId, string $kind, string $text): void
{
    db()->prepare('INSERT INTO order_events (order_id, created_at, kind, text) VALUES (?,?,?,?)')
        ->execute([$orderId, date('Y-m-d H:i:s'), $kind, mb_substr($text, 0, 1000)]);
}

function order_is_late(array $o): bool
{
    return $o['deadline'] !== ''
        && $o['deadline'] < date('Y-m-d')
        && !in_array($o['status'], ['done', 'cancel'], true);
}

/* ---------- продажи / статистика ---------- */

function sales_all(?string $month = null): array
{
    if ($month !== null && preg_match('/^\d{4}-\d{2}$/', $month)) {
        $st = db()->prepare('SELECT * FROM sales WHERE substr(sale_date,1,7) = ? ORDER BY sale_date DESC, id DESC');
        $st->execute([$month]);
        return $st->fetchAll();
    }
    return db()->query('SELECT * FROM sales ORDER BY sale_date DESC, id DESC')->fetchAll();
}

function find_sale(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM sales WHERE id = ?');
    $st->execute([$id]);
    $s = $st->fetch();
    return $s ?: null;
}

function sales_months(): array
{
    return db()->query('SELECT DISTINCT substr(sale_date,1,7) AS m FROM sales ORDER BY m DESC')
        ->fetchAll(PDO::FETCH_COLUMN);
}

function sales_total(array $rows): int
{
    return array_sum(array_map(fn($r) => (int)$r['amount'], $rows));
}

/** последние 6 месяцев: [['m'=>'2026-12','label'=>'дек','sum'=>N], …] */
function sales_by_month(int $months = 6): array
{
    $names = [1=>'янв','фев','мар','апр','май','июн','июл','авг','сен','окт','ноя','дек'];
    $sums = [];
    foreach (db()->query('SELECT substr(sale_date,1,7) AS m, SUM(amount) AS s FROM sales GROUP BY m')->fetchAll() as $r) {
        $sums[$r['m']] = (int)$r['s'];
    }
    $out = [];
    for ($i = $months - 1; $i >= 0; $i--) {
        $ts = strtotime("first day of -$i month");
        $m = date('Y-m', $ts);
        $out[] = ['m' => $m, 'label' => $names[(int)date('n', $ts)], 'sum' => $sums[$m] ?? 0];
    }
    return $out;
}

/** топ товаров по выручке */
function sales_top_items(int $limit = 5): array
{
    $st = db()->query('SELECT item, SUM(amount) AS total, COUNT(*) AS cnt FROM sales GROUP BY item ORDER BY total DESC');
    return array_slice($st->fetchAll(), 0, $limit);
}

/* ---------- формат дат ---------- */

function ru_date(string $d, bool $withTime = false): string
{
    $ts = strtotime($d);
    if ($ts === false) return $d;
    return date($withTime ? 'd.m.Y H:i' : 'd.m.Y', $ts);
}

function ru_month(string $m): string
{
    $names = [1=>'январь','февраль','март','апрель','май','июнь','июль','август','сентябрь','октябрь','ноябрь','декабрь'];
    $ts = strtotime($m . '-01');
    if ($ts === false) return $m;
    return $names[(int)date('n', $ts)] . ' ' . date('Y', $ts);
}
