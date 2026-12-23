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
