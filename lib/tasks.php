<?php
declare(strict_types=1);

/**
 * ============================================================
 *  aura•sites — таскбар по заказу (в духе Яндекс Трекера)
 * ============================================================
 *  Задачи хранятся в chat_tasks (расширенные поля) + чек-листы
 *  в chat_task_checks. Клиент видит таскбар ТОЛЬКО для чтения
 *  и только когда разработчик включил переключатель
 *  chat_threads.task_public (одна кнопка в админке).
 *
 *  Создавать, менять и писать в таскбаре клиент не может:
 *  все изменяющие функции вызываются только из админки.
 * ============================================================
 */

require_once __DIR__ . '/helpers.php';

/* =====================================================================
   1. СХЕМА (миграция поверх chat_tasks)
   ===================================================================== */

function tasks_schema(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    if (setting('tasks_schema_v1', '0') === '1') {
        return;
    }

    // Поля, которых не было в старой простой таблице задач.
    $cols = [
        'num'         => 'INT NOT NULL DEFAULT 0',
        'type'        => "VARCHAR(16) NOT NULL DEFAULT 'task'",
        'status'      => "VARCHAR(16) NOT NULL DEFAULT 'open'",
        'priority'    => "VARCHAR(16) NOT NULL DEFAULT 'normal'",
        'due'         => "VARCHAR(10) NOT NULL DEFAULT ''",
        'assignee'    => "VARCHAR(160) NOT NULL DEFAULT ''",
        'description' => 'TEXT',
        'tags'        => "VARCHAR(255) NOT NULL DEFAULT ''",
        'closed_at'   => "VARCHAR(19) NOT NULL DEFAULT ''",
    ];
    foreach ($cols as $name => $sql) {
        try {
            db()->exec('ALTER TABLE chat_tasks ADD COLUMN ' . $name . ' ' . $sql);
        } catch (Throwable $e) {
            /* колонка уже есть */
        }
    }

    $sqlite = db_driver() === 'sqlite';
    $pk  = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY';
    $opt = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

    db()->exec("CREATE TABLE IF NOT EXISTS chat_task_checks (
        id $pk,
        task_id INT NOT NULL DEFAULT 0,
        thread_id INT NOT NULL DEFAULT 0,
        title VARCHAR(255) NOT NULL DEFAULT '',
        done INT NOT NULL DEFAULT 0,
        pos INT NOT NULL DEFAULT 0,
        created_at VARCHAR(19) NOT NULL DEFAULT ''
    )$opt");

    foreach ([
        'CREATE INDEX idx_chat_check_task ON chat_task_checks (task_id, pos)',
        'CREATE INDEX idx_chat_task_num ON chat_tasks (thread_id, num)',
    ] as $sql) {
        try { db()->exec($sql); } catch (Throwable $e) { /* индекс уже есть */ }
    }

    /* Перенос старых задач: num по порядку, статус из done. */
    try {
        $rows = db()->query('SELECT id, thread_id, done FROM chat_tasks WHERE num = 0 ORDER BY thread_id ASC, id ASC')->fetchAll();
        $perThread = [];
        foreach ($rows as $r) {
            $tid = (int)$r['thread_id'];
            if (!isset($perThread[$tid])) {
                $st = db()->prepare('SELECT COALESCE(MAX(num), 0) FROM chat_tasks WHERE thread_id = ?');
                $st->execute([$tid]);
                $perThread[$tid] = (int)$st->fetchColumn();
            }
            $perThread[$tid]++;
            db()->prepare('UPDATE chat_tasks SET num = ?, status = ? WHERE id = ?')
                ->execute([$perThread[$tid], (int)$r['done'] === 1 ? 'done' : 'open', (int)$r['id']]);
        }
    } catch (Throwable $e) {
        /* некритично */
    }

    set_setting('tasks_schema_v1', '1');
}

/* =====================================================================
   2. СЛОВАРИ
   ===================================================================== */

/** @return array<string,string> */
function task_statuses(): array
{
    return [
        'open'     => 'Открыта',
        'progress' => 'В работе',
        'review'   => 'На проверке',
        'done'     => 'Закрыта',
        'hold'     => 'Отложена',
    ];
}

/** @return array<string,string> */
function task_priorities(): array
{
    return [
        'low'      => 'Низкий',
        'normal'   => 'Средний',
        'high'     => 'Высокий',
        'critical' => 'Критичный',
    ];
}

/** @return array<string,string> */
function task_types(): array
{
    return [
        'task'     => 'Задача',
        'bug'      => 'Ошибка',
        'feature'  => 'Улучшение',
        'research' => 'Исследование',
    ];
}

function task_status_label(string $s): string
{
    return task_statuses()[$s] ?? $s;
}

function task_priority_label(string $s): string
{
    return task_priorities()[$s] ?? $s;
}

function task_type_label(string $s): string
{
    return task_types()[$s] ?? $s;
}

/** Ключ задачи в стиле трекера: T-12. */
function task_key(array $t): string
{
    $n = (int)($t['num'] ?? 0);
    if ($n <= 0) {
        $n = (int)($t['id'] ?? 0);
    }
    return 'T-' . $n;
}

function task_is_overdue(array $t): bool
{
    $due = (string)($t['due'] ?? '');
    return $due !== ''
        && $due < date('Y-m-d')
        && (string)($t['status'] ?? 'open') !== 'done';
}

/** @return array<int,string> */
function task_tags(array $t): array
{
    $raw = trim((string)($t['tags'] ?? ''));
    if ($raw === '') {
        return [];
    }
    $out = [];
    foreach (preg_split('/[,;]+/u', $raw) ?: [] as $tag) {
        $tag = trim($tag);
        if ($tag !== '') {
            $out[] = $tag;
        }
    }
    return array_slice($out, 0, 8);
}

/* =====================================================================
   3. ЧТЕНИЕ
   ===================================================================== */

function task_find(int $taskId, ?int $threadId = null): ?array
{
    if ($taskId <= 0) {
        return null;
    }
    if ($threadId !== null) {
        $st = db()->prepare('SELECT * FROM chat_tasks WHERE id = ? AND thread_id = ? LIMIT 1');
        $st->execute([$taskId, $threadId]);
    } else {
        $st = db()->prepare('SELECT * FROM chat_tasks WHERE id = ? LIMIT 1');
        $st->execute([$taskId]);
    }
    $t = $st->fetch();
    return $t ?: null;
}

/**
 * Задачи чата. Сортировка как в трекере: сначала активные, потом закрытые.
 * @return array<int,array>
 */
function task_list(int $threadId, bool $onlyPublic = false, string $status = ''): array
{
    $sql = 'SELECT * FROM chat_tasks WHERE thread_id = ?';
    $args = [$threadId];
    if ($onlyPublic) {
        $sql .= ' AND is_public = 1';
    }
    if ($status !== '' && isset(task_statuses()[$status])) {
        $sql .= ' AND status = ?';
        $args[] = $status;
    }
    $st = db()->prepare($sql);
    $st->execute($args);
    $rows = $st->fetchAll();

    $weight = array_flip(array_keys(task_statuses()));
    usort($rows, static function (array $a, array $b) use ($weight): int {
        $wa = $weight[(string)$a['status']] ?? 9;
        $wb = $weight[(string)$b['status']] ?? 9;
        if ($wa !== $wb) {
            return $wa <=> $wb;
        }
        $da = (string)($a['due'] ?? '');
        $db = (string)($b['due'] ?? '');
        if ($da !== $db) {
            if ($da === '') return 1;
            if ($db === '') return -1;
            return strcmp($da, $db);
        }
        return (int)$a['id'] <=> (int)$b['id'];
    });
    return $rows;
}

/** @return array<int,array> чек-лист одной задачи */
function task_checks(int $taskId): array
{
    $st = db()->prepare('SELECT * FROM chat_task_checks WHERE task_id = ? ORDER BY pos ASC, id ASC');
    $st->execute([$taskId]);
    return $st->fetchAll();
}

/**
 * Чек-листы пачкой: [task_id => [строки]].
 * @param array<int,int|string> $taskIds
 * @return array<int,array<int,array>>
 */
function task_checks_all(array $taskIds): array
{
    $ids = array_values(array_filter(array_map('intval', $taskIds), static fn(int $v): bool => $v > 0));
    if (!$ids) {
        return [];
    }
    $in = implode(',', array_fill(0, count($ids), '?'));
    $st = db()->prepare('SELECT * FROM chat_task_checks WHERE task_id IN (' . $in . ') ORDER BY task_id ASC, pos ASC, id ASC');
    $st->execute($ids);
    $out = [];
    foreach ($st->fetchAll() as $row) {
        $out[(int)$row['task_id']][] = $row;
    }
    return $out;
}

/** @return array{total:int,done:int,overdue:int,pct:int,by:array<string,int>} */
function task_stats(int $threadId, bool $onlyPublic = false): array
{
    $tasks = task_list($threadId, $onlyPublic);
    $by = array_fill_keys(array_keys(task_statuses()), 0);
    $total = 0;
    $done = 0;
    $overdue = 0;
    foreach ($tasks as $t) {
        $s = (string)$t['status'];
        if (isset($by[$s])) {
            $by[$s]++;
        }
        $total++;
        if ($s === 'done') {
            $done++;
        }
        if (task_is_overdue($t)) {
            $overdue++;
        }
    }
    return [
        'total'   => $total,
        'done'    => $done,
        'overdue' => $overdue,
        'pct'     => $total > 0 ? (int)round($done / $total * 100) : 0,
        'by'      => $by,
    ];
}

/* =====================================================================
   4. ЗАПИСЬ (только админка)
   ===================================================================== */

function task_next_num(int $threadId): int
{
    $st = db()->prepare('SELECT COALESCE(MAX(num), 0) FROM chat_tasks WHERE thread_id = ?');
    $st->execute([$threadId]);
    return (int)$st->fetchColumn() + 1;
}

/** Системная запись в чат о задаче (если таскбар раскрыт клиенту). */
function task_say(int $threadId, int $taskId, string $text): void
{
    if (!function_exists('chat_system')) {
        return;
    }
    try {
        $thread = db()->prepare('SELECT task_public FROM chat_threads WHERE id = ?');
        $thread->execute([$threadId]);
        $pub = (int)$thread->fetchColumn();
        $task = task_find($taskId, $threadId);
        if ($pub === 1 && $task && (int)$task['is_public'] === 1) {
            chat_system($threadId, $text);
        }
    } catch (Throwable $e) {
        /* некритично */
    }
}

/** @param array<string,mixed> $in */
function task_clean(array $in): array
{
    $title = trim((string)($in['title'] ?? ''));
    $title = mb_substr($title, 0, 255);

    $status = (string)($in['status'] ?? 'open');
    if (!isset(task_statuses()[$status])) {
        $status = 'open';
    }
    $priority = (string)($in['priority'] ?? 'normal');
    if (!isset(task_priorities()[$priority])) {
        $priority = 'normal';
    }
    $type = (string)($in['type'] ?? 'task');
    if (!isset(task_types()[$type])) {
        $type = 'task';
    }

    $due = trim((string)($in['due'] ?? ''));
    if ($due !== '') {
        $d = DateTime::createFromFormat('Y-m-d', $due);
        if (!$d || $d->format('Y-m-d') !== $due) {
            $due = '';
        }
    }

    $assignee = mb_substr(trim((string)($in['assignee'] ?? '')), 0, 160);

    $tags = [];
    foreach (preg_split('/[,;]+/u', (string)($in['tags'] ?? '')) ?: [] as $tag) {
        $tag = trim($tag);
        if ($tag !== '') {
            $tags[] = mb_substr($tag, 0, 40);
        }
    }
    $tags = mb_substr(implode(', ', array_slice(array_unique($tags), 0, 8)), 0, 255);

    $desc = str_replace(["\r\n", "\r"], "\n", trim((string)($in['description'] ?? '')));
    $desc = mb_substr($desc, 0, 5000);

    return [
        'title'       => $title,
        'type'        => $type,
        'status'      => $status,
        'priority'    => $priority,
        'due'         => $due,
        'assignee'    => $assignee,
        'description' => $desc,
        'tags'        => $tags,
    ];
}

/** @param array<string,mixed> $d */
function task_create(int $threadId, array $d): int
{
    $c = task_clean($d);
    if ($c['title'] === '') {
        return 0;
    }
    $now = date('Y-m-d H:i:s');
    $pub = array_key_exists('is_public', $d) ? ((int)$d['is_public'] === 1 ? 1 : 0) : 1;
    $done = $c['status'] === 'done' ? 1 : 0;
    $num = task_next_num($threadId);

    db()->prepare('INSERT INTO chat_tasks
        (thread_id, num, title, type, status, priority, due, assignee, description, tags, done, is_public, closed_at, created_at, updated_at)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([
            $threadId, $num, $c['title'], $c['type'], $c['status'], $c['priority'], $c['due'],
            $c['assignee'], $c['description'] !== '' ? $c['description'] : null, $c['tags'],
            $done, $pub, $done ? $now : '', $now, $now,
        ]);
    $id = (int)db()->lastInsertId();

    task_say($threadId, $id, 'Новая задача ' . task_key(['num' => $num, 'id' => $id]) . ': ' . $c['title']);
    return $id;
}

/** @param array<string,mixed> $d */
function task_update(int $taskId, int $threadId, array $d): bool
{
    $task = task_find($taskId, $threadId);
    if (!$task) {
        return false;
    }
    $c = task_clean(array_merge($task, $d));
    if ($c['title'] === '') {
        $c['title'] = (string)$task['title'];
    }
    $pub = array_key_exists('is_public', $d) ? ((int)$d['is_public'] === 1 ? 1 : 0) : (int)$task['is_public'];
    $now = date('Y-m-d H:i:s');
    $done = $c['status'] === 'done' ? 1 : 0;
    $closedAt = $done ? ((string)$task['status'] === 'done' && (string)$task['closed_at'] !== '' ? (string)$task['closed_at'] : $now) : '';

    db()->prepare('UPDATE chat_tasks SET title=?, type=?, status=?, priority=?, due=?, assignee=?, description=?, tags=?, done=?, is_public=?, closed_at=?, updated_at=? WHERE id=? AND thread_id=?')
        ->execute([
            $c['title'], $c['type'], $c['status'], $c['priority'], $c['due'], $c['assignee'],
            $c['description'] !== '' ? $c['description'] : null, $c['tags'],
            $done, $pub, $closedAt, $now, $taskId, $threadId,
        ]);

    if ((string)$task['status'] !== $c['status']) {
        task_say($threadId, $taskId, 'Задача ' . task_key($task) . ' «' . $c['title'] . '»: '
            . task_status_label((string)$task['status']) . ' → ' . task_status_label($c['status']));
    }
    return true;
}

function task_set_status(int $taskId, int $threadId, string $status): bool
{
    if (!isset(task_statuses()[$status])) {
        return false;
    }
    $task = task_find($taskId, $threadId);
    if (!$task) {
        return false;
    }
    if ((string)$task['status'] === $status) {
        return true;
    }
    $now = date('Y-m-d H:i:s');
    $done = $status === 'done' ? 1 : 0;
    db()->prepare('UPDATE chat_tasks SET status=?, done=?, closed_at=?, updated_at=? WHERE id=? AND thread_id=?')
        ->execute([$status, $done, $done ? $now : '', $now, $taskId, $threadId]);

    task_say($threadId, $taskId, 'Задача ' . task_key($task) . ' «' . (string)$task['title'] . '»: '
        . task_status_label((string)$task['status']) . ' → ' . task_status_label($status));
    return true;
}

function task_set_public(int $taskId, int $threadId, ?bool $pub = null): int
{
    $task = task_find($taskId, $threadId);
    if (!$task) {
        return 0;
    }
    $val = $pub === null ? ((int)$task['is_public'] === 1 ? 0 : 1) : ($pub ? 1 : 0);
    db()->prepare('UPDATE chat_tasks SET is_public=?, updated_at=? WHERE id=? AND thread_id=?')
        ->execute([$val, date('Y-m-d H:i:s'), $taskId, $threadId]);
    return $val;
}

function task_delete(int $taskId, int $threadId): void
{
    db()->prepare('DELETE FROM chat_tasks WHERE id = ? AND thread_id = ?')->execute([$taskId, $threadId]);
    db()->prepare('DELETE FROM chat_task_checks WHERE task_id = ? AND thread_id = ?')->execute([$taskId, $threadId]);
}

/* ---------- чек-листы ---------- */

function task_check_add(int $taskId, int $threadId, string $title): int
{
    $title = mb_substr(trim($title), 0, 255);
    if ($title === '') {
        return 0;
    }
    $st = db()->prepare('SELECT COALESCE(MAX(pos), 0) FROM chat_task_checks WHERE task_id = ?');
    $st->execute([$taskId]);
    $pos = (int)$st->fetchColumn() + 1;
    db()->prepare('INSERT INTO chat_task_checks (task_id, thread_id, title, done, pos, created_at) VALUES (?,?,?,?,?,?)')
        ->execute([$taskId, $threadId, $title, 0, $pos, date('Y-m-d H:i:s')]);
    db()->prepare('UPDATE chat_tasks SET updated_at = ? WHERE id = ?')->execute([date('Y-m-d H:i:s'), $taskId]);
    return (int)db()->lastInsertId();
}

/** Добавить пункты списком: каждая строка — отдельный пункт. */
function task_checks_add_lines(int $taskId, int $threadId, string $lines): int
{
    $n = 0;
    foreach (preg_split('/\n+/u', str_replace(["\r\n", "\r"], "\n", $lines)) ?: [] as $line) {
        $line = trim(preg_replace('/^\s*[-*•\d.)]+\s*/u', '', $line) ?? $line);
        if ($line !== '' && task_check_add($taskId, $threadId, $line) > 0) {
            $n++;
        }
    }
    return $n;
}

function task_check_toggle(int $checkId, int $threadId): int
{
    $st = db()->prepare('SELECT * FROM chat_task_checks WHERE id = ? AND thread_id = ? LIMIT 1');
    $st->execute([$checkId, $threadId]);
    $c = $st->fetch();
    if (!$c) {
        return -1;
    }
    $done = (int)$c['done'] === 1 ? 0 : 1;
    db()->prepare('UPDATE chat_task_checks SET done = ? WHERE id = ?')->execute([$done, $checkId]);
    db()->prepare('UPDATE chat_tasks SET updated_at = ? WHERE id = ?')->execute([date('Y-m-d H:i:s'), (int)$c['task_id']]);
    return $done;
}

function task_check_delete(int $checkId, int $threadId): void
{
    db()->prepare('DELETE FROM chat_task_checks WHERE id = ? AND thread_id = ?')->execute([$checkId, $threadId]);
}

/* =====================================================================
   5. ФОРМАТИРОВАНИЕ (мини-Markdown)
   ===================================================================== */

function task_inline(string $s): string
{
    $s = e($s);
    $s = preg_replace('/`([^`]+)`/u', '<code>$1</code>', $s) ?? $s;
    $s = preg_replace('/\*\*([^*]+)\*\*/u', '<b>$1</b>', $s) ?? $s;
    $s = preg_replace('/(?<![\w*])\*([^*\n]+)\*(?![\w*])/u', '<i>$1</i>', $s) ?? $s;
    $s = preg_replace('~(?<!["=>])(https?://[^\s<>"]+)~u', '<a href="$1" target="_blank" rel="noopener">$1</a>', $s) ?? $s;
    return $s;
}

/** Описание задачи: абзацы, списки, **жирный**, *курсив*, `код`, ссылки. */
function task_fmt(string $text): string
{
    $text = trim(str_replace(["\r\n", "\r"], "\n", $text));
    if ($text === '') {
        return '';
    }
    $out = '';
    $list = '';
    $flush = static function () use (&$out, &$list): void {
        if ($list !== '') {
            $out .= '</' . $list . '>';
            $list = '';
        }
    };
    foreach (explode("\n", $text) as $line) {
        $line = rtrim($line);
        if (preg_match('/^\s*[-*•]\s+(.+)$/u', $line, $m)) {
            if ($list !== 'ul') {
                $flush();
                $out .= '<ul>';
                $list = 'ul';
            }
            $out .= '<li>' . task_inline($m[1]) . '</li>';
            continue;
        }
        if (preg_match('/^\s*\d+[.)]\s+(.+)$/u', $line, $m)) {
            if ($list !== 'ol') {
                $flush();
                $out .= '<ol>';
                $list = 'ol';
            }
            $out .= '<li>' . task_inline($m[1]) . '</li>';
            continue;
        }
        $flush();
        if (trim($line) === '') {
            continue;
        }
        $out .= '<p>' . task_inline($line) . '</p>';
    }
    $flush();
    return $out;
}

/** Иконка типа задачи. */
function task_type_ico(string $type): string
{
    return match ($type) {
        'bug'      => '!',
        'feature'  => '↑',
        'research' => '?',
        default    => '✓',
    };
}

/** @return array{html:string,checks:int,checks_done:int} */
function task_progress(array $checks): array
{
    $total = count($checks);
    $done = 0;
    foreach ($checks as $c) {
        if ((int)$c['done'] === 1) {
            $done++;
        }
    }
    return ['html' => $total > 0 ? $done . '/' . $total : '', 'checks' => $total, 'checks_done' => $done];
}

/* =====================================================================
   6. РЕНДЕР: компактный блок для чата
   ===================================================================== */

function tasks_render_compact(array $thread, bool $staff): string
{
    $threadId = (int)$thread['id'];
    if (!$staff && (int)$thread['task_public'] !== 1) {
        return '<p class="ch-empty">Задачи пока скрыты.</p>';
    }
    $tasks = task_list($threadId, !$staff);
    $checks = task_checks_all(array_column($tasks, 'id'));
    $stats = task_stats($threadId, !$staff);
    $url = ($staff ? '/admin/tasks?id=' : '/tasks?id=') . $threadId;

    $out = '<div class="tq-mini">'
        . '<div class="tq-mini-prog"><i style="width:' . (int)$stats['pct'] . '%"></i></div>'
        . '<div class="tq-mini-stat">' . (int)$stats['done'] . ' из ' . (int)$stats['total'] . ' закрыто'
        . ($stats['overdue'] > 0 ? ' · <b class="tq-over">' . (int)$stats['overdue'] . ' просрочено</b>' : '')
        . '</div>';

    if ($tasks) {
        $out .= '<ul class="tq-mini-list">';
        $shown = 0;
        foreach ($tasks as $t) {
            if ($shown >= 5) {
                break;
            }
            $shown++;
            $st = (string)$t['status'];
            $over = task_is_overdue($t);
            $p = task_progress($checks[(int)$t['id']] ?? []);
            $out .= '<li class="tq-mini-row' . ($st === 'done' ? ' is-done' : '') . '">'
                . '<span class="tq-dot tq-dot--' . e($st) . '"></span>'
                . '<span class="tq-mini-key">' . e(task_key($t)) . '</span>'
                . '<span class="tq-mini-title">' . e((string)$t['title']) . '</span>'
                . ($p['checks'] > 0 ? '<span class="tq-mini-chk">' . (int)$p['checks_done'] . '/' . (int)$p['checks'] . '</span>' : '')
                . ((string)$t['due'] !== '' ? '<span class="tq-mini-due' . ($over ? ' is-over' : '') . '">' . e(ru_date((string)$t['due'])) . '</span>' : '')
                . '</li>';
        }
        $out .= '</ul>';
        if (count($tasks) > 5) {
            $out .= '<div class="tq-mini-more">ещё ' . (count($tasks) - 5) . ' ' . (count($tasks) - 5 === 1 ? 'задача' : 'задач') . '</div>';
        }
    } else {
        $out .= '<p class="ch-empty" style="margin-top:8px">Задач пока нет.</p>';
    }

    $out .= '<a class="tq-mini-link" href="' . e($url) . '">Открыть таскбар →</a></div>';
    return $out;
}

/* =====================================================================
   7. РЕНДЕР: список (страница таскбара)
   ===================================================================== */

function task_status_chip(string $status): string
{
    return '<span class="tq-st tq-st--' . e($status) . '">' . e(task_status_label($status)) . '</span>';
}

function task_priority_chip(string $priority): string
{
    if ($priority === 'normal') {
        return '<span class="tq-pr tq-pr--normal" title="Приоритет: средний">—</span>';
    }
    $glyph = ['low' => '▽', 'high' => '△', 'critical' => '▲'][$priority] ?? '—';
    return '<span class="tq-pr tq-pr--' . e($priority) . '" title="Приоритет: ' . e(task_priority_label($priority)) . '">' . $glyph . '</span>';
}

function task_due_html(array $t): string
{
    $due = (string)($t['due'] ?? '');
    if ($due === '') {
        return '<span class="tq-due">—</span>';
    }
    $over = task_is_overdue($t);
    $title = $over ? 'Просрочено' : 'Дедлайн';
    return '<span class="tq-due' . ($over ? ' is-over' : '') . '" title="' . $title . '">' . e(ru_date($due)) . '</span>';
}

function task_assignee_html(array $t): string
{
    $name = trim((string)($t['assignee'] ?? ''));
    if ($name === '') {
        return '<span class="tq-who is-empty" title="Исполнитель не назначен">·</span>';
    }
    return '<span class="tq-who" title="Исполнитель: ' . e($name) . '">' . e(acc_initials($name)) . '</span>';
}

/**
 * Список задач как таблица трекера.
 * @param array<string,mixed> $opt ['status'=>фильтр, 'open'=>id раскрытой задачи, 'empty'=>текст]
 */
function tasks_render_list(array $thread, bool $staff, array $opt = []): string
{
    $threadId = (int)$thread['id'];
    $filter = (string)($opt['status'] ?? '');
    $openId = (int)($opt['open'] ?? 0);
    $allTasks = task_list($threadId, !$staff);
    $tasks = $filter !== '' ? task_list($threadId, !$staff, $filter) : $allTasks;
    $checks = task_checks_all(array_column($tasks, 'id'));

    if (!$tasks) {
        return '<div class="tq-empty">' . e((string)($opt['empty'] ?? ($staff
            ? 'Задач пока нет — создайте первую: она появится здесь и в чате.'
            : 'Задач пока нет.'))) . '</div>';
    }

    $out = '<div class="tq" data-tq-list>';
    $out .= '<div class="tq-row tq-row--head">'
        . '<span class="tq-key">Ключ</span>'
        . '<span class="tq-type"></span>'
        . '<span class="tq-title">Задача</span>'
        . '<span class="tq-st">Статус</span>'
        . '<span class="tq-pr">Приор.</span>'
        . '<span class="tq-due">Дедлайн</span>'
        . '<span class="tq-chk">Чек-лист</span>'
        . '<span class="tq-who">Исп.</span>'
        . '</div>';

    foreach ($tasks as $t) {
        $tid = (int)$t['id'];
        $st = (string)$t['status'];
        $tl = $checks[$tid] ?? [];
        $p = task_progress($tl);
        $over = task_is_overdue($t);
        $private = (int)$t['is_public'] !== 1;

        $out .= '<details class="tq-item' . ($over ? ' is-over' : '') . ($st === 'done' ? ' is-done' : '') . ($private ? ' is-private' : '') . '"'
            . ' id="task-' . $tid . '" data-id="' . $tid . '" data-status="' . e($st) . '"'
            . ($openId === $tid ? ' open' : '') . '>';

        $out .= '<summary class="tq-row">'
            . '<span class="tq-key">' . e(task_key($t)) . '</span>'
            . '<span class="tq-type tq-type--' . e((string)$t['type']) . '" title="' . e(task_type_label((string)$t['type'])) . '">' . e(task_type_ico((string)$t['type'])) . '</span>'
            . '<span class="tq-title">' . e((string)$t['title']) . '</span>'
            . task_status_chip($st)
            . task_priority_chip((string)$t['priority'])
            . task_due_html($t)
            . '<span class="tq-chk">' . ($p['checks'] > 0 ? (int)$p['checks_done'] . '/' . (int)$p['checks'] : '—') . '</span>'
            . task_assignee_html($t)
            . '</summary>';

        $out .= '<div class="tq-body">';

        /* описание */
        if (!$staff) {
            if (trim((string)($t['description'] ?? '')) !== '') {
                $out .= '<div class="tq-desc">' . task_fmt((string)$t['description']) . '</div>';
            }
            $tags = task_tags($t);
            if ($tags) {
                $out .= '<div class="tq-tags">' . implode('', array_map(static fn(string $g): string => '<span class="tq-tag">' . e($g) . '</span>', $tags)) . '</div>';
            }
            if ($tl) {
                $out .= '<ul class="tq-cl">';
                foreach ($tl as $c) {
                    $cd = (int)$c['done'] === 1;
                    $out .= '<li class="tq-cl-item' . ($cd ? ' is-done' : '') . '"><span class="tq-cl-box">' . ($cd ? acc_icon('check', 12) : '') . '</span>' . e((string)$c['title']) . '</li>';
                }
                $out .= '</ul>';
            }
            $out .= '<div class="tq-meta-line">Создана ' . e(ru_date(substr((string)$t['created_at'], 0, 10)))
                . ((string)$t['status'] === 'done' && (string)$t['closed_at'] !== '' ? ' · закрыта ' . e(ru_date(substr((string)$t['closed_at'], 0, 10))) : '')
                . '</div>';
        } else {
            $out .= tasks_render_edit_form($t, $tl, $threadId);
        }

        $out .= '</div></details>';
    }
    $out .= '</div>';
    return $out;
}

/** Форма редактирования задачи (только админка). */
function tasks_render_edit_form(array $t, array $checks, int $threadId): string
{
    $tid = (int)$t['id'];
    $out = '';

    /* чек-лист: отдельные мини-формы (нельзя вкладывать формы друг в друга) */
    $out .= '<div class="tq-block">';
    $out .= '<div class="tq-block-label">Чек-лист' . ($checks ? ' · ' . count(array_filter($checks, static fn(array $c): bool => (int)$c['done'] === 1)) . '/' . count($checks) : '') . '</div>';
    if ($checks) {
        $out .= '<ul class="tq-cl tq-cl--edit">';
        foreach ($checks as $c) {
            $cid = (int)$c['id'];
            $cd = (int)$c['done'] === 1;
            $out .= '<li class="tq-cl-item' . ($cd ? ' is-done' : '') . '">'
                . '<form method="post" class="tq-cl-f">' . csrf_field()
                . '<input type="hidden" name="action" value="check_toggle">'
                . '<input type="hidden" name="id" value="' . $threadId . '">'
                . '<input type="hidden" name="task_id" value="' . $tid . '">'
                . '<input type="hidden" name="check_id" value="' . $cid . '">'
                . '<button type="submit" class="tq-cl-box" title="' . ($cd ? 'Снять отметку' : 'Отметить выполненным') . '">' . ($cd ? acc_icon('check', 12) : '') . '</button>'
                . '</form>'
                . '<span class="tq-cl-title">' . e((string)$c['title']) . '</span>'
                . '<form method="post" class="tq-cl-x">' . csrf_field()
                . '<input type="hidden" name="action" value="check_del">'
                . '<input type="hidden" name="id" value="' . $threadId . '">'
                . '<input type="hidden" name="task_id" value="' . $tid . '">'
                . '<input type="hidden" name="check_id" value="' . $cid . '">'
                . '<button type="submit" title="Удалить пункт" aria-label="Удалить пункт">×</button>'
                . '</form>'
                . '</li>';
        }
        $out .= '</ul>';
    }
    $out .= '</div>';

    /* основная форма */
    $out .= '<form method="post" class="tq-edit" id="tq-f-' . $tid . '">' . csrf_field()
        . '<input type="hidden" name="action" value="save">'
        . '<input type="hidden" name="id" value="' . $threadId . '">'
        . '<input type="hidden" name="task_id" value="' . $tid . '">';

    $out .= '<label class="tq-f tq-f--wide">Название<input type="text" name="title" maxlength="255" required value="' . e((string)$t['title']) . '"></label>';

    $out .= '<div class="tq-grid">';
    $out .= '<label class="tq-f">Статус<select name="status">';
    foreach (task_statuses() as $k => $label) {
        $out .= '<option value="' . e($k) . '"' . ((string)$t['status'] === $k ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    $out .= '</select></label>';

    $out .= '<label class="tq-f">Приоритет<select name="priority">';
    foreach (task_priorities() as $k => $label) {
        $out .= '<option value="' . e($k) . '"' . ((string)$t['priority'] === $k ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    $out .= '</select></label>';

    $out .= '<label class="tq-f">Тип<select name="type">';
    foreach (task_types() as $k => $label) {
        $out .= '<option value="' . e($k) . '"' . ((string)$t['type'] === $k ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    $out .= '</select></label>';

    $out .= '<label class="tq-f">Дедлайн<input type="date" name="due" value="' . e((string)$t['due']) . '"></label>';
    $out .= '<label class="tq-f">Исполнитель<input type="text" name="assignee" maxlength="160" placeholder="Имя или ник" value="' . e((string)$t['assignee']) . '"></label>';
    $out .= '<label class="tq-f">Теги<input type="text" name="tags" maxlength="255" placeholder="дизайн, вёрстка, срочно" value="' . e((string)$t['tags']) . '"></label>';
    $out .= '</div>';

    $out .= '<label class="tq-f tq-f--wide">Описание<textarea name="description" rows="4" maxlength="5000" placeholder="Что нужно сделать. Поддерживается **жирный**, *курсив*, `код`, списки через «- ».">' . e((string)$t['description']) . '</textarea></label>';

    $out .= '<label class="tq-f tq-f--wide">Добавить пункты чек-листа<textarea name="checks_add" rows="2" maxlength="1500" placeholder="По одному пункту в строке"></textarea></label>';

    $out .= '<div class="tq-actions">'
        . '<label class="tq-eye"><input type="checkbox" name="is_public" value="1"' . ((int)$t['is_public'] === 1 ? ' checked' : '') . '> Видно клиенту</label>'
        . '<button type="submit" class="btn btn-primary btn-sm">Сохранить задачу</button>'
        . '<span class="tq-spacer"></span>'
        . '<button type="submit" name="action" value="delete" formnovalidate class="btn btn-danger btn-sm tq-del" onclick="return confirm(\'Удалить задачу и её чек-лист?\')">Удалить</button>'
        . '</div>';

    $out .= '</form>';

    return $out;
}

/* =====================================================================
   8. РЕНДЕР: доска (kanban по статусам)
   ===================================================================== */

function tasks_render_board(array $thread, bool $staff): string
{
    $threadId = (int)$thread['id'];
    $tasks = task_list($threadId, !$staff);
    $checks = task_checks_all(array_column($tasks, 'id'));

    $out = '<div class="tq-board' . ($staff ? ' is-staff' : '') . '" data-tq-board>';
    foreach (task_statuses() as $stKey => $stLabel) {
        $col = array_values(array_filter($tasks, static fn(array $t): bool => (string)$t['status'] === $stKey));
        $out .= '<div class="tq-col" data-status="' . e($stKey) . '">'
            . '<div class="tq-col-head"><span class="tq-st tq-st--' . e($stKey) . '">' . e($stLabel) . '</span><b>' . count($col) . '</b></div>'
            . '<div class="tq-col-body">';
        foreach ($col as $t) {
            $p = task_progress($checks[(int)$t['id']] ?? []);
            $over = task_is_overdue($t);
            $out .= '<div class="tq-card' . ($over ? ' is-over' : '') . ((int)$t['is_public'] !== 1 ? ' is-private' : '') . '" data-id="' . (int)$t['id'] . '"' . ($staff ? ' draggable="true"' : '') . '>'
                . '<div class="tq-card-top"><span class="tq-key">' . e(task_key($t)) . '</span>'
                . '<span class="tq-type tq-type--' . e((string)$t['type']) . '" title="' . e(task_type_label((string)$t['type'])) . '">' . e(task_type_ico((string)$t['type'])) . '</span>'
                . task_priority_chip((string)$t['priority'])
                . '</div>'
                . '<a class="tq-card-title" href="?id=' . $threadId . '&amp;view=list&amp;task=' . (int)$t['id'] . '#task-' . (int)$t['id'] . '">' . e((string)$t['title']) . '</a>'
                . '<div class="tq-card-foot">'
                . task_due_html($t)
                . ($p['checks'] > 0 ? '<span class="tq-chk">' . (int)$p['checks_done'] . '/' . (int)$p['checks'] . '</span>' : '')
                . task_assignee_html($t)
                . '</div></div>';
        }
        if (!$col) {
            $out .= '<div class="tq-col-empty">пусто</div>';
        }
        $out .= '</div></div>';
    }
    $out .= '</div>';
    return $out;
}
