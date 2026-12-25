<?php
declare(strict_types=1);

/**
 * aura•sites — сервер проверки ключей защиты демо (AURA GUARD).
 *
 * GET guard-api.php?action=check&k=<id ключа>&d=<домен>&f=<папка>&h=<хеш подписи>
 * Ответ: {"v":1,"ok":true|false,"reason":"..."}
 *
 * Вызывается из защищённых демо-страниц (assets/js/aura-guard.js) после
 * расшифровки, а также доступен для отладки из админки.
 * Никаких секретов не отдаёт: только «действует ли ключ для этого домена».
 */

require_once __DIR__ . '/lib/helpers.php';
require_once __DIR__ . '/lib/guard.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$out = ['v' => 1, 'ok' => false, 'reason' => 'bad_request'];

try {
    if (!is_installed()) {
        $out['reason'] = 'not_installed';
        echo json_encode($out);
        exit;
    }

    guard_schema();

    $keyId  = strtolower(trim((string)($_GET['k'] ?? $_POST['k'] ?? '')));
    $domain = strtolower(trim((string)($_GET['d'] ?? $_POST['d'] ?? '')));
    $folder = strtolower(trim((string)($_GET['f'] ?? $_POST['f'] ?? '')));
    $hash   = strtolower(trim((string)($_GET['h'] ?? $_POST['h'] ?? '')));
    $domain = (string)preg_replace('/:\d+$/', '', $domain);

    if ($keyId === '') {
        echo json_encode($out);
        exit;
    }

    $key = guard_key_by_public_id($keyId);

    if (!$key) {
        $out['reason'] = 'unknown';                 // ключ удалён в админке
    } elseif ((int)$key['status'] !== 1) {
        $out['reason'] = 'revoked';                 // ключ отозван
    } elseif ((int)$key['exp'] > 0 && time() > (int)$key['exp']) {
        $out['reason'] = 'expired';                 // срок действия истёк
    } elseif ($hash !== '' && !hash_equals((string)$key['sig_hash'], $hash)) {
        $out['reason'] = 'replaced';                // ключ перегенерирован — старая копия недействительна
    } elseif (!guard_domain_match((string)$key['domain'], $domain)) {
        $out['reason'] = 'domain';                  // сайт открыт не на том домене
    } elseif (!guard_folder_match((string)$key['folder'], $folder)) {
        $out['reason'] = 'folder';                  // ключ выдан для другой папки
    } else {
        $out['ok'] = true;
        $out['reason'] = '';
        $out['title'] = (string)$key['title'];
        db()->prepare('UPDATE guard_keys SET hits = hits + 1, last_check = ?, last_domain = ? WHERE id = ?')
            ->execute([time(), $domain, (int)$key['id']]);
    }

    // Неудачные проверки по существующему ключу — в счётчик «попыток».
    if (!$out['ok'] && $key && !in_array($out['reason'], ['bad_request'], true)) {
        try {
            db()->prepare('UPDATE guard_keys SET blocked = blocked + 1, last_domain = ? WHERE id = ?')
                ->execute([$domain, (int)$key['id']]);
        } catch (Throwable $e) { /* счётчик — не критично */ }
    }
} catch (Throwable $e) {
    error_log('[aura-guard-api] ' . $e->getMessage());
    $out['ok'] = false;
    $out['reason'] = 'error';
}

echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
