<?php
declare(strict_types=1);
/**
 * Админка → Онлайн-чат: API для автообновления диалога.
 * GET  ?id=N&since=M&f=all — новые сообщения, список диалогов, «ИИ печатает»
 * POST action=reply        — ответ мастера
 */
require_once __DIR__ . '/partials.php';
require_once dirname(__DIR__) . '/lib/livechat.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('X-Content-Type-Options: nosniff');

function lca_json(array $data, int $code = 200): never
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

require_admin();
if (!admin_can('livechat')) {
    lca_json(['ok' => false, 'error' => 'Раздел недоступен для вашей роли.'], 403);
}

try {
    livechat_schema();
} catch (Throwable $e) {
    lca_json(['ok' => false, 'error' => 'Таблицы чата ещё не созданы.'], 500);
}

$id     = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$filter = (string)($_GET['f'] ?? 'all');
if (!in_array($filter, ['all', 'unread', 'open', 'closed'], true)) {
    $filter = 'all';
}

$thread = livechat_thread_find($id);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfOk = isset($_POST['csrf'], $_SESSION['csrf']) && hash_equals((string)$_SESSION['csrf'], (string)$_POST['csrf']);
    if (!$csrfOk) {
        lca_json(['ok' => false, 'error' => 'Сессия устарела. Обновите страницу.'], 403);
    }
    if (!$thread) {
        lca_json(['ok' => false, 'error' => 'Диалог не найден.'], 404);
    }
    if ((string)($_POST['action'] ?? '') !== 'reply') {
        lca_json(['ok' => false, 'error' => 'Неизвестное действие.'], 400);
    }

    $body = trim((string)($_POST['body'] ?? ''));
    if ($body === '' || mb_strlen($body, 'UTF-8') > 4000) {
        lca_json(['ok' => false, 'error' => 'Ответ — от 1 до 4000 символов.'], 422);
    }

    $name = 'Мастер';
    try {
        $u = function_exists('acc_user') ? acc_user() : null;
        if ($u && trim((string)($u['name'] ?? '')) !== '') {
            $name = (string)$u['name'];
        }
    } catch (Throwable $e) { /* ignore */ }

    $mid = livechat_add_message($id, 'staff', $body, $name);
    livechat_mark_read_staff($id);
    livechat_mark_read_client($id);

    $st = db()->prepare('SELECT * FROM live_messages WHERE id = ?');
    $st->execute([$mid]);
    $msg = $st->fetch() ?: null;

    lca_json([
        'ok'      => true,
        'id'      => $mid,
        'html'    => $msg ? livechat_admin_messages_html([$msg]) : '',
        'last_id' => livechat_last_message_id($id),
    ]);
}

/* ------------------------- GET ------------------------- */

$threads = livechat_threads($filter, 150);
$out = [
    'ok'        => true,
    'html'      => '',
    'last_id'   => 0,
    'typing'    => false,
    'list_html' => livechat_admin_list_html($threads, $id, $filter),
    'count'     => count($threads),
];

if ($thread) {
    $since = (int)($_GET['since'] ?? 0);
    $rows  = livechat_messages($id, $since, 60);
    if ($rows) {
        $out['html'] = livechat_admin_messages_html($rows);
        livechat_mark_read_staff($id);
        $out['list_html'] = livechat_admin_list_html(livechat_threads($filter, 150), $id, $filter);
    }
    $out['last_id'] = livechat_last_message_id($id);
    $out['typing']  = (int)$thread['ai_pending'] === 1;
}

lca_json($out);
