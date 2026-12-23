<?php
declare(strict_types=1);

/**
 * ============================================================
 *  aura•sites — чаты по заказам (клиент ↔ команда)
 * ============================================================
 *  Один чат = одна покупка клиента. В чате живёт «карточка заказа»:
 *  статус, дедлайн, сумма, ТЗ, материалы, договор и задачи.
 *
 *  Таблицы создаются автоматически при первом обращении.
 *  MySQL и SQLite поддерживаются одинаково.
 * ============================================================
 */

require_once __DIR__ . '/account.php';
require_once __DIR__ . '/business.php';
require_once __DIR__ . '/contracts.php';
require_once __DIR__ . '/account_ui.php';

/* =====================================================================
   1. СХЕМА
   ===================================================================== */

function chat_schema(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    if (setting('chat_schema_v1', '0') === '1') {
        return;
    }

    $sqlite = db_driver() === 'sqlite';
    $pk  = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY';
    $opt = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

    db()->exec("CREATE TABLE IF NOT EXISTS chat_threads (
        id $pk,
        user_id INT NOT NULL DEFAULT 0,
        purchase_id INT NOT NULL DEFAULT 0,
        order_no VARCHAR(64) NOT NULL DEFAULT '',
        title VARCHAR(190) NOT NULL DEFAULT '',
        item VARCHAR(255) NOT NULL DEFAULT '',
        price INT NOT NULL DEFAULT 0,
        prepay INT NOT NULL DEFAULT 0,
        status VARCHAR(16) NOT NULL DEFAULT 'new',
        deadline VARCHAR(10) NOT NULL DEFAULT '',
        client_name VARCHAR(160) NOT NULL DEFAULT '',
        contact VARCHAR(255) NOT NULL DEFAULT '',
        tz TEXT,
        notes TEXT,
        chat_open INT NOT NULL DEFAULT 1,
        task_public INT NOT NULL DEFAULT 0,
        contract_id INT NOT NULL DEFAULT 0,
        contract_status VARCHAR(16) NOT NULL DEFAULT '',
        client_read_at VARCHAR(19) NOT NULL DEFAULT '',
        staff_read_at VARCHAR(19) NOT NULL DEFAULT '',
        last_at VARCHAR(19) NOT NULL DEFAULT '',
        archived INT NOT NULL DEFAULT 0,
        created_at VARCHAR(19) NOT NULL DEFAULT '',
        updated_at VARCHAR(19) NOT NULL DEFAULT ''
    )$opt");

    db()->exec("CREATE TABLE IF NOT EXISTS chat_messages (
        id $pk,
        thread_id INT NOT NULL DEFAULT 0,
        sender VARCHAR(16) NOT NULL DEFAULT 'client',
        sender_user_id INT NOT NULL DEFAULT 0,
        sender_name VARCHAR(160) NOT NULL DEFAULT '',
        sender_role VARCHAR(60) NOT NULL DEFAULT '',
        kind VARCHAR(16) NOT NULL DEFAULT 'text',
        body TEXT,
        meta TEXT,
        is_internal INT NOT NULL DEFAULT 0,
        created_at VARCHAR(19) NOT NULL DEFAULT ''
    )$opt");

    db()->exec("CREATE TABLE IF NOT EXISTS chat_materials (
        id $pk,
        thread_id INT NOT NULL DEFAULT 0,
        title VARCHAR(190) NOT NULL DEFAULT '',
        url VARCHAR(500) NOT NULL DEFAULT '',
        note TEXT,
        created_by VARCHAR(160) NOT NULL DEFAULT '',
        created_at VARCHAR(19) NOT NULL DEFAULT ''
    )$opt");

    db()->exec("CREATE TABLE IF NOT EXISTS chat_tasks (
        id $pk,
        thread_id INT NOT NULL DEFAULT 0,
        title VARCHAR(255) NOT NULL DEFAULT '',
        done INT NOT NULL DEFAULT 0,
        is_public INT NOT NULL DEFAULT 1,
        created_at VARCHAR(19) NOT NULL DEFAULT '',
        updated_at VARCHAR(19) NOT NULL DEFAULT ''
    )$opt");

    foreach ([
        'CREATE INDEX idx_chat_thread_user ON chat_threads (user_id)',
        'CREATE INDEX idx_chat_thread_arch ON chat_threads (archived, last_at)',
        'CREATE INDEX idx_chat_msg_thread ON chat_messages (thread_id, id)',
        'CREATE INDEX idx_chat_mat_thread ON chat_materials (thread_id)',
        'CREATE INDEX idx_chat_task_thread ON chat_tasks (thread_id, done)',
    ] as $sql) {
        try { db()->exec($sql); } catch (Throwable $e) { /* индекс уже есть */ }
    }

    set_setting('chat_schema_v1', '1');
}

/* =====================================================================
   2. НАСТРОЙКИ И ДОСТУП
   ===================================================================== */

function chat_enabled(): bool
{
    return setting('chat_enabled', '1') !== '0';
}

function chat_client_write(): bool
{
    return setting('chat_client_write', '1') !== '0';
}

/** Разрешён ли текущему админу раздел «Чаты». */
function chat_staff_allowed(): bool
{
    return is_admin() && admin_can('chats');
}

/** Имя и роль сотрудника для подписи в чате. @return array{name:string,role:string} */
function chat_staff_identity(): array
{
    $u = acc_user();
    if ($u) {
        $role = acc_user_role($u);
        return [
            'name' => trim((string)$u['name']) !== '' ? (string)$u['name'] : (string)$u['email'],
            'role' => $role ? (string)$role['name'] : 'Разработчик',
        ];
    }
    return ['name' => seller_full(), 'role' => 'Разработчик'];
}

/* =====================================================================
   3. ТРЕДЫ
   ===================================================================== */

function chat_find_thread(int $id): ?array
{
    if ($id <= 0) {
        return null;
    }
    $st = db()->prepare('SELECT * FROM chat_threads WHERE id = ? LIMIT 1');
    $st->execute([$id]);
    $t = $st->fetch();
    return $t ?: null;
}

function chat_thread_by_purchase(int $purchaseId): ?array
{
    if ($purchaseId <= 0) {
        return null;
    }
    $st = db()->prepare('SELECT * FROM chat_threads WHERE purchase_id = ? ORDER BY id DESC LIMIT 1');
    $st->execute([$purchaseId]);
    $t = $st->fetch();
    return $t ?: null;
}

/** @return array<int,array> */
function chat_threads_of_user(int $userId): array
{
    $st = db()->prepare('SELECT * FROM chat_threads WHERE user_id = ? ORDER BY archived ASC, last_at DESC, id DESC');
    $st->execute([$userId]);
    return $st->fetchAll();
}

/** @return array<int,array> */
function chat_threads_all(bool $archived = false): array
{
    $st = db()->prepare('SELECT * FROM chat_threads WHERE archived = ? ORDER BY last_at DESC, id DESC');
    $st->execute([$archived ? 1 : 0]);
    return $st->fetchAll();
}

function chat_thread_count(bool $archived = false): int
{
    $st = db()->prepare('SELECT COUNT(*) FROM chat_threads WHERE archived = ?');
    $st->execute([$archived ? 1 : 0]);
    return (int)$st->fetchColumn();
}

/**
 * Чат по покупке. Если ещё нет — создаётся из данных покупки.
 * @param array<string,mixed> $purchase
 */
function chat_thread_from_purchase(array $purchase, ?array $user = null): array
{
    $existing = chat_thread_by_purchase((int)$purchase['id']);
    if ($existing) {
        return $existing;
    }

    $user ??= acc_user_by_id((int)$purchase['user_id']);
    $statusMap = ['pending' => 'new', 'paid' => 'work', 'bonus' => 'work', 'refunded' => 'cancel'];
    $status    = $statusMap[(string)$purchase['status']] ?? 'work';
    $title     = trim((string)$purchase['title']);
    $now       = date('Y-m-d H:i:s');

    db()->prepare('INSERT INTO chat_threads
        (user_id, purchase_id, order_no, title, item, price, prepay, status, deadline,
         client_name, contact, tz, notes, chat_open, task_public, contract_id, contract_status,
         client_read_at, staff_read_at, last_at, archived, created_at, updated_at)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([
            (int)$purchase['user_id'],
            (int)$purchase['id'],
            trim((string)($purchase['order_no'] ?? '')),
            $title !== '' ? $title : 'Заказ',
            $title !== '' ? $title : 'Заказ',
            (int)round((float)($purchase['amount'] ?? 0)),
            0,
            $status,
            '',
            $user ? (string)$user['name'] : '',
            $user ? (string)$user['email'] : '',
            trim((string)($purchase['details'] ?? '')),
            '',
            1,
            0,
            (int)($purchase['contract_id'] ?? 0) > 0 ? (int)$purchase['contract_id'] : 0,
            (int)($purchase['contract_id'] ?? 0) > 0 ? 'pending' : '',
            $now,
            $now,
            $now,
            0,
            $now,
            $now,
        ]);
    $id = (int)db()->lastInsertId();
    chat_system($id, 'Чат по заказу открыт. Здесь мы ведём работу: статусы, материалы и договор появляются в реальном времени.');
    return chat_find_thread($id) ?: [];
}

/** Создать чаты для всех покупок, у которых их ещё нет. */
function chat_sync_purchases(?int $userId = null): void
{
    if ($userId !== null) {
        $st = db()->prepare('SELECT * FROM account_purchases WHERE user_id = ?');
        $st->execute([$userId]);
        $rows = $st->fetchAll();
    } else {
        $rows = db()->query('SELECT * FROM account_purchases ORDER BY id ASC')->fetchAll();
    }
    foreach ($rows as $purchase) {
        chat_thread_from_purchase($purchase);
    }
}

/* =====================================================================
   4. СООБЩЕНИЯ
   ===================================================================== */

function chat_add_message(
    int $threadId,
    string $sender,
    string $kind,
    string $body,
    array $meta = [],
    bool $internal = false,
    ?string $name = null,
    ?string $role = null,
    int $senderUserId = 0
): int {
    if ($sender === 'staff' && $name === null) {
        $who = chat_staff_identity();
        $name = $who['name'];
        $role = $who['role'];
    }
    // Автор из команды: запоминаем профиль, чтобы в чате был его аватар.
    // Материалы, договоры и системные события тоже приходят «от разработчика».
    if ($sender === 'staff' && $senderUserId <= 0 && $kind !== 'system' && is_admin()) {
        $su = acc_user();
        if ($su) {
            $senderUserId = (int)$su['id'];
        }
    }
    $now = date('Y-m-d H:i:s');
    db()->prepare('INSERT INTO chat_messages (thread_id, sender, sender_user_id, sender_name, sender_role, kind, body, meta, is_internal, created_at)
        VALUES (?,?,?,?,?,?,?,?,?,?)')
        ->execute([
            $threadId, $sender, $senderUserId, (string)$name, (string)$role, $kind,
            mb_substr($body, 0, 5000),
            $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null,
            $internal ? 1 : 0,
            $now,
        ]);
    $id = (int)db()->lastInsertId();
    db()->prepare('UPDATE chat_threads SET last_at = ?, updated_at = ? WHERE id = ?')->execute([$now, $now, $threadId]);
    return $id;
}

function chat_system(int $threadId, string $text): void
{
    chat_add_message($threadId, 'staff', 'system', $text);
}

/** @return array<int,array> */
function chat_messages_all(int $threadId, string $viewer = 'client'): array
{
    $sql = 'SELECT * FROM chat_messages WHERE thread_id = ?';
    if ($viewer === 'client') {
        $sql .= ' AND is_internal = 0';
    }
    $sql .= ' ORDER BY id ASC';
    $st = db()->prepare($sql);
    $st->execute([$threadId]);
    return $st->fetchAll();
}

/** @return array<int,array> */
function chat_messages_since(int $threadId, int $sinceId, string $viewer = 'client'): array
{
    $sql = 'SELECT * FROM chat_messages WHERE thread_id = ? AND id > ?';
    if ($viewer === 'client') {
        $sql .= ' AND is_internal = 0';
    }
    $sql .= ' ORDER BY id ASC';
    $st = db()->prepare($sql);
    $st->execute([$threadId, max(0, $sinceId)]);
    return $st->fetchAll();
}

function chat_last_message_id(int $threadId): int
{
    $st = db()->prepare('SELECT COALESCE(MAX(id), 0) FROM chat_messages WHERE thread_id = ?');
    $st->execute([$threadId]);
    return (int)$st->fetchColumn();
}

function chat_last_message(int $threadId, string $viewer = 'staff'): ?array
{
    $sql = 'SELECT * FROM chat_messages WHERE thread_id = ?';
    if ($viewer === 'client') {
        $sql .= ' AND is_internal = 0';
    }
    $st = db()->prepare($sql . ' ORDER BY id DESC LIMIT 1');
    $st->execute([$threadId]);
    $m = $st->fetch();
    return $m ?: null;
}

/** Короткая строка последнего сообщения для списка чатов. */
function chat_preview(int $threadId, string $viewer = 'staff'): string
{
    $m = chat_last_message($threadId, $viewer);
    if (!$m) {
        return 'Чат пуст';
    }
    $text = trim((string)$m['body']);
    if ((string)$m['kind'] === 'material') {
        $meta = json_decode((string)($m['meta'] ?? ''), true);
        $text = 'Материал: ' . (string)($meta['title'] ?? 'файл');
    } elseif ((string)$m['kind'] === 'contract') {
        $meta = json_decode((string)($m['meta'] ?? ''), true);
        $text = 'Договор № ' . (string)($meta['num'] ?? '');
    } elseif ((string)$m['kind'] === 'system') {
        $text = (string)$m['body'];
    }
    $text = preg_replace('/\s+/u', ' ', $text) ?? $text;
    return mb_strlen($text, 'UTF-8') > 70 ? mb_substr($text, 0, 68, 'UTF-8') . '…' : $text;
}

/* ---------- прочтение ---------- */

function chat_touch(int $threadId, string $viewer): void
{
    $col = $viewer === 'staff' ? 'staff_read_at' : 'client_read_at';
    db()->prepare('UPDATE chat_threads SET ' . $col . ' = ? WHERE id = ?')
        ->execute([date('Y-m-d H:i:s'), $threadId]);
}

function chat_unread_client(int $threadId): int
{
    $st = db()->prepare("SELECT COUNT(*) FROM chat_messages m JOIN chat_threads t ON t.id = m.thread_id
        WHERE m.thread_id = ? AND m.sender = 'staff' AND m.is_internal = 0 AND m.created_at > t.client_read_at");
    $st->execute([$threadId]);
    return (int)$st->fetchColumn();
}

function chat_unread_staff(int $threadId): int
{
    $st = db()->prepare("SELECT COUNT(*) FROM chat_messages m JOIN chat_threads t ON t.id = m.thread_id
        WHERE m.thread_id = ? AND m.sender = 'client' AND m.created_at > t.staff_read_at");
    $st->execute([$threadId]);
    return (int)$st->fetchColumn();
}

function chat_unread_client_total(int $userId): int
{
    $st = db()->prepare("SELECT COUNT(*) FROM chat_messages m JOIN chat_threads t ON t.id = m.thread_id
        WHERE t.user_id = ? AND m.sender = 'staff' AND m.is_internal = 0 AND m.created_at > t.client_read_at");
    $st->execute([$userId]);
    return (int)$st->fetchColumn();
}

function chat_unread_staff_total(): int
{
    $st = db()->query("SELECT COUNT(*) FROM chat_messages m JOIN chat_threads t ON t.id = m.thread_id
        WHERE m.sender = 'client' AND m.created_at > t.staff_read_at");
    return (int)$st->fetchColumn();
}

/* =====================================================================
   5. МАТЕРИАЛЫ / ЗАДАЧИ / ДОГОВОР
   ===================================================================== */

function chat_material_add(int $threadId, string $title, string $url, string $note): int
{
    $now = date('Y-m-d H:i:s');
    $who = chat_staff_identity();
    db()->prepare('INSERT INTO chat_materials (thread_id, title, url, note, created_by, created_at) VALUES (?,?,?,?,?,?)')
        ->execute([$threadId, mb_substr(trim($title), 0, 190), $url, $note !== '' ? $note : null, $who['name'], $now]);
    $id = (int)db()->lastInsertId();
    chat_add_message($threadId, 'staff', 'material', $title, [
        'material_id' => $id,
        'title'       => trim($title),
        'url'         => $url,
        'note'        => $note,
    ]);
    return $id;
}

function chat_material_delete(int $threadId, int $materialId): void
{
    db()->prepare('DELETE FROM chat_materials WHERE id = ? AND thread_id = ?')->execute([$materialId, $threadId]);
    db()->prepare("DELETE FROM chat_messages WHERE thread_id = ? AND kind = 'material' AND meta LIKE ?")
        ->execute([$threadId, '%"material_id":' . $materialId . '%']);
}

/** @return array<int,array> */
function chat_materials(int $threadId): array
{
    $st = db()->prepare('SELECT * FROM chat_materials WHERE thread_id = ? ORDER BY id DESC');
    $st->execute([$threadId]);
    return $st->fetchAll();
}

/** @return array<int,array> */
function chat_tasks(int $threadId): array
{
    $st = db()->prepare('SELECT * FROM chat_tasks WHERE thread_id = ? ORDER BY done ASC, id DESC');
    $st->execute([$threadId]);
    return $st->fetchAll();
}

function chat_task_add(int $threadId, string $title, int $public = 1): int
{
    $now = date('Y-m-d H:i:s');
    db()->prepare('INSERT INTO chat_tasks (thread_id, title, done, is_public, created_at, updated_at) VALUES (?,?,?,?,?,?)')
        ->execute([$threadId, mb_substr(trim($title), 0, 255), 0, $public, $now, $now]);
    $id = (int)db()->lastInsertId();
    $thread = chat_find_thread($threadId);
    if ($public && $thread && (int)$thread['task_public'] === 1) {
        chat_system($threadId, 'Новая задача: ' . trim($title));
    }
    return $id;
}

function chat_task_toggle(int $taskId, int $threadId): void
{
    $st = db()->prepare('SELECT * FROM chat_tasks WHERE id = ? AND thread_id = ?');
    $st->execute([$taskId, $threadId]);
    $task = $st->fetch();
    if (!$task) {
        return;
    }
    $done = (int)$task['done'] === 1 ? 0 : 1;
    db()->prepare('UPDATE chat_tasks SET done = ?, updated_at = ? WHERE id = ?')->execute([$done, date('Y-m-d H:i:s'), $taskId]);
    $thread = chat_find_thread($threadId);
    if ((int)$task['is_public'] === 1 && $thread && (int)$thread['task_public'] === 1) {
        chat_system($threadId, ($done ? 'Задача выполнена: ' : 'Задача возвращена в работу: ') . (string)$task['title']);
    }
}

/* =====================================================================
   6. ПУБЛИЧНЫЕ ДАННЫЕ / РЕНДЕР
   ===================================================================== */

/** @return array<string,mixed> */
function chat_thread_public(array $thread): array
{
    return [
        'id'             => (int)$thread['id'],
        'title'          => (string)$thread['title'],
        'item'           => (string)$thread['item'],
        'order_no'       => (string)$thread['order_no'],
        'price'          => (int)$thread['price'],
        'status'         => (string)$thread['status'],
        'status_label'   => order_status_label((string)$thread['status']),
        'deadline'       => (string)$thread['deadline'],
        'deadline_label' => $thread['deadline'] !== '' ? ru_date((string)$thread['deadline']) : '—',
        'chat_open'      => (int)$thread['chat_open'] === 1,
        'task_public'    => (int)$thread['task_public'] === 1,
        'archived'       => (int)$thread['archived'] === 1,
        'contract_status' => (string)$thread['contract_status'],
        'last_at'        => (string)$thread['last_at'],
    ];
}

function chat_is_late(array $thread): bool
{
    return (string)$thread['deadline'] !== ''
        && (string)$thread['deadline'] < date('Y-m-d')
        && !in_array((string)$thread['status'], ['done', 'cancel'], true);
}

/**
 * Кружок автора сообщения: фото из профиля, иначе инициалы.
 * У старых сообщений sender_user_id пустой — тогда ищем сотрудника
 * по имени, а для клиента берём владельца чата. Так аватар виден
 * и у сообщений «задним числом».
 */
function chat_message_avatar(array $m): string
{
    static $byName  = [];
    static $byThread = [];
    static $devUser = false;

    $sender = (string)($m['sender'] ?? '');
    $uid    = (int)($m['sender_user_id'] ?? 0);
    $name   = trim((string)($m['sender_name'] ?? ''));
    $user   = $uid > 0 ? acc_user_by_id($uid) : null;

    // 1) сотрудник по имени (сообщения, отправленные до привязки профиля)
    if (!$user && $name !== '') {
        if (!array_key_exists($name, $byName)) {
            try {
                $st = db()->prepare("SELECT * FROM account_users
                    WHERE name = ? AND avatar IS NOT NULL AND avatar <> '' ORDER BY id ASC LIMIT 1");
                $st->execute([$name]);
                $byName[$name] = $st->fetch() ?: null;
            } catch (Throwable $e) {
                $byName[$name] = null;
            }
        }
        $user = $byName[$name];
    }

    // 2) клиент — владелец чата
    if (!$user && $sender === 'client') {
        $tid = (int)($m['thread_id'] ?? 0);
        if ($tid > 0) {
            if (!array_key_exists($tid, $byThread)) {
                try {
                    $st = db()->prepare('SELECT u.* FROM chat_threads t
                        JOIN account_users u ON u.id = t.user_id WHERE t.id = ? LIMIT 1');
                    $st->execute([$tid]);
                    $byThread[$tid] = $st->fetch() ?: null;
                } catch (Throwable $e) {
                    $byThread[$tid] = null;
                }
            }
            $user = $byThread[$tid];
        }
    }

    // 3) последний шанс для команды — профиль разработчика
    if (!$user && $sender === 'staff' && $devUser === false) {
        try {
            $st = db()->query("SELECT * FROM account_users
                WHERE role = 'dev' AND avatar IS NOT NULL AND avatar <> '' ORDER BY id ASC LIMIT 1");
            $devUser = $st->fetch() ?: null;
        } catch (Throwable $e) {
            $devUser = null;
        }
        $user = $devUser ?: null;
    } elseif (!$user && $sender === 'staff') {
        $user = $devUser ?: null;
    }

    $url = $user ? acc_avatar_url($user) : '';
    if ($url !== '') {
        return '<img class="ch-msg-ava" src="' . e($url) . '" alt="" loading="lazy" decoding="async">';
    }

    if ($name === '') {
        $name = $sender === 'staff' ? seller_full() : 'Клиент';
    }
    return '<span class="ch-msg-ava">' . e(acc_initials($name)) . '</span>';
}

function chat_render_message(array $m, string $viewer): string
{
    $kind     = (string)$m['kind'];
    $internal = (int)$m['is_internal'] === 1;

    if ($kind === 'system') {
        return '<div class="ch-sys" data-id="' . (int)$m['id'] . '"><span>' . nl2br(e((string)$m['body'])) . '</span></div>';
    }

    $mine = ($viewer === 'staff' && (string)$m['sender'] === 'staff')
        || ($viewer === 'client' && (string)$m['sender'] === 'client');
    $meta = json_decode((string)($m['meta'] ?? ''), true);
    $meta = is_array($meta) ? $meta : [];
    $who  = $mine ? 'Вы' : (string)$m['sender_name'];
    $role = (string)($m['sender_role'] ?? '');
    $time = ru_date((string)$m['created_at'], true);

    $avatar = '';
    if (!$mine) {
        $avatar = chat_message_avatar($m);
    }

    $body = '';
    if ($kind === 'text') {
        $body = nl2br(e((string)$m['body']));
    } elseif ($kind === 'material') {
        $url = acc_safe_link((string)($meta['url'] ?? ''));
        $body = '<div class="ch-card ch-card--file">'
            . '<span class="ch-card-ico">' . acc_icon('download', 16) . '</span>'
            . '<div class="ch-card-main"><b>' . e((string)($meta['title'] ?? 'Материал')) . '</b>'
            . (!empty($meta['note']) ? '<span>' . nl2br(e((string)$meta['note'])) . '</span>' : '')
            . '</div>'
            . ($url !== '' ? '<a class="ch-card-link" href="' . e($url) . '" target="_blank" rel="noopener">Открыть ↗</a>' : '')
            . '</div>';
    } elseif ($kind === 'contract') {
        $ctr = !empty($meta['contract_id']) ? ctr_find((int)$meta['contract_id']) : null;
        if ($ctr) {
            $signed = (string)($meta['status'] ?? '') === 'signed';
            $body = '<div class="ch-card ch-card--contract">'
                . '<span class="ch-card-ico">§</span>'
                . '<div class="ch-card-main"><b>Договор № ' . e((string)($meta['num'] ?? $ctr['num'])) . ' от '
                . e(ru_date((string)($meta['doc_date'] ?? $ctr['doc_date']))) . '</b>'
                . '<span>' . ($signed ? 'Подписан клиентом' : 'На подписи — ознакомьтесь и подпишите') . '</span></div>'
                . '<div class="ch-card-links">'
                . '<a class="ch-mini" href="/contract?id=' . (int)$ctr['id'] . '&amp;fmt=pdf" target="_blank" rel="noopener">PDF</a>'
                . '<a class="ch-mini" href="/contract?id=' . (int)$ctr['id'] . '&amp;fmt=docx" target="_blank" rel="noopener">Word</a>'
                . '</div></div>';
        }
    }

    $cls = 'ch-msg ' . ($mine ? 'ch-msg--mine' : 'ch-msg--them') . ($internal ? ' ch-msg--internal' : '');
    return '<div class="' . $cls . '" data-id="' . (int)$m['id'] . '">'
        . ($avatar !== '' ? '<div class="ch-msg-who">' . $avatar . '<div class="ch-msg-top">'
        : '<div class="ch-msg-top">')
        . '<span class="ch-msg-name">' . e($who) . '</span>'
        . ($role !== '' && !$mine ? '<span class="ch-msg-role">' . e($role) . '</span>' : '')
        . ($internal ? '<span class="ch-msg-internal">' . acc_icon('lock', 11) . ' только команда</span>' : '')
        . '<span class="ch-msg-time">' . e($time) . '</span>'
        . '</div>' . ($avatar !== '' ? '</div>' : '')
        . '<div class="ch-msg-bubble">' . $body . '</div>'
        . '</div>';
}

function chat_render_head_meta(array $thread): string
{
    $status = order_status_label((string)$thread['status']);
    $late   = chat_is_late($thread);
    return '<span class="ch-pill st-' . e((string)$thread['status']) . '">' . e($status) . '</span>'
        . '<span class="ch-meta' . ($late ? ' is-late' : '') . '">' . acc_icon('calendar', 13) . ' '
        . e($thread['deadline'] !== '' ? ru_date((string)$thread['deadline']) : 'без дедлайна') . '</span>'
        . '<span class="ch-meta">№ ' . e((string)$thread['order_no'] !== '' ? (string)$thread['order_no'] : '#' . (int)$thread['id']) . '</span>';
}

function chat_render_materials(array $thread, bool $staff): string
{
    $items = chat_materials((int)$thread['id']);
    $out = '<div class="ch-panel-list">';
    if (!$items) {
        $out .= '<p class="ch-empty">Материалов пока нет.</p>';
    }
    foreach ($items as $it) {
        $url = acc_safe_link((string)$it['url']);
        $out .= '<div class="ch-file">'
            . '<span class="ch-file-ico">' . acc_icon('download', 15) . '</span>'
            . '<div class="ch-file-main"><b>' . e((string)$it['title']) . '</b>'
            . (trim((string)$it['note']) !== '' ? '<span>' . nl2br(e((string)$it['note'])) . '</span>' : '')
            . '</div>'
            . ($url !== '' ? '<a class="ch-file-link" href="' . e($url) . '" target="_blank" rel="noopener" title="Открыть материал">↗</a>' : '')
            . ($staff
                ? '<form method="post" class="ch-x" data-confirm="Удалить материал?">'
                    . csrf_field()
                    . '<input type="hidden" name="action" value="del_material">'
                    . '<input type="hidden" name="id" value="' . (int)$thread['id'] . '">'
                    . '<input type="hidden" name="material_id" value="' . (int)$it['id'] . '">'
                    . '<button type="submit" aria-label="Удалить материал">×</button></form>'
                : '')
            . '</div>';
    }
    return $out . '</div>';
}

function chat_render_tasks(array $thread, bool $staff): string
{
    $tasks = chat_tasks((int)$thread['id']);
    if (!$staff && (int)$thread['task_public'] !== 1) {
        return '<p class="ch-empty">Задачи пока скрыты.</p>';
    }
    $out = '<div class="ch-panel-list">';
    $any = false;
    foreach ($tasks as $t) {
        if (!$staff && (int)$t['is_public'] !== 1) {
            continue;
        }
        $any = true;
        $done = (int)$t['done'] === 1;
        $row = '<div class="ch-task' . ($done ? ' is-done' : '') . '">';
        if ($staff) {
            $row .= '<form method="post" class="ch-task-check">'
                . csrf_field()
                . '<input type="hidden" name="action" value="task_toggle">'
                . '<input type="hidden" name="id" value="' . (int)$thread['id'] . '">'
                . '<input type="hidden" name="task_id" value="' . (int)$t['id'] . '">'
                . '<button type="submit" title="' . ($done ? 'Вернуть в работу' : 'Отметить выполненной') . '">'
                . ($done ? acc_icon('check', 13) : '') . '</button></form>';
        } else {
            $row .= '<span class="ch-task-check is-static' . ($done ? ' is-on' : '') . '">' . ($done ? acc_icon('check', 13) : '') . '</span>';
        }
        $row .= '<span class="ch-task-title">' . e((string)$t['title']) . '</span>';
        if ($staff) {
            $row .= '<form method="post" class="ch-x" title="' . ((int)$t['is_public'] === 1 ? 'Скрыть от клиента' : 'Показать клиенту') . '">'
                . csrf_field()
                . '<input type="hidden" name="action" value="task_public">'
                . '<input type="hidden" name="id" value="' . (int)$thread['id'] . '">'
                . '<input type="hidden" name="task_id" value="' . (int)$t['id'] . '">'
                . '<button type="submit" class="ch-eye' . ((int)$t['is_public'] === 1 ? ' is-on' : '') . '">' . ((int)$t['is_public'] === 1 ? '◉' : '○') . '</button></form>'
                . '<form method="post" class="ch-x" data-confirm="Удалить задачу?">'
                . csrf_field()
                . '<input type="hidden" name="action" value="del_task">'
                . '<input type="hidden" name="id" value="' . (int)$thread['id'] . '">'
                . '<input type="hidden" name="task_id" value="' . (int)$t['id'] . '">'
                . '<button type="submit" aria-label="Удалить">×</button></form>';
        }
        $row .= '</div>';
        $out .= $row;
    }
    if (!$any) {
        $out .= '<p class="ch-empty">Задач пока нет.</p>';
    }
    return $out . '</div>';
}

function chat_render_contract(array $thread, bool $staff): string
{
    $cid = (int)$thread['contract_id'];
    $ctr = $cid > 0 ? ctr_find($cid) : null;
    $status = (string)$thread['contract_status'];
    if (!$ctr) {
        return '<p class="ch-empty">Договор ещё не отправлен.</p>';
    }
    $signed = $status === 'signed';
    $out = '<div class="ch-contract' . ($signed ? ' is-signed' : '') . '">'
        . '<div class="ch-contract-top"><b>№ ' . e((string)$ctr['num']) . '</b>'
        . '<span class="ch-pill ' . ($signed ? 'st-done' : 'st-work') . '">' . ($signed ? 'Подписан' : 'На подписи') . '</span></div>'
        . '<div class="ch-contract-date">от ' . e(ru_date((string)$ctr['doc_date'])) . '</div>'
        . '<div class="ch-card-links">'
        . '<a class="ch-mini" href="/contract?id=' . $cid . '&amp;fmt=pdf" target="_blank" rel="noopener">PDF</a>'
        . '<a class="ch-mini" href="/contract?id=' . $cid . '&amp;fmt=docx" target="_blank" rel="noopener">Word</a>'
        . '</div>';
    if (!$staff && !$signed) {
        $out .= '<form method="post" class="ch-sign" action="' . e(acc_form_url('/chat.php')) . '">'
            . csrf_field()
            . '<input type="hidden" name="action" value="sign_contract">'
            . '<input type="hidden" name="id" value="' . (int)$thread['id'] . '">'
            . '<button type="submit" class="btn btn-primary btn-sm">Подписать договор</button>'
            . '</form>';
    }
    return $out . '</div>';
}

function chat_render_info_cards(array $thread, bool $staff): string
{
    $html = '<div class="ch-card-info">'
        . '<div class="ch-info-row"><span>Сумма</span><b>' . money((int)$thread['price']) . '</b></div>'
        . ((int)$thread['prepay'] > 0 ? '<div class="ch-info-row"><span>Аванс</span><b>' . money((int)$thread['prepay']) . '</b></div>' : '')
        . '<div class="ch-info-row"><span>Дедлайн</span><b>' . e($thread['deadline'] !== '' ? ru_date((string)$thread['deadline']) : '—') . '</b></div>'
        . '<div class="ch-info-row"><span>Статус</span><b>' . e(order_status_label((string)$thread['status'])) . '</b></div>'
        . '</div>';
    if (trim((string)($thread['tz'] ?? '')) !== '') {
        $html .= '<div class="ch-tz"><div class="ch-panel-label">ТЗ / описание</div>'
            . '<div class="ch-tz-text">' . nl2br(e((string)$thread['tz'])) . '</div></div>';
    }
    return $html;
}
