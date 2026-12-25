<?php
declare(strict_types=1);

/**
 * ============================================================
 *  aura•sites — PUSH-УВЕДОМЛЕНИЯ НА ТЕЛЕФОН (Web Push / VAPID)
 * ============================================================
 *  Работает как PWA, без App Store и Apple Developer:
 *  стандартный Web Push (RFC 8030 / 8291 / 8292) через VAPID,
 *  service worker — /sw.js.
 *
 *  На iPhone: iOS 16.4+, сайт добавлен на экран «Домой»
 *  (Safari → Поделиться → На экран «Домой»), затем открыть
 *  иконку → Админка → «Уведомления» → «Включить уведомления».
 *
 *  Ключи VAPID генерируются автоматически (EC prime256v1)
 *  и хранятся в настройках (push_vapid_key).
 *
 *  Шифрование: aes128gcm (RFC 8291) на openssl_pkey_derive
 *  (PHP 8.1+), HKDF — hash_hkdf. Отправка — cURL (HTTP/2).
 * ============================================================
 */

require_once __DIR__ . '/helpers.php';

/* =====================================================================
   1. СХЕМА
   ===================================================================== */

function push_schema(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    if (setting('push_schema_v1', '0') === '1') {
        return;
    }

    $sqlite = db_driver() === 'sqlite';
    $pk  = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY';
    $opt = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

    db()->exec("CREATE TABLE IF NOT EXISTS push_subs (
        id $pk,
        ep_hash VARCHAR(64) NOT NULL DEFAULT '',
        endpoint TEXT,
        p256dh VARCHAR(255) NOT NULL DEFAULT '',
        auth VARCHAR(255) NOT NULL DEFAULT '',
        ua VARCHAR(255) NOT NULL DEFAULT '',
        label VARCHAR(120) NOT NULL DEFAULT '',
        created_at VARCHAR(19) NOT NULL DEFAULT '',
        last_ok_at VARCHAR(19) NOT NULL DEFAULT '',
        last_err VARCHAR(255) NOT NULL DEFAULT '',
        err_at VARCHAR(19) NOT NULL DEFAULT ''
    )$opt");

    try { db()->exec('CREATE UNIQUE INDEX idx_push_subs_ep ON push_subs (ep_hash)'); } catch (Throwable $e) { /* уже есть */ }

    set_setting('push_schema_v1', '1');
}

/* =====================================================================
   2. КЛЮЧИ VAPID (генерируются один раз)
   ===================================================================== */

/** @return array{priv:\OpenSSLAsymmetricKey|false,pem:string,pub:string} */
function push_keys(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $pem  = (string)setting('push_vapid_key', '');
    $priv = $pem !== '' ? @openssl_pkey_get_private($pem) : false;

    if (!$priv) {
        $res = @openssl_pkey_new([
            'private_key_type' => OPENSSL_KEYTYPE_EC,
            'curve_name'       => 'prime256v1',
        ]);
        if ($res) {
            $out = '';
            if (openssl_pkey_export($res, $out)) {
                $pem = (string)$out;
                try { set_setting('push_vapid_key', $pem); } catch (Throwable $e) { /* ignore */ }
                $priv = $res;
            }
        }
    }

    $pub = '';
    if ($priv) {
        $d = openssl_pkey_get_details($priv);
        $x = (string)($d['ec']['x'] ?? '');
        $y = (string)($d['ec']['y'] ?? '');
        if ($x !== '' && $y !== '') {
            $pub = "\x04"
                . str_pad($x, 32, "\0", STR_PAD_LEFT)
                . str_pad($y, 32, "\0", STR_PAD_LEFT);
        }
    }

    $cache = ['priv' => $priv, 'pem' => $pem, 'pub' => $pub];
    return $cache;
}

/** Публичный ключ VAPID для браузера (base64url). */
function push_public_key(): string
{
    return push_b64u((string)(push_keys()['pub'] ?? ''));
}

/** Всё ли есть на сервере для Web Push. */
function push_available(): bool
{
    return function_exists('openssl_pkey_derive')
        && function_exists('hash_hkdf')
        && function_exists('openssl_encrypt')
        && push_keys()['priv'] !== false;
}

/* =====================================================================
   3. ПОДПИСКИ УСТРОЙСТВ
   ===================================================================== */

/** @return array<int,array> */
function push_subs(): array
{
    try {
        push_schema();
        return db()->query('SELECT * FROM push_subs ORDER BY id ASC')->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

function push_sub_count(): int
{
    try {
        push_schema();
        return (int)db()->query('SELECT COUNT(*) FROM push_subs')->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

/**
 * Сохранить/обновить подписку устройства.
 * @return array{ok:bool,error:string,id:int}
 */
function push_sub_save(string $endpoint, string $p256dh, string $auth, string $ua = '', string $label = ''): array
{
    push_schema();
    $endpoint = trim($endpoint);
    if (!preg_match('#^https://[^\s]+$#i', $endpoint) || strlen($endpoint) > 1500) {
        return ['ok' => false, 'error' => 'Некорректный адрес подписки.', 'id' => 0];
    }
    $p = push_b64u_dec($p256dh);
    $a = push_b64u_dec($auth);
    if (strlen($p) !== 65 || strlen($a) < 16) {
        return ['ok' => false, 'error' => 'Некорректные ключи подписки.', 'id' => 0];
    }

    $hash  = hash('sha256', $endpoint);
    $now   = date('Y-m-d H:i:s');
    $ua    = mb_substr(trim($ua), 0, 255);
    $label = mb_substr(trim($label), 0, 120);
    if ($label === '') {
        $label = push_guess_label($ua);
    }

    $st = db()->prepare('SELECT id FROM push_subs WHERE ep_hash = ? LIMIT 1');
    $st->execute([$hash]);
    $id = (int)($st->fetchColumn() ?: 0);

    if ($id > 0) {
        db()->prepare('UPDATE push_subs SET endpoint = ?, p256dh = ?, auth = ?, ua = ?, label = ?, last_err = ? WHERE id = ?')
            ->execute([$endpoint, $p256dh, $auth, $ua, $label, '', $id]);
        return ['ok' => true, 'error' => '', 'id' => $id];
    }

    db()->prepare('INSERT INTO push_subs (ep_hash, endpoint, p256dh, auth, ua, label, created_at) VALUES (?,?,?,?,?,?,?)')
        ->execute([$hash, $endpoint, $p256dh, $auth, $ua, $label, $now]);

    return ['ok' => true, 'error' => '', 'id' => (int)db()->lastInsertId()];
}

function push_sub_delete(int $id): void
{
    push_schema();
    db()->prepare('DELETE FROM push_subs WHERE id = ?')->execute([$id]);
}

function push_sub_forget(string $endpoint): void
{
    $endpoint = trim($endpoint);
    if ($endpoint === '') {
        return;
    }
    push_schema();
    db()->prepare('DELETE FROM push_subs WHERE ep_hash = ?')->execute([hash('sha256', $endpoint)]);
}

/** Человеческое имя устройства по User-Agent. */
function push_guess_label(string $ua): string
{
    if ($ua === '') {
        return 'Устройство';
    }
    $b = 'Браузер';
    foreach (['iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android', 'Windows' => 'Windows', 'Macintosh' => 'Mac', 'Linux' => 'Linux'] as $needle => $name) {
        if (stripos($ua, $needle) !== false) {
            $b = $name;
            break;
        }
    }
    if (stripos($ua, 'CriOS') !== false || stripos($ua, 'Chrome') !== false) {
        $b .= ' · Chrome';
    } elseif (stripos($ua, 'Safari') !== false) {
        $b .= ' · Safari';
    } elseif (stripos($ua, 'Firefox') !== false) {
        $b .= ' · Firefox';
    }
    return mb_substr($b, 0, 120);
}

/* =====================================================================
   4. ШИФРОВАНИЕ WEB PUSH (RFC 8291, aes128gcm) + VAPID (RFC 8292)
   ===================================================================== */

function push_b64u(string $bin): string
{
    return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
}

function push_b64u_dec(string $s): string
{
    $s = strtr(trim($s), '-_', '+/');
    $pad = strlen($s) % 4;
    if ($pad) {
        $s .= str_repeat('=', 4 - $pad);
    }
    $out = base64_decode($s, true);
    return $out === false ? '' : $out;
}

/** PEM-обёртка для публичного EC-ключа из «сырой» точки (04 || X || Y). */
function push_ec_pem(string $rawPoint): string
{
    $der = (string)hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $rawPoint;
    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

/** ECDSA-подпись из DER в «сырой» вид R||S (для JWT ES256). */
function push_der_to_raw(string $der, int $len = 32): string
{
    $n = strlen($der);
    if ($n < 8 || ord($der[0]) !== 0x30) {
        return '';
    }
    $pos = 2;
    if (ord($der[1]) & 0x80) {
        $pos += ord($der[1]) & 0x7f;
    }
    $out = '';
    for ($i = 0; $i < 2; $i++) {
        if ($pos + 2 > $n || ord($der[$pos]) !== 0x02) {
            return '';
        }
        $l = ord($der[$pos + 1]);
        $pos += 2;
        $part = (string)substr($der, $pos, $l);
        $pos += $l;
        $part = ltrim($part, "\0");
        $out .= str_pad($part, $len, "\0", STR_PAD_LEFT);
    }
    return $out;
}

/** Заголовок Authorization: vapid t=<jwt>, k=<key> для эндпоинта. */
function push_vapid_header(string $endpoint): string
{
    $keys = push_keys();
    if (($keys['priv'] ?? false) === false || ($keys['pub'] ?? '') === '') {
        return '';
    }

    $u = parse_url($endpoint);
    if (!is_array($u) || empty($u['host'])) {
        return '';
    }
    $aud = 'https://' . $u['host'] . (isset($u['port']) ? ':' . (int)$u['port'] : '');

    $sub = trim((string)setting('push_vapid_sub', ''));
    if ($sub === '') {
        $siteUrl = (string)(cfg()['site_url'] ?? '');
        $host = (string)(parse_url($siteUrl, PHP_URL_HOST) ?: ($u['host'] ?? 'localhost'));
        $mail = trim((string)setting('email_to', ''));
        if ($mail === '' || !filter_var($mail, FILTER_VALIDATE_EMAIL)) {
            $mail = 'admin@' . $host;
        }
        $sub = 'mailto:' . $mail;
    }

    $head = push_b64u((string)json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
    $body = push_b64u((string)json_encode(['aud' => $aud, 'exp' => time() + 43200, 'sub' => $sub]));
    $data = $head . '.' . $body;

    $sig = '';
    if (!openssl_sign($data, $sig, $keys['priv'], OPENSSL_ALGO_SHA256)) {
        return '';
    }
    $raw = push_der_to_raw($sig, 32);
    if ($raw === '') {
        return '';
    }
    return 'vapid t=' . $data . '.' . push_b64u($raw) . ', k=' . push_b64u((string)$keys['pub']);
}

/**
 * Зашифровать payload для подписки (aes128gcm).
 * @return array{0:string,1:string} [тело запроса, публичный ключ сервера] или ['','']
 */
function push_encrypt(string $payload, string $uaPubRaw, string $authSecret): array
{
    $local = @openssl_pkey_new([
        'private_key_type' => OPENSSL_KEYTYPE_EC,
        'curve_name'       => 'prime256v1',
    ]);
    if (!$local) {
        return ['', ''];
    }
    $ld = openssl_pkey_get_details($local);
    $x  = (string)($ld['ec']['x'] ?? '');
    $y  = (string)($ld['ec']['y'] ?? '');
    if ($x === '' || $y === '') {
        return ['', ''];
    }
    $asPublic = "\x04" . str_pad($x, 32, "\0", STR_PAD_LEFT) . str_pad($y, 32, "\0", STR_PAD_LEFT);

    $uaKey = @openssl_pkey_get_public(push_ec_pem($uaPubRaw));
    if (!$uaKey) {
        return ['', ''];
    }
    $secret = @openssl_pkey_derive($uaKey, $local, 32);
    if (!is_string($secret) || strlen($secret) !== 32) {
        return ['', ''];
    }

    $ikm   = hash_hkdf('sha256', $secret, 32, "WebPush: info\x00" . $uaPubRaw . $asPublic, $authSecret);
    $salt  = random_bytes(16);
    $cek   = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\x00", $salt);
    $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\x00", $salt);

    $tag = '';
    $ct  = openssl_encrypt($payload . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
    if ($ct === false || strlen($tag) !== 16) {
        return ['', ''];
    }

    $body = $salt . pack('N', 4096) . chr(65) . $asPublic . $ct . $tag;
    return [$body, $asPublic];
}

/**
 * Доставить payload одной подписке.
 * @return array{ok:bool,status:int,error:string,gone:bool}
 */
function push_deliver(array $sub, string $payload): array
{
    $endpoint = (string)($sub['endpoint'] ?? '');
    $uaPub    = push_b64u_dec((string)($sub['p256dh'] ?? ''));
    $auth     = push_b64u_dec((string)($sub['auth'] ?? ''));

    if ($endpoint === '' || strlen($uaPub) !== 65 || strlen($auth) < 16) {
        return ['ok' => false, 'status' => 0, 'error' => 'Повреждённая подписка', 'gone' => true];
    }

    [$body] = push_encrypt($payload, $uaPub, $auth);
    if ($body === '') {
        return ['ok' => false, 'status' => 0, 'error' => 'Не удалось зашифровать (нужен OpenSSL ECDH, PHP 8.1+)', 'gone' => false];
    }

    $authHeader = push_vapid_header($endpoint);
    if ($authHeader === '') {
        return ['ok' => false, 'status' => 0, 'error' => 'Не удалось подписать VAPID-запрос', 'gone' => false];
    }

    $headers = [
        'Content-Type: application/octet-stream',
        'Content-Encoding: aes128gcm',
        'TTL: 86400',
        'Utility: high',
        'Authorization: ' . $authHeader,
    ];

    if (!function_exists('curl_init')) {
        $ctx = stream_context_create(['http' => [
            'method'        => 'POST',
            'header'        => implode("\r\n", $headers),
            'content'       => $body,
            'timeout'       => 10,
            'ignore_errors' => true,
        ]]);
        $raw = @file_get_contents($endpoint, false, $ctx);
        $status = 0;
        foreach (($http_response_header ?? []) as $h) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', (string)$h, $m)) {
                $status = (int)$m[1];
            }
        }
        $ok = $raw !== false && $status >= 200 && $status < 300;
        return [
            'ok'     => $ok,
            'status' => $status,
            'error'  => $ok ? '' : ('HTTP ' . $status . ' (без cURL HTTP/2)'),
            'gone'   => in_array($status, [404, 410], true),
        ];
    }

    $ch = curl_init($endpoint);
    $opt = [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $body,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_CONNECTTIMEOUT => 6,
    ];
    if (defined('CURL_HTTP_VERSION_2TLS')) {
        $opt[CURLOPT_HTTP_VERSION] = CURL_HTTP_VERSION_2TLS;
    }
    curl_setopt_array($ch, $opt);
    $raw    = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err    = (string)curl_error($ch);
    curl_close($ch);

    $ok   = $raw !== false && $status >= 200 && $status < 300;
    $gone = in_array($status, [404, 410], true);
    $error = '';
    if (!$ok) {
        $error = $raw === false
            ? ('сеть: ' . $err)
            : ('HTTP ' . $status . ($raw ? ': ' . mb_substr(trim((string)$raw), 0, 160) : ''));
    }

    return ['ok' => $ok, 'status' => $status, 'error' => $error, 'gone' => $gone];
}

/* =====================================================================
   5. ОТПРАВКА УВЕДОМЛЕНИЙ
   ===================================================================== */

/**
 * Типы уведомлений: эмодзи перед заголовком + свой значок (icon/badge).
 * buy  — клиент готов купить сайт, hot — горячий лид от ИИ,
 * lead — новая заявка с формы, msg — сообщение онлайн-чата,
 * vk   — VK-бот, warn — ошибка/сбой, test/info — сервисные.
 * @return array{emoji:string,icon:string,badge:string,urgent:bool}
 */
function push_type_meta(string $type): array
{
    $map = [
        'buy'  => ['emoji' => '🔥', 'icon' => '/assets/img/push/buy.png',  'badge' => '/assets/img/push/badge-buy.png',  'urgent' => true],
        'hot'  => ['emoji' => '⚡', 'icon' => '/assets/img/push/hot.png',  'badge' => '/assets/img/push/badge-hot.png',  'urgent' => true],
        'lead' => ['emoji' => '🔔', 'icon' => '/assets/img/push/lead.png', 'badge' => '/assets/img/push/badge-lead.png', 'urgent' => false],
        'msg'  => ['emoji' => '💬', 'icon' => '/assets/img/push/msg.png',  'badge' => '/assets/img/push/badge-msg.png',  'urgent' => false],
        'vk'   => ['emoji' => '🤖', 'icon' => '/assets/img/push/vk.png',   'badge' => '/assets/img/push/badge-vk.png',   'urgent' => false],
        'warn' => ['emoji' => '⚠️', 'icon' => '/assets/img/push/warn.png', 'badge' => '/assets/img/push/badge-warn.png', 'urgent' => true],
        'test' => ['emoji' => '✦',  'icon' => '/assets/img/icon-192.png',  'badge' => '/assets/img/push/badge-aura.png', 'urgent' => false],
    ];
    return $map[$type] ?? ['emoji' => '✦', 'icon' => '/assets/img/icon-192.png', 'badge' => '/assets/img/push/badge-aura.png', 'urgent' => false];
}

/** Демо-тексты для кнопки «Проверить» в админке — по одному на каждый тип. @return array{0:string,1:string} */
function push_test_sample(string $type): array
{
    $samples = [
        'test' => ['aura•sites — проверка', 'Push-уведомления работают ✦ Это тестовое сообщение из админки.'],
        'buy'  => ['Клиент готов купить сайт', 'Иван · COFFEE LAB — кофейня' . "\n" . '«Готов оплатить, как забрать файлы?»'],
        'hot'  => ['Горячий лид из чата', 'ИИ: клиент спрашивает цену и сроки — ответьте быстрее, пока не остыл.'],
        'lead' => ['Новая заявка с сайта #123', 'Иван · @ivan' . "\n" . 'Лендинг для автосервиса'],
        'msg'  => ['Онлайн-чат: новое сообщение', 'Гость: Здравствуйте! Можно поменять цвета на сайте?'],
        'vk'   => ['VK-бот: нужен человек', 'Клиент просит мастера в сообщениях сообщества.'],
        'warn' => ['VK-бот: ошибка', 'Не удалось отправить ответ клиенту. Подробности в админке.'],
    ];
    return $samples[$type] ?? $samples['test'];
}

/**
 * Отправить push всем сохранённым устройствам.
 * @return array{sent:int,failed:int,errors:array<int,string>}
 */
function push_send(string $title, string $body, string $url = '', string $tag = '', string $type = 'info'): array
{
    $out = ['sent' => 0, 'failed' => 0, 'errors' => []];
    if (!push_available()) {
        $out['errors'][] = 'Web Push недоступен на сервере (нужен PHP 8.1+ с OpenSSL ECDH)';
        return $out;
    }
    $subs = push_subs();
    if (!$subs) {
        return $out;
    }

    $title = trim($title) !== '' ? mb_substr(trim($title), 0, 120, 'UTF-8') : 'aura•sites';
    $body  = trim($body);
    if (mb_strlen($body, 'UTF-8') > 600) {
        $body = mb_substr($body, 0, 597, 'UTF-8') . '…';
    }
    if ($url === '') {
        $url = '/';
    }

    $meta = push_type_meta($type);
    // Эмодзи-значок перед заголовком (если его ещё нет в начале строки).
    if (!preg_match('/^[^\p{L}\p{N}]/u', $title)) {
        $title = $meta['emoji'] . ' ' . $title;
        if (mb_strlen($title, 'UTF-8') > 120) {
            $title = mb_substr($title, 0, 119, 'UTF-8') . '…';
        }
    }

    $payload = (string)json_encode([
        'title'  => $title,
        'body'   => $body,
        'url'    => $url,
        'tag'    => $tag !== '' ? $tag : 'aura-' . $type,
        'type'   => $type,
        'icon'   => $meta['icon'],
        'badge'  => $meta['badge'],
        'urgent' => $meta['urgent'],
    ], JSON_UNESCAPED_UNICODE);

    $now = date('Y-m-d H:i:s');
    foreach ($subs as $sub) {
        $r  = push_deliver($sub, $payload);
        $id = (int)$sub['id'];
        if ($r['ok']) {
            $out['sent']++;
            try {
                db()->prepare('UPDATE push_subs SET last_ok_at = ?, last_err = ?, err_at = ? WHERE id = ?')
                    ->execute([$now, '', '', $id]);
            } catch (Throwable $e) { /* ignore */ }
            continue;
        }
        $out['failed']++;
        $out['errors'][] = (string)($sub['label'] ?? '') . ': ' . $r['error'];
        try {
            if ($r['gone']) {
                push_sub_delete($id);
            } else {
                db()->prepare('UPDATE push_subs SET last_err = ?, err_at = ? WHERE id = ?')
                    ->execute([mb_substr($r['error'], 0, 250, 'UTF-8'), $now, $id]);
            }
        } catch (Throwable $e) { /* ignore */ }
    }

    return $out;
}

/**
 * Отправить push из HTML-уведомления (в том же виде, что уходит в Telegram):
 * первая строка — заголовок, остальное — текст, ссылка — куда открыть по тапу.
 * @return array{sent:int,failed:int,errors:array<int,string>}
 */
function push_send_html(string $html, string $url = '', string $type = 'info'): array
{
    try {
        push_schema();
    } catch (Throwable $e) {
        return ['sent' => 0, 'failed' => 0, 'errors' => []];
    }

    $src = $html;
    if ($url === '' && preg_match('#<a\s[^>]*href=["\']([^"\']+)["\']#i', $src, $m)) {
        $url = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
    }
    $text = str_ireplace(['<br>', '<br/>', '<br />', '</p>', '</div>'], "\n", $src);
    $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = (string)(preg_replace('/[ \t]+/u', ' ', $text) ?? $text);

    $lines = [];
    foreach (preg_split('/\n+/u', $text) ?: [] as $line) {
        $line = trim((string)$line);
        if ($line !== '') {
            $lines[] = $line;
        }
    }
    if (!$lines) {
        return ['sent' => 0, 'failed' => 0, 'errors' => []];
    }

    $title = (string)array_shift($lines);
    if (mb_strlen($title, 'UTF-8') > 90) {
        $title = mb_substr($title, 0, 89, 'UTF-8') . '…';
    }
    if ($url !== '') {
        $lines = array_values(array_filter($lines, static function (string $l) use ($url): bool {
            return mb_strpos($l, $url) === false;
        }));
    }
    $body = implode("\n", array_slice($lines, 0, 12));

    // Один диалог/заказ = один тег: свежее сообщение обновляет уведомление, а не плодит стопку.
    $tag = 'aura-' . $type . '-' . md5($url !== '' ? $url : $title . "\n" . $body);
    return push_send($title, $body, $url, $tag, $type);
}

/* =====================================================================
   6. ДИАГНОСТИКА ДЛЯ АДМИНКИ
   ===================================================================== */

/** @return array<int,array{ok:bool,label:string,note:string}> */
function push_diag(): array
{
    $curl  = function_exists('curl_init');
    $http2 = false;
    if ($curl) {
        $v = curl_version();
        $http2 = defined('CURL_VERSION_HTTP2') && (bool)(((int)($v['features'] ?? 0)) & CURL_VERSION_HTTP2);
    }
    $site  = rtrim((string)(cfg()['site_url'] ?? ''), '/');
    $https = str_starts_with($site, 'https://') || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');

    return [
        ['ok' => function_exists('openssl_pkey_derive'), 'label' => 'OpenSSL ECDH (PHP 8.1+)', 'note' => 'шифрование push-сообщений'],
        ['ok' => function_exists('hash_hkdf'),            'label' => 'hash_hkdf',                 'note' => 'HKDF для Web Push'],
        ['ok' => $curl,                                   'label' => 'cURL',                      'note' => 'отправка на push-сервисы'],
        ['ok' => $http2,                                  'label' => 'cURL с HTTP/2',             'note' => 'нужен для Apple (iPhone)'],
        ['ok' => $https,                                  'label' => 'HTTPS',                     'note' => 'Service Worker и Web Push только по HTTPS'],
        ['ok' => push_public_key() !== '',                'label' => 'VAPID-ключи',               'note' => 'сгенерированы и сохранены'],
    ];
}