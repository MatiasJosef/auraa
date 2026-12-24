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

    $out = [
        'ok'           => true,
        'id'           => $id,
        'last_id'      => $id,
        'message_html' => $msg ? chat_render_message($msg, $viewer) : '',
    ];

    /* ИИ-автоответ в чате сайта (включается в Настройки → ИИ и VK-бот).
       Сначала отдаём клиенту его сообщение, потом спокойно думаем. */
    if ($viewer === 'client' && setting('ai_site_chat', '0') === '1') {
        echo json_encode($out, JSON_UNESCAPED_UNICODE);
        ignore_user_abort(true);
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } else {
            if (ob_get_level() > 0) @ob_end_flush();
            flush();
        }
        ai_site_autoreply((int)$thread['id']);
        exit;
    }

    chat_json($out);
}

function ai_site_autoreply(int $threadId): void
{
    try {
        require_once __DIR__ . '/lib/ai.php';
        $all = chat_messages_all($threadId, 'staff');
        $lastClientTs = '';
        $lastHumanStaffTs = '';
        $lastAiTs = '';
        foreach ($all as $m) {
            if ($m['kind'] !== 'text' || (int)$m['is_internal'] === 1) continue;
            if ($m['sender'] === 'client') $lastClientTs = (string)$m['created_at'];
            elseif ((string)$m['sender_name'] === 'Аура • ИИ') $lastAiTs = (string)$m['created_at'];
            else $lastHumanStaffTs = (string)$m['created_at'];
        }
        if ($lastClientTs === '') return;
        if ($lastHumanStaffTs > $lastClientTs) return;            // мастер уже отвечает лично
        if ($lastAiTs !== '' && time() - strtotime($lastAiTs) < 15) return; // антиспам
        $messages = [];
        foreach (array_slice($all, -12) as $m) {
            if ($m['kind'] !== 'text' || (int)$m['is_internal'] === 1) continue;
            $role = $m['sender'] === 'client' ? 'user' : 'assistant';
            $n = count($messages);
            if ($n && $messages[$n - 1]['role'] === $role) $messages[$n - 1]['text'] .= "\n" . $m['body'];
            else $messages[] = ['role' => $role, 'text' => (string)$m['body']];
        }
        if (!$messages || end($messages)['role'] !== 'user') return;
        $res = ai_reply($messages);
        if ($res['ok']) {
            chat_add_message($threadId, 'staff', 'text', $res['text'], ['ai' => 1], false, 'Аура • ИИ', 'ИИ-помощник', 0);
            /* Клиент готов к заказу: внутренняя заметка в чате + Telegram мастеру
               (не чаще раза в 6 часов на чат). */
            if (!empty($res['lead'])) {
                $lastClient = '';
                $clientName = '';
                foreach (array_reverse($all) as $m) {
                    if ($m['sender'] === 'client' && $m['kind'] === 'text') {
                        if ($lastClient === '') $lastClient = (string)$m['body'];
                        if (trim((string)$m['sender_name']) !== '') { $clientName = (string)$m['sender_name']; break; }
                    }
                }
                chat_add_message($threadId, 'staff', 'text',
                    '🔥 Похоже, клиент готов к заказу — ответьте лично, чтобы оформить заказ.',
                    ['ai' => 1], true, 'Аура • ИИ', 'ИИ-помощник', 0);
                $site = rtrim((string)(cfg()['site_url'] ?? ''), '/');
                ai_lead_notify('chat_' . $threadId,
                    "🔥 <b>Чат сайта: клиент готов к заказу</b>\n"
                    . "Чат: " . $site . "/admin/chat?id=" . $threadId . "\n"
                    . ($clientName !== '' ? "Клиент: " . htmlspecialchars($clientName) . "\n" : '')
                    . "\nКлиент: " . htmlspecialchars(mb_substr($lastClient, 0, 300)) . "\n"
                    . "Аура: " . htmlspecialchars(mb_substr($res['text'], 0, 400)));
            }
        }
    } catch (Throwable $e) {
        error_log('ai_site_autoreply: ' . $e->getMessage());
    }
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
