<?php
declare(strict_types=1);

/**
 * VK-бот aura•sites — Callback API.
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
 * Ответы: системный промпт + база знаний (data/ai-kb.txt, мини-ответы бот
 * разворачивает) + свежий текст главной страницы сайта (кэш 6 ч).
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

/* 3) Быстро отвечаем «ok», чтобы ВК не ретраил событие, пока ИИ думает. */
ignore_user_abort(true);
echo 'ok';
if (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
} else {
    header('Content-Length: 2');
    if (ob_get_level() > 0) @ob_end_flush();
    flush();
}

if (setting('vk_bot_enabled', '0') !== '1') exit;
$vkToken = trim((string)setting('vk_bot_token', ''));
if ($vkToken === '' || empty($ev['object']['message'])) exit;

$msg    = $ev['object']['message'];
$peerId = (int)($msg['peer_id'] ?? 0);
$fromId = (int)($msg['from_id'] ?? 0);
$text   = trim((string)($msg['text'] ?? ''));
$vkMid  = (int)($msg['id'] ?? 0);
if ($peerId <= 0 || $fromId <= 0) exit; // служебные/исходящие
$dialogUrl = 'https://vk.ru/gim' . (int)($ev['group_id'] ?? 0) . '?sel=' . $peerId;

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
}
vkb_schema();

/* Защита от повторов (ВК ретраит события): один vk_mid — один ответ. */
if ($vkMid > 0) {
    $st = db()->prepare('SELECT id FROM vk_bot_log WHERE vk_mid = ? LIMIT 1');
    $st->execute([$vkMid]);
    if ($st->fetch()) exit;
}

function vkb_send(int $peerId, string $text): void
{
    global $vkToken;
    if (mb_strlen($text) > 4000) $text = mb_substr($text, 0, 3990) . '…';
    ai_http('https://api.vk.com/method/messages.send', 'POST',
        ['Content-Type: application/x-www-form-urlencoded'],
        http_build_query([
            'access_token' => $vkToken,
            'v'            => '5.199',
            'peer_id'      => $peerId,
            'random_id'    => random_int(1, 2000000000),
            'message'      => $text,
        ]), false, 20);
}

function vkb_log(int $peerId, string $role, string $text, int $vkMid = 0): void
{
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
    if (!tg_notify_enabled()) return;
    try {
        [$ok, $err] = tg_send($html);
        if (!$ok) error_log('vkb tg: не доставлено — ' . $err);
    } catch (Throwable $e) {
        error_log('vkb tg: ' . $e->getMessage());
    }
}

/* ------------------------- события ------------------------- */

if ($ev['type'] === 'message_allow') {
    $peer = vkb_peer($peerId);
    if (!(int)$peer['greeted']) {
        vkb_send($peerId, "Привет! ✦ Я Аура — ИИ-помощник студии aura•sites.\n\nПодскажу по готовым сайтам и сборке под вашу идею: https://up.aura-assistant.ru\n\nСпросите, например: «Какие сайты есть?» или «Сколько стоит сайт с нуля?»\nЧтобы позвать живого мастера — напишите «оператор».");
        db()->prepare('UPDATE vk_bot_peers SET greeted = 1 WHERE peer_id = ?')->execute([$peerId]);
    }
    exit;
}
if ($ev['type'] !== 'message_new') exit;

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
    vkb_notify_master("🙋 <b>VK-бот: нужен человек</b>\nКлиент: https://vk.ru/id" . $fromId . "\nДиалог: " . $dialogUrl . $context);
    exit;
}
/* Вернуть бота */
if (preg_match('/^(бот|аура|ии)\b/iu', $text) && mb_strlen($text) <= 12) {
    vkb_mute($peerId, 0);
    vkb_log($peerId, 'user', $text, $vkMid);
    vkb_send($peerId, 'Я снова на связи ✦ Чем помочь?');
    exit;
}

if ((int)$peer['muted'] === 1) { // идёт живое общение — ИИ молчит
    vkb_log($peerId, 'user', $text, $vkMid);
    exit;
}

if ($text === '') {
    vkb_log($peerId, 'user', '[вложение]', $vkMid);
    vkb_send($peerId, 'Я пока понимаю только текст ✦ Напишите, пожалуйста, словами — что за сайт нужен или что понравилось на витрине: https://up.aura-assistant.ru');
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

$res = ai_reply($merged);
if ($res['ok']) {
    vkb_send($peerId, $res['text']);
    vkb_log($peerId, 'assistant', $res['text']);
    if (!(int)$peer['greeted']) {
        db()->prepare('UPDATE vk_bot_peers SET greeted = 1 WHERE peer_id = ?')->execute([$peerId]);
    }
} else {
    vkb_send($peerId, 'Ой, ИИ-помощник сейчас перегружен 😔 Мастер увидит ваше сообщение и ответит лично. Можно также посмотреть витрину: https://up.aura-assistant.ru');
    vkb_notify_master("⚠️ <b>VK-бот: ИИ не ответил</b>\nКлиент: https://vk.ru/id" . $fromId . "\nДиалог: " . $dialogUrl . "\n" . htmlspecialchars(mb_substr($text, 0, 300)) . "\nОшибки: " . htmlspecialchars(mb_substr(implode(' | ', $res['errors']), 0, 500)));
}
exit;
