<?php
declare(strict_types=1);
/**
 * API онлайн-чата для админки: новые сообщения диалога и отправка ответа.
 */
require_once __DIR__ . '/partials.php';
require_once dirname(__DIR__) . '/lib/livechat.php';

require_admin();
livechat_schema();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
header('X-Content-Type-Options: nosniff');

function lca_json(array $data, int $code = 200): never
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

$id     = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$thread = livechat_thread_find($id);
if (!$thread) {
    lca_json(['ok' => false, 'error' => 'Диалог не найден.'], 404);
}

$act = (string)($_GET['a'] ?? $_POST['a'] ?? '');

/* ---------------- новые сообщения ---------------- */
if ($act === 'poll') {
    $since = (int)($_GET['since'] ?? 0);
    $rows  = livechat_messages((int)$thread['id'], $since, 100);
    $html  = $rows ? livechat_admin_messages_html($rows) : '';

    lca_json([
        'ok'       => true,
        'html'     => $html,
        'last_id'  => livechat_last_message_id((int)$thread['id']),
        'ai_pending' => (int)$thread['ai_pending'] === 1,
        'closed'   => (string)$thread['status'] === 'closed',
        'unread'   => livechat_unread_messages_total(),
    ]);
}

/* ---------------- отправка ответа ---------------- */
if ($act === 'send') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        lca_json(['ok' => false, 'error' => 'Метод не поддерживается.'], 405);
    }

    $token = (string)($_POST['csrf'] ?? '');
    if ($token === '' || empty($_SESSION['csrf']) || !hash_equals((string)$_SESSION['csrf'], $token)) {
        lca_json(['ok' => false, 'error' => 'Сессия устарела. Обновите страницу.'], 403);
    }

    $body = trim((string)($_POST['body'] ?? ''));
    if ($body === '') {
        lca_json(['ok' => false, 'error' => 'Сообщение пустое.'], 422);
    }
    if (mb_strlen($body, 'UTF-8') > 4000) {
        lca_json(['ok' => false, 'error' => 'Сообщение — до 4000 символов.'], 422);
    }

    $who = function_exists('chat_staff_identity') ? chat_staff_identity() : ['name' => seller_full(), 'role' => ''];
    $res = livechat_staff_send((int)$thread['id'], $body, (string)$who['name']);
    if (!$res['ok']) {
        lca_json(['ok' => false, 'error' => $res['error']], 422);
    }

    $st = db()->prepare('SELECT * FROM live_messages WHERE id = ?');
    $st->execute([(int)$res['id']]);
    $msg = $st->fetch();

    lca_json([
        'ok'      => true,
        'id'      => (int)$res['id'],
        'last_id' => (int)$res['id'],
        'html'    => $msg ? livechat_admin_messages_html([$msg]) : '',
    ]);
}

lca_json(['ok' => false, 'error' => 'Неизвестное действие.'], 400);
