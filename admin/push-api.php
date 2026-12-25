<?php
declare(strict_types=1);

/**
 * API подписки на push-уведомления (для админки, только мастер/админ).
 * a=subscribe | unsubscribe | test
 */
require_once __DIR__ . '/partials.php';
require_once dirname(__DIR__) . '/lib/push.php';

require_admin();
push_schema();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
header('X-Content-Type-Options: nosniff');

function papi_json(array $data, int $code = 200): never
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    papi_json(['ok' => false, 'error' => 'Метод не поддерживается.'], 405);
}

$token = (string)($_POST['csrf'] ?? '');
if ($token === '' || empty($_SESSION['csrf']) || !hash_equals((string)$_SESSION['csrf'], $token)) {
    papi_json(['ok' => false, 'error' => 'Сессия устарела. Обновите страницу.'], 403);
}

$act = (string)($_POST['a'] ?? '');

if ($act === 'subscribe') {
    $res = push_sub_save(
        (string)($_POST['endpoint'] ?? ''),
        (string)($_POST['p256dh'] ?? ''),
        (string)($_POST['auth'] ?? ''),
        (string)($_SERVER['HTTP_USER_AGENT'] ?? ''),
        (string)($_POST['label'] ?? '')
    );
    if (!$res['ok']) {
        papi_json(['ok' => false, 'error' => $res['error']], 422);
    }
    papi_json(['ok' => true, 'id' => $res['id'], 'count' => push_sub_count()]);
}

if ($act === 'unsubscribe') {
    push_sub_forget((string)($_POST['endpoint'] ?? ''));
    papi_json(['ok' => true, 'count' => push_sub_count()]);
}

if ($act === 'test') {
    $type = (string)($_POST['type'] ?? 'test');
    if (!in_array($type, ['test', 'buy', 'hot', 'lead', 'msg', 'vk', 'warn'], true)) $type = 'test';
    [$tTitle, $tBody] = push_test_sample($type);
    $r = push_send($tTitle, $tBody, '/admin/push', 'aura-test-' . $type, $type);
    papi_json([
        'ok'     => true,
        'sent'   => (int)$r['sent'],
        'failed' => (int)$r['failed'],
        'errors' => $r['errors'],
    ]);
}

papi_json(['ok' => false, 'error' => 'Неизвестное действие.'], 400);