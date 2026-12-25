<?php
declare(strict_types=1);

/**
 * VK-бот aura•sites — Callback API (единый движок).
 *
 * Настройка в группе vk.ru/aursites:
 *  Управление → Сообщения → Сообщения сообщества: Включены.
 *  Управление → Настройки → Работа с API → Callback API:
 *    адрес: https://up.aura-assistant.ru/vk-bot.php
 *    секретный ключ и строка подтверждения — в админку сайта (Настройки → ИИ и VK-бот).
 *  Управление → Настройки → Работа с API → Ключи доступа: ключ с правом «сообщения сообщества».
 *  Типы событий: message_new, message_allow, message_deny. Версия API: 5.199.
 *
 * Команды в диалоге: «оператор» / «человек» — бот замолкает и зовёт мастера;
 * «бот» / «аура» — включает ИИ обратно.
 *
 * Журнал для диагностики: data/vk-bot.log (пишется только если папка data доступна).
 *
 * ИСПРАВЛЕНО (важно):
 *  1) Дедупликация теперь по паре (peer_id + id сообщения). В API 5.199 id сообщения
 *     уникален ТОЛЬКО внутри диалога (счётчик 1,2,3… в каждом диалоге свой), поэтому
 *     старая проверка «WHERE vk_mid = ?» молча съедала сообщения из других диалогов.
 *  2) «ok» отдаётся ВК мгновенно и корректно (заголовки ДО тела, Connection: close,
 *     Content-Length) — раньше ВК ждал окончания генерации ИИ и считал доставку
 *     неудачной, ретраил и мог отключить сервер.
 *  3) Повторная доставка ВК после сбоя/таймаута хостинга теперь обрабатывается
 *     заново (незавершённая попытка старше 5 минут не блокирует ретрай).
 *  4) Ошибки messages.send проверяются и пишутся в журнал; есть запасной ответ
 *     при фатальной ошибке PHP, чтобы клиент не оставался в тишине.
 */

require_once __DIR__ . '/lib/ai.php';
require_once __DIR__ . '/lib/notify.php';

header('Content-Type: text/plain; charset=utf-8');

$raw = file_get_contents('php://input');
$ev  = json_decode((string)$raw, true);
if (!is_array($ev) || empty($ev['type'])) { http_response_code(400); echo 'bad request'; exit; }

/* 1) Подтверждение сервера — всегда первым делом. */
if ($ev['type'] === 'confirmation') {
    echo (string)setting('vk_bot_confirm', '');
    exit;
}

/* 2) Секретный ключ. */
$secret = (string)setting('vk_bot_secret', '');
if ($secret !== '' && (string)($ev['secret'] ?? '') !== $secret) {
    http_response_code(403); echo 'forbidden'; exit;
}

/* 3) Мгновенно отвечаем «ok» и продолжаем работу в фоне.
   Заголовки — ДО вывода тела; иначе при выключенном буфере вывода header()
   после echo падает с warning, и ВК получает мусор вместо «ok». */
ignore_user_abort(true);
if (function_exists('fastcgi_finish_request')) {
    echo 'ok';
    fastcgi_finish_request();
} else {
    while (ob_get_level() > 0) @ob_end_clean();
    header('Connection: close');
    header('Content-Length: 2');
    echo 'ok';
    flush();
}
@set_time_limit(300);

/* ------------------------- диагностика ------------------------- */

function vkb_debug(string $line): void
{
    $f = __DIR__ . '/data/vk-bot.log';
    if (!is_dir(dirname($f))) return;
    if (@filesize($f) > 300000) @file_put_contents($f, ''); // ротация ~300 КБ
    @file_put_contents($f, date('d.m H:i:s') . ' ' . $line . "\n", FILE_APPEND | LOCK_EX);
}

/* Состояние текущей обработки — для запасного ответа при фатальной ошибке. */
$GLOBALS['vkb_state'] = ['peer' => 0, 'mid' => 0, 'answered' => false];

register_shutdown_function(static function (): void {
    $s = $GLOBALS['vkb_state'] ?? null;
    if (!is_array($s) || $s['peer'] <= 0 || !empty($s['answered'])) return;
    $err = error_get_last();
    if (!$err || !in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) return;
    try {
        vkb_debug('fatal peer=' . $s['peer'] . ': ' . $err['message'] . ' @ ' . basename($err['file']) . ':' . $err['line']);
        if (vkb_send($s['peer'], 'Ой, я задумался слишком надолго 😔 Мастер увидит ваше сообщение и ответит лично. Можно пока посмотреть витрину: https://up.aura-assistant.ru')) {
            vkb_seen_done($s['peer'], $s['mid']);
        }
        vkb_notify_master("⚠️ <b>VK-бот: фатальная ошибка PHP</b>\n" . htmlspecialchars(mb_substr($err['message'], 0, 300)));
    } catch (Throwable $e) {}
});

/* ------------------------- хранилище ------------------------- */

function vkb_schema(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    $sqlite = db_driver() === 'sqlite';
    $pk  = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY';
    $opt = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    db()->exec("CREATE TABLE IF NOT EXISTS vk_bot_log (
        id $pk,
        vk_mid INT NOT NULL DEFAULT 0,
        peer_id INT NOT NULL DEFAULT 0,
        role VARCHAR(16) NOT NULL DEFAULT 'user',
        body TEXT,
        created_at DATETIME NOT NULL
    )$opt");
    db()->exec("CREATE TABLE IF NOT EXISTS vk_bot_peers (
        peer_id INT PRIMARY KEY,
        muted INT NOT NULL DEFAULT 0,
        greeted INT NOT NULL DEFAULT 0
    )$opt");
    /* Реестр обработанных событий: ключ — ДИАЛОГ + сообщение. */
    db()->exec("CREATE TABLE IF NOT EXISTS vk_bot_seen (
        peer_id INT NOT NULL,
        vk_mid INT NOT NULL,
        created_at DATETIME NOT NULL,
        done INT NOT NULL DEFAULT 0,
        PRIMARY KEY (peer_id, vk_mid)
    )$opt");
}
vkb_schema();

/**
 * Атомарно «застолбить» событие. true — можно обрабатывать.
 * ВК ретраит доставку: завершённые события не обрабатываем повторно;
 * незавершённая попытка старше 5 минут (скрипт убит хостингом) — разрешаем ретрай.
 */
function vkb_claim(int $peerId, int $vkMid): bool
{
    if ($vkMid <= 0) return true;
    $now = date('Y-m-d H:i:s');
    try {
        db()->prepare('INSERT INTO vk_bot_seen (peer_id, vk_mid, created_at, done) VALUES (?,?,?,0)')
            ->execute([$peerId, $vkMid, $now]);
        return true;
    } catch (Throwable $e) { /* запись уже есть */ }
    $st = db()->prepare('SELECT done, created_at FROM vk_bot_seen WHERE peer_id = ? AND vk_mid = ?');
    $st->execute([$peerId, $vkMid]);
    $row = $st->fetch();
    if (!$row) return true;
    if ((int)$row['done'] === 1) return false;                       // уже ответили
    if (strtotime((string)$row['created_at']) > time() - 300) return false; // идёт обработка
    /* зависшая попытка: перехватываем атомарно (защита от гонки ретраев) */
    $up = db()->prepare('UPDATE vk_bot_seen SET created_at = ? WHERE peer_id = ? AND vk_mid = ? AND created_at = ? AND done = 0');
    $up->execute([$now, $peerId, $vkMid, $row['created_at']]);
    return $up->rowCount() > 0;
}

function vkb_seen_done(int $peerId, int $vkMid): void
{
    if ($vkMid <= 0) return;
    db()->prepare('UPDATE vk_bot_seen SET done = 1 WHERE peer_id = ? AND vk_mid = ?')->execute([$peerId, $vkMid]);
    if (random_int(1, 50) === 1) {
        db()->exec("DELETE FROM vk_bot_seen WHERE created_at < '" . date('Y-m-d H:i:s', time() - 7 * 86400) . "'");
    }
}

/** Отправка сообщения с проверкой ответа VK и одной повторной попыткой. */
function vkb_send(int $peerId, string $text): bool
{
    global $vkToken;
    if (mb_strlen($text) > 4000) $text = mb_substr($text, 0, 3990) . '…';
    for ($try = 1; $try <= 2; $try++) {
        [$code, $body, $err] = ai_http('https://api.vk.com/method/messages.send', 'POST',
            ['Content-Type: application/x-www-form-urlencoded'],
            http_build_query([
                'access_token' => $vkToken,
                'v'            => '5.199',
                'peer_id'      => $peerId,
                'random_id'    => random_int(1, 2000000000),
                'message'      => $text,
            ]), false, 20);
        $d = json_decode($body, true);
        if ($code === 200 && isset($d['response'])) {
            $GLOBALS['vkb_state']['answered'] = true;
            return true;
        }
        $why = $err !== '' ? $err : ('HTTP ' . $code . ' ' . mb_substr($body, 0, 200));
        vkb_debug('send fail peer=' . $peerId . ' try=' . $try . ': ' . $why);
        $vkCode = (int)($d['error']['error_code'] ?? 0);
        if (in_array($vkCode, [5, 7, 15, 901, 902, 914], true)) break; // неверный токен/нет права/приватность — ретрай бесполезен
        if ($try === 1) sleep(1);
    }
    return false;
}

/** Индикатор «печатает…», пока ИИ думает. */
function vkb_typing(int $peerId): void
{
    global $vkToken;
    ai_http('https://api.vk.com/method/messages.setActivity', 'POST',
        ['Content-Type: application/x-www-form-urlencoded'],
        http_build_query(['access_token' => $vkToken, 'v' => '5.199', 'peer_id' => $peerId, 'type' => 'typing']),
        false, 8);
}

function vkb_log(int $peerId, string $role, string $text, int $vkMid = 0): void
{
    /* защита от дубля в истории при повторной обработке ретрая */
    if ($vkMid > 0 && $role === 'user') {
        $st = db()->prepare("SELECT id FROM vk_bot_log WHERE peer_id = ? AND vk_mid = ? AND role = 'user' LIMIT 1");
        $st->execute([$peerId, $vkMid]);
        if ($st->fetch()) return;
    }
    db()->prepare('INSERT INTO vk_bot_log (vk_mid, peer_id, role, body, created_at) VALUES (?,?,?,?,?)')
        ->execute([$vkMid, $peerId, $role, mb_substr($text, 0, 4000), date('Y-m-d H:i:s')]);
    /* чистим старое, чтобы таблица не росла бесконечно */
    if (random_int(1, 50) === 1) {
        db()->exec("DELETE FROM vk_bot_log WHERE created_at < '" . date('Y-m-d H:i:s', time() - 30 * 86400) . "'");
    }
}

function vkb_peer(int $peerId): array
{
    $st = db()->prepare('SELECT * FROM vk_bot_peers WHERE peer_id = ?');
    $st->execute([$peerId]);
    $row = $st->fetch();
    if (!$row) {
        db()->prepare('INSERT INTO vk_bot_peers (peer_id, muted, greeted) VALUES (?,0,0)')->execute([$peerId]);
        return ['muted' => 0, 'greeted' => 0];
    }
    return $row;
}

function vkb_mute(int $peerId, int $muted): void
{
    db()->prepare('UPDATE vk_bot_peers SET muted = ? WHERE peer_id = ?')->execute([$muted, $peerId]);
}

function vkb_notify_master(string $html): void
{
    if (!tg_notify_enabled() && !push_notify_ready()) return;
    try {
        $url  = preg_match('#https://vk\.(?:ru|com)/[^\s<"\']+#u', $html, $m) ? $m[0] : '';
        $type = mb_strpos($html, '⚠️') !== false ? 'warn' : 'vk';
        $r = notify_all($html, $url, $type);
        if (!$r['any'] && $r['tg_err'] !== '') error_log('vkb notify: не доставлено — ' . $r['tg_err']);
    } catch (Throwable $e) {
        error_log('vkb notify: ' . $e->getMessage());
    }
}

/* ------------------------- события ------------------------- */

if (setting('vk_bot_enabled', '0') !== '1') exit;
$vkToken = trim((string)setting('vk_bot_token', ''));
if ($vkToken === '') exit;

$type = (string)$ev['type'];
$obj  = is_array($ev['object'] ?? null) ? $ev['object'] : [];

/* Разрешение на сообщения → приветствие (peer может лежать прямо в object). */
if ($type === 'message_allow') {
    $peerId = (int)($obj['peer_id'] ?? $obj['message']['peer_id'] ?? $obj['user_id'] ?? 0);
    if ($peerId <= 0) exit;
    $peer = vkb_peer($peerId);
    if (!(int)$peer['greeted']) {
        if (vkb_send($peerId, "Привет! ✦ Я Аура — ИИ-помощник студии aura•sites.\n\nПодскажу по готовым сайтам и сборке под вашу идею: https://up.aura-assistant.ru\n\nСпросите, например: «Какие сайты есть?» или «Сколько стоит сайт с нуля?»\nЧтобы позвать живого мастера — напишите «оператор».")) {
            db()->prepare('UPDATE vk_bot_peers SET greeted = 1 WHERE peer_id = ?')->execute([$peerId]);
        }
    }
    exit;
}
/* Клиент запретил сообщения — не пишем ему. */
if ($type === 'message_deny') {
    $peerId = (int)($obj['peer_id'] ?? $obj['user_id'] ?? 0);
    if ($peerId > 0) vkb_mute($peerId, 1);
    exit;
}
if ($type !== 'message_new') exit;

$msg = is_array($obj['message'] ?? null) ? $obj['message'] : [];
$peerId = (int)($msg['peer_id'] ?? 0);
$fromId = (int)($msg['from_id'] ?? 0);
$text   = trim((string)($msg['text'] ?? ''));
/* conversation_message_id — счётчик внутри диалога; в 5.199 id ему равен.
   Дедуплицируем СТРОГО парой (peer_id, mid). */
$vkMid  = (int)($msg['conversation_message_id'] ?? $msg['id'] ?? 0);
if ($peerId <= 0 || $fromId <= 0 || !empty($msg['action'])) exit; // служебные/исходящие
$GLOBALS['vkb_state']['peer'] = $peerId;
$GLOBALS['vkb_state']['mid']  = $vkMid;
$dialogUrl = 'https://vk.ru/gim' . (int)($ev['group_id'] ?? 0) . '?sel=' . $peerId;

if (!vkb_claim($peerId, $vkMid)) {
    vkb_debug('dup peer=' . $peerId . ' mid=' . $vkMid . ' — пропуск (уже обработано/обрабатывается)');
    exit;
}
vkb_debug('new peer=' . $peerId . ' mid=' . $vkMid . ' text=' . mb_substr($text, 0, 80));

try {
    $peer = vkb_peer($peerId);

    /* Команда «позвать человека» */
    if (preg_match('/^(оператор|человек|менеджер|мастер|админ)\b/iu', $text)) {
        /* контекст для мастера: последние реплики до команды (сама команда неинформативна) */
        $st = db()->prepare("SELECT role, body FROM vk_bot_log WHERE peer_id = ? AND body <> '[вложение]' ORDER BY id DESC LIMIT 3");
        $st->execute([$peerId]);
        $ctxLines = [];
        foreach (array_reverse($st->fetchAll() ?: []) as $h) {
            $ctxLines[] = ($h['role'] === 'user' ? 'Клиент: ' : 'Бот: ') . mb_substr((string)$h['body'], 0, 120);
        }
        $context = $ctxLines ? "\n\nПоследние реплики:\n" . htmlspecialchars(implode("\n", $ctxLines)) : '';
        vkb_mute($peerId, 1);
        vkb_log($peerId, 'user', $text, $vkMid);
        vkb_send($peerId, 'Позвал мастера ✦ Он ответит здесь лично, как только увидит сообщение. Чтобы вернуть ИИ-помощника, напишите «бот».');
        vkb_seen_done($peerId, $vkMid);
        vkb_notify_master("🙋 <b>VK-бот: нужен человек</b>\nКлиент: https://vk.ru/id" . $fromId . "\nДиалог: " . $dialogUrl . $context);
        exit;
    }
    /* Вернуть бота */
    if (preg_match('/^(бот|аура|ии)\b/iu', $text) && mb_strlen($text) <= 12) {
        vkb_mute($peerId, 0);
        vkb_log($peerId, 'user', $text, $vkMid);
        vkb_send($peerId, 'Я снова на связи ✦ Чем помочь?');
        vkb_seen_done($peerId, $vkMid);
        exit;
    }

    if ((int)$peer['muted'] === 1) { // идёт живое общение — ИИ молчит
        vkb_log($peerId, 'user', $text, $vkMid);
        vkb_seen_done($peerId, $vkMid);
        exit;
    }

    if ($text === '') {
        vkb_log($peerId, 'user', '[вложение]', $vkMid);
        vkb_send($peerId, 'Я пока понимаю только текст ✦ Напишите, пожалуйста, словами — что за сайт нужен или что понравилось на витрине: https://up.aura-assistant.ru');
        vkb_seen_done($peerId, $vkMid);
        exit;
    }

    /* История диалога (последние 12 реплик) */
    $st = db()->prepare('SELECT role, body FROM vk_bot_log WHERE peer_id = ? ORDER BY id DESC LIMIT 12');
    $st->execute([$peerId]);
    $history = array_reverse($st->fetchAll() ?: []);
    $messages = [];
    foreach ($history as $h) {
        if ($h['body'] === '[вложение]') continue;
        $messages[] = ['role' => $h['role'] === 'assistant' ? 'assistant' : 'user', 'text' => (string)$h['body']];
    }
    $messages[] = ['role' => 'user', 'text' => mb_substr($text, 0, 2000)];
    /* склеиваем подряд идущие реплики одной роли — требование некоторых моделей */
    $merged = [];
    foreach ($messages as $m) {
        $n = count($merged);
        if ($n && $merged[$n - 1]['role'] === $m['role']) $merged[$n - 1]['text'] .= "\n" . $m['text'];
        else $merged[] = $m;
    }

    vkb_log($peerId, 'user', $text, $vkMid);

    vkb_typing($peerId);
    $res = ai_reply($merged);
    if ($res['ok']) {
        if (vkb_send($peerId, $res['text'])) {
            vkb_log($peerId, 'assistant', $res['text']);
            vkb_debug('reply ok peer=' . $peerId . ' provider=' . $res['provider'] . (!empty($res['lead']) ? ' LEAD' : ''));
            /* Клиент готов к заказу — уведомляем мастера (не чаще раза в 6 ч на диалог). */
            if (!empty($res['lead'])) {
                ai_lead_notify('vk_' . $peerId,
                    "🔥 <b>VK-бот: клиент готов к заказу</b>\n"
                    . "Клиент: https://vk.ru/id" . $fromId . "\n"
                    . "Диалог: " . $dialogUrl . "\n\n"
                    . "Клиент: " . htmlspecialchars(mb_substr($text, 0, 300)) . "\n"
                    . "Аура: " . htmlspecialchars(mb_substr($res['text'], 0, 400)));
            }
        } else {
            vkb_notify_master("⚠️ <b>VK-бот: не удалось отправить ответ ВК</b>\nДиалог: " . $dialogUrl . "\nПодробности в data/vk-bot.log");
        }
        vkb_seen_done($peerId, $vkMid);
        if (!(int)$peer['greeted']) {
            db()->prepare('UPDATE vk_bot_peers SET greeted = 1 WHERE peer_id = ?')->execute([$peerId]);
        }
    } else {
        vkb_send($peerId, 'Ой, ИИ-помощник сейчас перегружен 😔 Мастер увидит ваше сообщение и ответит лично. Можно также посмотреть витрину: https://up.aura-assistant.ru');
        vkb_seen_done($peerId, $vkMid);
        vkb_debug('ai fail peer=' . $peerId . ': ' . mb_substr(implode(' | ', $res['errors']), 0, 300));
        vkb_notify_master("⚠️ <b>VK-бот: ИИ не ответил</b>\nКлиент: https://vk.ru/id" . $fromId . "\nДиалог: " . $dialogUrl . "\n" . htmlspecialchars(mb_substr($text, 0, 300)) . "\nОшибки: " . htmlspecialchars(mb_substr(implode(' | ', $res['errors']), 0, 500)));
    }
} catch (Throwable $e) {
    vkb_debug('error peer=' . $peerId . ': ' . $e->getMessage());
    vkb_send($peerId, 'Ой, что-то пошло не так 😔 Мастер увидит ваше сообщение и ответит лично. Витрина: https://up.aura-assistant.ru');
    vkb_seen_done($peerId, $vkMid);
    vkb_notify_master("⚠️ <b>VK-бот: ошибка обработки</b>\nДиалог: " . $dialogUrl . "\n" . htmlspecialchars(mb_substr($e->getMessage(), 0, 300)));
}
exit;
