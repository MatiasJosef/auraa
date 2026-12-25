<?php
declare(strict_types=1);

/**
 * Уведомления в Telegram через бота.
 * Настройки: tg_bot_token и tg_chat_id (админка → Настройки → Заявки и аналитика).
 */
function tg_notify_enabled(): bool
{
    return trim((string)setting('tg_bot_token', '')) !== ''
        && trim((string)setting('tg_chat_id', '')) !== '';
}

/** @return array{0:bool,1:string} [успех, текст ошибки] */
function tg_send(string $html): array
{
    $token = trim((string)setting('tg_bot_token', ''));
    $chat  = trim((string)setting('tg_chat_id', ''));
    if ($token === '' || $chat === '') return [false, 'Бот не настроен (токен / chat_id).'];

    $url  = 'https://api.telegram.org/bot' . $token . '/sendMessage';
    $body = http_build_query([
        'chat_id'                  => $chat,
        'text'                     => mb_substr($html, 0, 4000),
        'parse_mode'               => 'HTML',
        'disable_web_page_preview' => 'true',
    ]);

    $raw = null;
    if (function_exists('curl_init')) {
        $err = '';
        // 1) обычный DNS; 2) повтор через официальный IP Telegram — вдруг DNS/маршрут кривой
        $attempts = [[], [CURLOPT_RESOLVE => ['api.telegram.org:443:149.154.167.220']]];
        foreach ($attempts as $extra) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $body,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 15,
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4, // у хостинга может не быть IPv6
            ] + $extra);
            $raw = curl_exec($ch);
            if ($raw !== false) { curl_close($ch); break; }
            $err = curl_error($ch);
            curl_close($ch);
        }
        if ($raw === false) {
            if (preg_match('/timed out|failed to connect|unreachable|refused/i', $err)) {
                $err .= ' — похоже, хостинг блокирует исходящие соединения к Telegram. Напишите в поддержку хостинга: «нужен исходящий доступ к api.telegram.org:443 (149.154.167.220)».';
            }
            return [false, $err];
        }
    } else {
        $ctx = stream_context_create(['http' => [
            'method'        => 'POST',
            'header'        => "Content-Type: application/x-www-form-urlencoded\r\n",
            'content'       => $body,
            'timeout'       => 15,
            'ignore_errors' => true,
        ], 'socket' => ['bindto' => '0.0.0.0:0']]); // принудительно IPv4
        $raw = @file_get_contents($url, false, $ctx);
        if ($raw === false) return [false, 'Не удалось соединиться с api.telegram.org.'];
    }

    $j = json_decode((string)$raw, true);
    if (!is_array($j) || empty($j['ok'])) {
        return [false, (string)($j['description'] ?? 'Неизвестный ответ Telegram.')];
    }
    return [true, ''];
}

/* =====================================================================
   WEB PUSH (PWA) + ЕДИНАЯ РАССЫЛКА
   ===================================================================== */

/** Есть ли подписанные устройства и всё ли готово на сервере для Web Push. */
function push_notify_ready(): bool
{
    try {
        require_once __DIR__ . '/push.php';
        return push_sub_count() > 0 && push_available();
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Единая рассылка уведомления мастеру: Telegram (если настроен) + Web Push на телефон.
 * $html — тот же текст, что уходит в Telegram (первая строка — заголовок).
 * $url  — куда открыть по тапу на уведомление; $type — тип для значка/эмодзи (см. push_type_meta).
 * @return array{tg_ok:bool,tg_err:string,push_sent:int,push_failed:int,any:bool}
 */
function notify_all(string $html, string $url = '', string $type = 'info'): array
{
    $out = ['tg_ok' => false, 'tg_err' => '', 'push_sent' => 0, 'push_failed' => 0, 'any' => false];

    if (tg_notify_enabled()) {
        try {
            [$ok, $err] = tg_send($html);
            $out['tg_ok']  = $ok;
            $out['tg_err'] = $err;
        } catch (Throwable $e) {
            $out['tg_err'] = $e->getMessage();
        }
    }

    if (push_notify_ready()) {
        try {
            $r = push_send_html($html, $url, $type);
            $out['push_sent']   = (int)$r['sent'];
            $out['push_failed'] = (int)$r['failed'];
        } catch (Throwable $e) {
            error_log('notify_all push: ' . $e->getMessage());
        }
    }

    $out['any'] = $out['tg_ok'] || $out['push_sent'] > 0;
    return $out;
}
