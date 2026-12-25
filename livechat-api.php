<?php
declare(strict_types=1);

/**
 * ============================================================
 *  aura•sites — API онлайн-чата на сайте (для гостей)
 * ============================================================
 *  a=init  — открыть виджет: токен гостя, приветствие, история
 *  a=poll  — новые сообщения после since (long-poll не нужен)
 *  a=send  — сообщение клиента (+ фоновый ответ ИИ)
 *  a=lead  — заявка из чата → таблица orders + Telegram
 *  a=ai    — служебный запуск ответа ИИ отдельным запросом
 * ============================================================
 */

require_once __DIR__ . '/lib/livechat.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
header('X-Content-Type-Options: nosniff');

function lc_json(array $data, int $code = 200): never
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/** Отдать JSON и, если можно, продолжить работу в фоне (уведомление в TG + ответ ИИ). */
function lc_json_then_ai(array $data, array $thread): never
{
    $fpm = function_exists('fastcgi_finish_request');
    $ai  = !empty($data['ai']);
    if ($fpm && $ai) {
        livechat_ai_arm((int)$thread['id']); // «Аура печатает…» уже в ответе
    }

    ignore_user_abort(true);
    while (ob_get_level() > 0) {
        @ob_end_flush();
    }
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    @flush();

    if ($fpm) {
        fastcgi_finish_request();
        // в фоне: уведомление мастеру в Telegram + ответ ИИ
        livechat_ai_respond((int)$thread['id']);
        exit;
    }

    // Без PHP-FPM: отдельный запрос к самим себе — браузер не ждёт Telegram и ИИ.
    livechat_ai_kick($thread);
    exit;
}

try {
    livechat_schema();
} catch (Throwable $e) {
    error_log('livechat schema: ' . $e->getMessage());
    lc_json(['ok' => false, 'error' => 'Чат временно недоступен.'], 503);
}

if (!livechat_on()) {
    lc_json(['ok' => false, 'error' => 'Онлайн-чат временно отключён. Напишите нам в Telegram или ВК.'], 403);
}

$act   = (string)($_GET['a'] ?? $_POST['a'] ?? 'init');
$token = livechat_token_from_request();
$key   = (string)($_GET['k'] ?? $_POST['k'] ?? '');
$post  = ($_SERVER['REQUEST_METHOD'] === 'POST');

/** Проверка ключа гостя (защита от сторонних POST-запросов). */
function lc_key_ok(string $token, string $key): bool
{
    return $token !== '' && $key !== '' && hash_equals(livechat_client_key($token), $key);
}

/* =====================================================================
   a=init — открыть виджет
   ===================================================================== */
if ($act === 'init') {
    if ($token === '') {
        $token = livechat_token_new();
    }
    livechat_cookie_set($token);

    $thread = livechat_thread_by_token($token);
    $html   = '';
    $lastId = 0;
    if ($thread) {
        $lastId = livechat_last_message_id((int)$thread['id']);
        $rows   = livechat_messages_recent((int)$thread['id'], 30);
        foreach ($rows as $m) {
            $html .= livechat_render_message($m, 'client');
        }
        livechat_mark_read_client((int)$thread['id']);
    }

    lc_json([
        'ok'       => true,
        'token'    => $token,
        'key'      => livechat_client_key($token),
        'greet'    => $thread ? '' : livechat_greeting(),
        'chips'    => livechat_chips(),
        'ai'       => livechat_ai_on(),
        'history'  => $html,
        'last_id'  => $lastId,
        'typing'   => $thread ? livechat_ai_typing($thread) : false,
        'has_chat' => (bool)$thread,
    ]);
}

/* =====================================================================
   a=poll — новые сообщения
   ===================================================================== */
if ($act === 'poll') {
    if ($token === '') {
        lc_json(['ok' => true, 'token' => '', 'key' => '', 'html' => '', 'last_id' => 0, 'typing' => false]);
    }
    $thread = livechat_thread_by_token($token);
    if (!$thread) {
        lc_json([
            'ok'      => true,
            'html'    => '',
            'last_id' => 0,
            'typing'  => false,
            'exists'  => false,
        ]);
    }

    $since = (int)($_GET['since'] ?? 0);

    /* Самовосстановление ответа ИИ: если клиент ждёт, а ответа всё нет
       (например, фоновый запрос не дошёл) — запускаем генерацию ещё раз.
       Активный замок генерации (ai_pending = 2) не трогаем: идёт ответ. */
    $typing  = livechat_ai_typing($thread);
    $pending = (int)$thread['ai_pending'];
    if ($typing) {
        $age   = time() - (int)strtotime((string)$thread['updated_at']);
        $limit = $pending === 2 ? 240 : 45;
        if ($age > $limit) {
            livechat_ai_done((int)$thread['id']);
            $typing = false;
        }
    }

    /* Отвечаем ИИ прямо в этом же запросе: клиент гарантированно получает
       ответ в реальном времени, даже если fastcgi_finish_request недоступен
       и фоновый запрос к самому себе не проходит. */
    if (!$typing && livechat_ai_on() && (int)$thread['ai_on'] === 1 && livechat_needs_ai((int)$thread['id'])) {
        livechat_ai_respond((int)$thread['id']);
        $thread = livechat_thread_find((int)$thread['id']) ?: $thread;
        $typing = livechat_ai_typing($thread);
    }

    $rows = livechat_messages((int)$thread['id'], $since, 60);
    $html = '';
    foreach ($rows as $m) {
        $html .= livechat_render_message($m, 'client');
        /* Ответ уже пришёл в этой пачке — «печатает» показывать нельзя,
           иначе анимация всплывёт после готового ответа. */
        if ((string)$m['sender'] !== 'client') {
            $typing = false;
        }
    }
    if ($rows) {
        livechat_mark_read_client((int)$thread['id']);
    }

    $out = [
        'ok'      => true,
        'exists'  => true,
        'html'    => $html,
        'last_id' => livechat_last_message_id((int)$thread['id']),
        'typing'  => $typing,
        'closed'  => (string)$thread['status'] === 'closed',
        'name'    => (string)$thread['name'],
    ];
    lc_json($out);
}

/* =====================================================================
   Дальше — только POST с ключом гостя
   ===================================================================== */
/* ---------- a=ai: служебный запуск ответа ИИ (можно GET) ---------- */
if ($act === 'ai') {
    $thread = livechat_thread_by_token($token);
    if (!$thread) {
        lc_json(['ok' => false, 'error' => 'Диалог не найден.'], 404);
    }
    if ($key === '' || !hash_equals(livechat_ai_key($thread), $key)) {
        lc_json(['ok' => false, 'error' => 'Нет доступа.'], 403);
    }
    /* Дубли исключены замком внутри livechat_ai_respond():
       уведомление в TG + ответ ИИ (если он ещё нужен). */
    livechat_ai_respond((int)$thread['id']);
    lc_json(['ok' => true]);
}

if (!$post) {
    lc_json(['ok' => false, 'error' => 'Метод не поддерживается.'], 405);
}

if (!lc_key_ok($token, $key)) {
    lc_json(['ok' => false, 'error' => 'Сессия чата устарела. Обновите страницу.'], 403);
}

/* ---------- a=send: сообщение клиента ---------- */
if ($act === 'send') {
    $body = trim((string)($_POST['body'] ?? ''));
    if ($body === '') {
        lc_json(['ok' => false, 'error' => 'Введите сообщение.'], 422);
    }
    if (mb_strlen($body, 'UTF-8') > 2000) {
        lc_json(['ok' => false, 'error' => 'Сообщение — до 2000 символов.'], 422);
    }

    $thread = livechat_thread_by_token($token);
    if (!$thread) {
        $page = trim((string)($_POST['page'] ?? ''));
        if ($page === '' && !empty($_SERVER['HTTP_REFERER'])) {
            $page = (string)$_SERVER['HTTP_REFERER'];
        }
        $thread = livechat_thread_create($token, [
            'page' => mb_substr($page, 0, 255),
            'ip'   => (string)($_SERVER['REMOTE_ADDR'] ?? ''),
            'ua'   => mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
            'name' => trim((string)($_POST['name'] ?? '')),
        ]);
    }

    $res = livechat_client_send($thread, $body);
    if (!$res['ok']) {
        lc_json(['ok' => false, 'error' => $res['error']], 429);
    }

    $st = db()->prepare('SELECT * FROM live_messages WHERE id = ?');
    $st->execute([$res['id']]);
    $msg = $st->fetch() ?: null;

    $out = [
        'ok'      => true,
        'id'      => $res['id'],
        'html'    => $msg ? livechat_render_message($msg, 'client') : '',
        'last_id' => $res['id'],
        'ai'      => livechat_ai_on() && (int)$thread['ai_on'] === 1,
    ];

    /* Браузер получает ответ сразу; уведомление в Telegram и ответ ИИ —
       уже в фоне (fastcgi_finish_request или отдельный запрос). */
    lc_json_then_ai($out, $thread);
}

/* ---------- a=lead: заявка из чата ---------- */
if ($act === 'lead') {
    $name    = trim((string)($_POST['name'] ?? ''));
    $contact = trim((string)($_POST['contact'] ?? ''));
    $note    = trim((string)($_POST['note'] ?? ''));

    $thread = livechat_thread_by_token($token);
    if (!$thread) {
        $thread = livechat_thread_create($token, [
            'name'    => $name,
            'contact' => $contact,
            'page'    => mb_substr((string)($_POST['page'] ?? ''), 0, 255),
            'ip'      => (string)($_SERVER['REMOTE_ADDR'] ?? ''),
            'ua'      => mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
        ]);
    }

    $res = livechat_lead($thread, $name, $contact, $note);
    if (!$res['ok']) {
        lc_json(['ok' => false, 'error' => $res['error']], 422);
    }

    $last = livechat_messages_recent((int)$thread['id'], 1);
    $html = $last ? livechat_render_message($last[0], 'client') : '';

    lc_json([
        'ok'       => true,
        'order_id' => $res['order_id'],
        'html'     => $html,
        'last_id'  => livechat_last_message_id((int)$thread['id']),
    ]);
}

lc_json(['ok' => false, 'error' => 'Неизвестное действие.'], 400);
