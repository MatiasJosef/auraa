<?php
declare(strict_types=1);

/**
 * Вебхук VK Callback API для бота сообщества.
 * Адрес для настроек группы: https://ВАШ-ДОМЕН/vkbot.php
 *
 * VK ждёт ответ «ok» за пару секунд, а генерация ИИ-ответа может занимать
 * до минуты — поэтому сначала подтверждаем получение, затем спокойно
 * обрабатываем событие. Повторные доставки VK отсекаются дедупликацией.
 */

require_once __DIR__ . '/lib/helpers.php';
require_once __DIR__ . '/lib/vkbot.php';

header('Content-Type: text/plain; charset=utf-8');

/** Быстро отдать «ok» и продолжить работу в фоне (насколько позволяет хостинг). */
function vkbot_ok_then_continue(): void
{
    ignore_user_abort(true);
    if (function_exists('fastcgi_finish_request')) {
        echo 'ok';
        fastcgi_finish_request();
    } else {
        while (ob_get_level() > 0) ob_end_clean();
        header('Connection: close');
        header('Content-Length: 2');
        echo 'ok';
        if (function_exists('flush')) flush();
    }
    if (function_exists('session_write_close')) @session_write_close();
    @set_time_limit(150);
}

$raw = file_get_contents('php://input');
$data = json_decode((string)$raw, true);
if (!is_array($data) || empty($data['type'])) { echo 'ok'; exit; }

// сайт ещё не установлен — молча подтверждаем, чтобы VK не ретраил
if (!is_installed()) { echo 'ok'; exit; }

// бот выключен в админке
if (!vkbot_enabled()) { echo 'ok'; exit; }

// секретный ключ из настроек Callback API
$secret = vkbot_cfg('secret');
if ($secret !== '' && (string)($data['secret'] ?? '') !== $secret) {
    http_response_code(403);
    echo 'bad secret';
    exit;
}

$type = (string)$data['type'];

// подтверждение адреса в настройках группы
if ($type === 'confirmation') {
    echo vkbot_cfg('confirm_code');
    exit;
}

$groupId = (int)($data['group_id'] ?? 0);
$obj = is_array($data['object'] ?? null) ? $data['object'] : [];

// дедупликация: VK может доставить одно событие несколько раз
$eventId = (string)($data['event_id'] ?? '');
$msgId = (int)($obj['message']['id'] ?? $obj['id'] ?? 0);
$dedupKey = $eventId !== '' ? 'e:' . $groupId . ':' . $eventId : 'm:' . $groupId . ':' . $type . ':' . $msgId;
if (!vkbot_seen($dedupKey)) { echo 'ok'; exit; }

if ($type === 'message_new') {
    vkbot_ok_then_continue();
    try {
        vkbot_handle_message(is_array($obj['message'] ?? null) ? $obj['message'] : [], $groupId);
    } catch (Throwable $e) {
        try { vkbot_log((int)($obj['message']['peer_id'] ?? 0), 'sys', 'Ошибка обработки: ' . $e->getMessage()); } catch (Throwable $e2) {}
    }
    exit;
}

if ($type === 'message_reply') {
    vkbot_ok_then_continue();
    try {
        vkbot_handle_reply(is_array($obj['message'] ?? null) ? $obj['message'] : (array)$obj);
    } catch (Throwable $e) {}
    exit;
}

if ($type === 'message_allow') {
    vkbot_ok_then_continue();
    try {
        vkbot_handle_allow($obj);
    } catch (Throwable $e) {}
    exit;
}

echo 'ok';
