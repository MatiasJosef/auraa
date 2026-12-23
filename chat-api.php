<?php
declare(strict_types=1);

/**
 * API чата: долгий опрос новых сообщений и отправка.
 * Один endpoint для клиента и для команды — доступ проверяется по сессии.
 */

require_once __DIR__ . '/lib/chat.php';

chat_schema();
ctr_schema();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('X-Content-Type-Options: nosniff');

function chat_json(array $data, int $code = 200): never
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

$threadId = (int)($_GET['thread'] ?? $_POST['thread'] ?? 0);
$thread   = chat_find_thread($threadId);

$viewer = '';
$user   = null;
if (is_admin() && admin_can('chats')) {
    $viewer = 'staff';
} else {
    $u = acc_user();
    if ($u) {
        $viewer = 'client';
        $user   = $u;
    }
}

if (!$thread) {
    chat_json(['ok' => false, 'error' => 'Чат не найден.'], 404);
}
if ($viewer === '') {
    chat_json(['ok' => false, 'error' => 'Войдите в личный кабинет.'], 401);
}
if ($viewer === 'client' && (int)$thread['user_id'] !== (int)$user['id']) {
    chat_json(['ok' => false, 'error' => 'Нет доступа к этому чату.'], 403);
}
if ($viewer === 'client' && !chat_enabled()) {
    chat_json(['ok' => false, 'error' => 'Чаты временно отключены.'], 403);
}

/* Сессия прочитана — отпускаем её блокировку. Иначе опрос раз в 4 секунды
   и отправка сообщения выстраиваются в очередь друг за другом. */
chat_session_release();

/* ---------------------------- POST ---------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfOk = $viewer === 'staff'
        ? (isset($_POST['csrf'], $_SESSION['csrf']) && hash_equals((string)$_SESSION['csrf'], (string)$_POST['csrf']))
        : acc_csrf_ok();
    if (!$csrfOk) {
        chat_json(['ok' => false, 'error' => 'Сессия устарела. Обновите страницу.'], 403);
    }

    $action = (string)($_POST['action'] ?? '');
    if ($action !== 'send') {
        chat_json(['ok' => false, 'error' => 'Неизвестное действие.'], 400);
    }

    $body = trim((string)($_POST['body'] ?? ''));
    if ($body === '' || mb_strlen($body, 'UTF-8') > 4000) {
        chat_json(['ok' => false, 'error' => 'Сообщение — от 1 до 4000 символов.'], 422);
    }

    /* Ключ отправки: защита от двойного клика / двойного запроса.
       Если такое же сообщение уже сохранено — просто отдаём его обратно. */
    $cid = strtolower(trim((string)($_POST['cid'] ?? '')));
    if ($cid !== '' && !preg_match('/^[a-z0-9]{8,40}$/', $cid)) {
        $cid = '';
    }
    if ($cid !== '') {
        $st = db()->prepare('SELECT * FROM chat_messages WHERE thread_id = ? AND sender = ? AND meta LIKE ? ORDER BY id DESC LIMIT 1');
        $st->execute([(int)$thread['id'], $viewer, '%"cid":"' . $cid . '"%']);
        $dup = $st->fetch();
        if ($dup) {
            chat_json([
                'ok'           => true,
                'duplicate'    => true,
                'id'           => (int)$dup['id'],
                'last_id'      => (int)$dup['id'],
                'message_html' => chat_render_message($dup, $viewer),
            ]);
        }
    }

    if ($viewer === 'client'
        && (!chat_enabled() || !chat_client_write() || (int)$thread['archived'] === 1 || (int)$thread['chat_open'] !== 1)) {
        chat_json(['ok' => false, 'error' => 'Разработчик временно закрыл возможность писать в этот чат.'], 403);
    }

    $meta     = $cid !== '' ? ['cid' => $cid] : [];
    $internal = $viewer === 'staff' && (string)($_POST['internal'] ?? '') === '1';
    if ($viewer === 'client') {
        $clientName = trim((string)($user['name'] ?? '')) !== '' ? (string)$user['name'] : (string)$user['email'];
        $id = chat_add_message((int)$thread['id'], 'client', 'text', $body, $meta, false, $clientName, '', (int)$user['id']);
    } else {
        $su = acc_user();
        $id = chat_add_message((int)$thread['id'], 'staff', 'text', $body, $meta, $internal, null, null, $su ? (int)$su['id'] : 0);
    }

    $st = db()->prepare('SELECT * FROM chat_messages WHERE id = ?');
    $st->execute([$id]);
    $msg = $st->fetch() ?: null;

    chat_json([
        'ok'           => true,
        'id'           => $id,
        'last_id'      => $id,
        'message_html' => $msg ? chat_render_message($msg, $viewer) : '',
    ]);
}

/* ----------------------------- GET ----------------------------- */
chat_touch((int)$thread['id'], $viewer);

$messages = chat_messages_since((int)$thread['id'], (int)($_GET['since'] ?? 0), $viewer);
$html = '';
foreach ($messages as $m) {
    $html .= chat_render_message($m, $viewer);
}
$lastId = chat_last_message_id((int)$thread['id']);

$canWrite = $viewer === 'staff'
    || (chat_enabled() && chat_client_write() && (int)$thread['chat_open'] === 1 && (int)$thread['archived'] !== 1);

$rev = chat_ui_rev($thread);

$out = [
    'ok'            => true,
    'rev'           => $rev,
    'last_id'       => $lastId,
    'messages_html' => $html,
    'locked'        => $viewer === 'client' && !$canWrite && (int)$thread['archived'] !== 1,
    'archived'      => (int)$thread['archived'] === 1,
    'task_public'   => (int)$thread['task_public'] === 1,
    'can_write'     => $canWrite,
];

/* Правая панель (материалы, договор, задачи, карточка заказа) пересобирается
   только когда что-то реально изменилось. На холостом опросе — ноль лишних
   запросов и маленький ответ. */
if ((string)($_GET['rev'] ?? '') !== $rev) {
    $out['head_html']      = chat_render_head_meta($thread);
    $out['materials_html'] = chat_render_materials($thread, $viewer === 'staff');
    $out['tasks_html']     = chat_render_tasks($thread, $viewer === 'staff');
    $out['contract_html']  = chat_render_contract($thread, $viewer === 'staff');
    $out['info_html']      = chat_render_info_cards($thread, $viewer === 'staff');
}

chat_json($out);
