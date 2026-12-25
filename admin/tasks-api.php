<?php
declare(strict_types=1);
/**
 * AJAX-действия таскбара из админки: смена статуса перетаскиванием,
 * галочки чек-листа и переключатель «показать / скрыть у клиента».
 * Возвращает JSON, ничего не рендерит.
 */
require_once __DIR__ . '/partials.php';
require_once dirname(__DIR__) . '/lib/tasks.php';
require_admin();
chat_schema();
tasks_schema();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');

function tq_json(array $d, int $code = 200): never
{
    http_response_code($code);
    echo json_encode($d, JSON_UNESCAPED_UNICODE);
    exit;
}

if (!admin_can('chats')) {
    tq_json(['ok' => false, 'error' => 'Нет доступа к разделу «Чаты».'], 403);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    tq_json(['ok' => false, 'error' => 'Только POST.'], 405);
}
$csrf = (string)($_POST['csrf'] ?? '');
if (empty($_SESSION['csrf']) || !hash_equals((string)$_SESSION['csrf'], $csrf)) {
    tq_json(['ok' => false, 'error' => 'Сессия устарела. Обновите страницу.'], 403);
}

$threadId = (int)($_POST['id'] ?? 0);
$thread   = chat_find_thread($threadId);
if (!$thread) {
    tq_json(['ok' => false, 'error' => 'Чат не найден.'], 404);
}

$action = (string)($_POST['action'] ?? '');

if ($action === 'status') {
    $taskId = (int)($_POST['task_id'] ?? 0);
    $status = (string)($_POST['status'] ?? '');
    if (!isset(task_statuses()[$status]) || !task_set_status($taskId, $threadId, $status)) {
        tq_json(['ok' => false, 'error' => 'Не удалось изменить статус.'], 422);
    }
    $stats = task_stats($threadId, false);
    tq_json(['ok' => true, 'status' => $status, 'stats' => $stats]);
}

if ($action === 'check') {
    $done = task_check_toggle((int)($_POST['check_id'] ?? 0), $threadId);
    if ($done < 0) {
        tq_json(['ok' => false, 'error' => 'Пункт не найден.'], 404);
    }
    tq_json(['ok' => true, 'done' => $done]);
}

if ($action === 'task_public') {
    $val = task_set_public((int)($_POST['task_id'] ?? 0), $threadId);
    tq_json(['ok' => true, 'public' => $val]);
}

if ($action === 'thread_public') {
    $pub = (int)$thread['task_public'] === 1 ? 0 : 1;
    db()->prepare('UPDATE chat_threads SET task_public = ?, updated_at = ? WHERE id = ?')
        ->execute([$pub, date('Y-m-d H:i:s'), $threadId]);
    tq_json(['ok' => true, 'public' => $pub]);
}

tq_json(['ok' => false, 'error' => 'Неизвестное действие.'], 400);
