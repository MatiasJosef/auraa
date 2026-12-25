<?php
declare(strict_types=1);

/**
 * ============================================================
 *  aura•sites — AURA GUARD: защита демо-сайтов от копирования
 * ============================================================
 *  Каждый демо-сайт (/demo/<папка>/index.html) превращается в
 *  «защищённую оболочку»:
 *
 *   • исходный HTML шифруется AES-256-GCM и лежит внутри страницы
 *     (блок #aura-vault, base64url);
 *   • ключ расшифровки выводится из лицензионного ключа-токена
 *     (#aura-guard), подписанного сервером (ECDSA P-256);
 *   • в токене зашиты домен (или поддомен) и папка/категория демо;
 *   • встроенный скрипт (assets/js/aura-guard.js) проверяет подпись,
 *     домен, папку и срок, затем расшифровывает страницу;
 *   • при любой ошибке — ключ удалили, изменили, открыли копию на
 *     другом домене, отозвали ключ в админке — показывается заглушка
 *     «Сайт заблокирован»;
 *   • после расшифровки скрипт сверяется с сервером (guard-api.php):
 *     отозванный или удалённый в админке ключ блокирует сайт в
 *     течение нескольких минут (кэш проверки — 10 минут).
 *
 *  Ключи и исходники демо хранятся в таблицах guard_keys / guard_demos
 *  (создаются автоматически). Управление: админка → «Защита демо».
 * ============================================================
 */

/* =====================================================================
   СХЕМА
   ===================================================================== */

function guard_schema(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    if (setting('guard_schema', '0') === '1') return;

    $sqlite = db_driver() === 'sqlite';
    $pk  = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT AUTO_INCREMENT PRIMARY KEY';
    $opt = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
    $txt = $sqlite ? 'TEXT' : 'LONGTEXT';

    try {
        db()->exec("CREATE TABLE IF NOT EXISTS guard_keys (
            id $pk,
            key_id VARCHAR(24) NOT NULL DEFAULT '',
            title VARCHAR(160) NOT NULL DEFAULT '',
            domain VARCHAR(190) NOT NULL DEFAULT '',
            folder VARCHAR(120) NOT NULL DEFAULT '*',
            category VARCHAR(80) NOT NULL DEFAULT '',
            status TINYINT NOT NULL DEFAULT 1,
            exp INT NOT NULL DEFAULT 0,
            token TEXT NULL,
            sig_hash VARCHAR(32) NOT NULL DEFAULT '',
            hits INT NOT NULL DEFAULT 0,
            blocked INT NOT NULL DEFAULT 0,
            last_check INT NOT NULL DEFAULT 0,
            last_domain VARCHAR(190) NOT NULL DEFAULT '',
            created_at VARCHAR(19) NOT NULL DEFAULT '',
            updated_at VARCHAR(19) NOT NULL DEFAULT ''
        )$opt");
        db()->exec("CREATE TABLE IF NOT EXISTS guard_demos (
            id $pk,
            folder VARCHAR(120) NOT NULL DEFAULT '',
            title VARCHAR(200) NOT NULL DEFAULT '',
            key_id VARCHAR(24) NOT NULL DEFAULT '',
            source $txt NULL,
            protected_at VARCHAR(19) NOT NULL DEFAULT '',
            updated_at VARCHAR(19) NOT NULL DEFAULT '',
            size INT NOT NULL DEFAULT 0
        )$opt");
    } catch (Throwable $e) {
        error_log('[aura-guard] schema: ' . $e->getMessage());
    }
    set_setting('guard_schema', '1');
}

/* =====================================================================
   КОДИРОВАНИЕ / ПОДПИСЬ / ШИФРОВАНИЕ
   ===================================================================== */

function guard_b64u(string $bin): string
{
    return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
}

function guard_b64u_dec(string $s): string
{
    $s = strtr(trim($s), '-_', '+/');
    $r = strlen($s) % 4;
    if ($r) $s .= str_repeat('=', 4 - $r);
    $out = base64_decode($s, true);
    return $out === false ? '' : $out;
}

/**
 * Ключевая пара сервера (ECDSA P-256). Приватный ключ и публичная
 * точка (65 байт: 0x04 || X || Y) живут в settings и создаются один раз.
 * @return array{sk:string,pk:string}
 */
function guard_identity(): array
{
    static $cache = null;
    if ($cache !== null) return $cache;

    $sk = (string)setting('guard_sk', '');
    $pk = (string)setting('guard_pk', '');
    if ($sk !== '' && $pk !== '') {
        return $cache = ['sk' => $sk, 'pk' => $pk];
    }
    if (!function_exists('openssl_pkey_new')) {
        throw new RuntimeException('Расширение OpenSSL недоступно — защита демо не может быть создана.');
    }
    $res = openssl_pkey_new([
        'private_key_type' => OPENSSL_KEYTYPE_EC,
        'curve_name'       => 'prime256v1',
    ]);
    if (!$res) {
        throw new RuntimeException('OpenSSL не смог создать ключ P-256: ' . (string)openssl_error_string());
    }
    $pem = '';
    if (!openssl_pkey_export($res, $pem) || $pem === '') {
        throw new RuntimeException('OpenSSL не смог экспортировать ключ: ' . (string)openssl_error_string());
    }
    $det = openssl_pkey_get_details($res);
    $x = (string)($det['ec']['x'] ?? '');
    $y = (string)($det['ec']['y'] ?? '');
    if (strlen($x) === 0 || strlen($y) === 0) {
        throw new RuntimeException('OpenSSL не вернул координаты ключа P-256.');
    }
    $point = "\x04" . str_pad($x, 32, "\0", STR_PAD_LEFT) . str_pad($y, 32, "\0", STR_PAD_LEFT);
    $pkB64 = guard_b64u($point);

    set_setting('guard_sk', $pem);
    set_setting('guard_pk', $pkB64);
    return $cache = ['sk' => $pem, 'pk' => $pkB64];
}

/** Подпись ECDSA (SHA-256) в «сыром» виде r||s (64 байта). */
function guard_sign_raw(string $data): string
{
    $id  = guard_identity();
    $der = '';
    if (!openssl_sign($data, $der, $id['sk'], OPENSSL_ALGO_SHA256)) {
        throw new RuntimeException('Не удалось подписать ключ: ' . (string)openssl_error_string());
    }
    $raw = guard_der_to_raw($der);
    if ($raw === '') throw new RuntimeException('Не удалось разобрать подпись ECDSA.');
    return $raw;
}

/** DER (Sequence of two INTEGER) → r||s по 32 байта (формат WebCrypto). */
function guard_der_to_raw(string $der): string
{
    $n = strlen($der);
    if ($n < 8 || ord($der[0]) !== 0x30) return '';
    $p = 1;
    $len = ord($der[$p++]);
    if ($len & 0x80) {
        $cnt = $len & 0x7f;
        if ($cnt < 1 || $cnt > 2 || $p + $cnt > $n) return '';
        $p += $cnt;
    }
    $parts = [];
    for ($i = 0; $i < 2; $i++) {
        if ($p + 2 > $n || ord($der[$p]) !== 0x02) return '';
        $l = ord($der[$p + 1]);
        $p += 2;
        if ($l === 0 || $p + $l > $n) return '';
        $v = ltrim(substr($der, $p, $l), "\0");
        $p += $l;
        if (strlen($v) > 32) return '';
        $parts[] = str_pad($v, 32, "\0", STR_PAD_LEFT);
    }
    return $parts[0] . $parts[1];
}

/**
 * Собирает лицензионный ключ-токен: base64url(payload) . base64url(подпись).
 * @param array{key_id:string,domain:string,folder:string,category?:string,exp?:int} $k
 * @return array{token:string,sig_hash:string,payload:array}
 */
function guard_token_make(array $k): array
{
    $payload = [
        'v'  => 1,
        'id' => (string)$k['key_id'],
        'd'  => (string)$k['domain'],
        'f'  => (string)$k['folder'],
        'c'  => (string)($k['category'] ?? ''),
        'i'  => time(),
        'x'  => (int)($k['exp'] ?? 0),
    ];
    $pb  = guard_b64u((string)json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    $sig = guard_b64u(guard_sign_raw($pb));
    return [
        'token'    => $pb . '.' . $sig,
        'sig_hash' => substr(hash('sha256', $sig), 0, 16),
        'payload'  => $payload,
    ];
}

/** Шифрование HTML ключом, выведенным из токена (SHA-256). */
function guard_encrypt(string $html, string $token): string
{
    $key = hash('sha256', 'aura-guard:v1|' . $token, true);
    $iv  = random_bytes(12);
    $tag = '';
    $ct  = openssl_encrypt($html, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16);
    if ($ct === false) throw new RuntimeException('Не удалось зашифровать страницу демо.');
    return guard_b64u($iv . $ct . $tag);
}

function guard_decrypt(string $b64, string $token): ?string
{
    $raw = guard_b64u_dec($b64);
    if (strlen($raw) < 12 + 16 + 1) return null;
    $iv  = substr($raw, 0, 12);
    $tag = substr($raw, -16);
    $ct  = substr($raw, 12, -16);
    $key = hash('sha256', 'aura-guard:v1|' . $token, true);
    $out = openssl_decrypt($ct, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
    return $out === false ? null : $out;
}

/* =====================================================================
   ДОМЕН / ПАПКА
   ===================================================================== */

/** Совпадает ли домен с привязкой ключа (точный адрес или *.поддомены). */
function guard_domain_match(string $pattern, string $host): bool
{
    $p = strtolower(trim($pattern));
    $h = strtolower(trim($host));
    $h = (string)preg_replace('/:\d+$/', '', $h);
    $h = rtrim($h, '.');
    if (str_starts_with($p, 'www.')) $p = substr($p, 4);   // www.site.ru ≡ site.ru
    if (str_starts_with($h, 'www.')) $h = substr($h, 4);
    if ($p === '' || $h === '') return false;
    if (str_starts_with($p, '*.')) {
        $base = substr($p, 1); // «.domain.tld»
        return strlen($h) > strlen($base) && str_ends_with($h, $base);
    }
    return $h === $p;
}

/** Папка демо: «*» — любая, иначе точное имя папки. */
function guard_folder_match(string $pattern, string $folder): bool
{
    $p = guard_clean_folder($pattern);
    if ($p === '*') return true;
    return $p === strtolower(trim($folder));
}

function guard_clean_folder(string $f): string
{
    $f = strtolower(trim($f));
    if ($f === '' || $f === '*' || $f === 'all' || $f === 'все') return '*';
    $f = (string)preg_replace('/[^a-z0-9_-]/', '', $f);
    return $f === '' ? '*' : substr($f, 0, 120);
}

/** Хост основного сайта (для «своих» ключей). */
function guard_site_host(): string
{
    $h = (string)parse_url((string)(cfg()['site_url'] ?? ''), PHP_URL_HOST);
    if ($h === '') {
        $h = (string)($_SERVER['HTTP_HOST'] ?? '');
        $h = (string)preg_replace('/:\d+$/', '', $h);
    }
    return strtolower($h) ?: 'localhost';
}

/* =====================================================================
   КЛЮЧИ (guard_keys)
   ===================================================================== */

/** @return array<int,array<string,mixed>> */
function guard_keys_all(): array
{
    guard_schema();
    try {
        return db()->query('SELECT * FROM guard_keys ORDER BY id DESC')->fetchAll();
    } catch (Throwable $e) {
        error_log('[aura-guard] keys: ' . $e->getMessage());
        return [];
    }
}

function guard_key_by_public_id(string $keyId): ?array
{
    guard_schema();
    $keyId = strtolower(trim($keyId));
    if ($keyId === '' || !preg_match('/^[a-f0-9]{4,24}$/', $keyId)) return null;
    try {
        $st = db()->prepare('SELECT * FROM guard_keys WHERE key_id = ? LIMIT 1');
        $st->execute([$keyId]);
        $r = $st->fetch();
        return $r ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

function guard_key_by_id(int $id): ?array
{
    guard_schema();
    $st = db()->prepare('SELECT * FROM guard_keys WHERE id = ? LIMIT 1');
    $st->execute([$id]);
    $r = $st->fetch();
    return $r ?: null;
}

/**
 * Выпуск нового ключа.
 * @param array{domain:string,folder?:string,category?:string,title?:string,days?:int} $d
 */
function guard_key_issue(array $d): ?array
{
    guard_schema();
    $domain = strtolower(trim((string)($d['domain'] ?? '')));
    $domain = rtrim($domain, '/');
    $domain = (string)preg_replace('#^https?://#i', '', $domain);
    $domain = (string)preg_replace('#/.*$#', '', $domain);
    if ($domain === '' || !preg_match('/^(\*\.)?[a-z0-9.-]+$/i', $domain) || str_contains($domain, '..')) return null;

    $folder = guard_clean_folder((string)($d['folder'] ?? '*'));
    $cat    = mb_substr(trim((string)($d['category'] ?? '')), 0, 80);
    $title  = mb_substr(trim((string)($d['title'] ?? '')), 0, 150);
    $days   = max(0, (int)($d['days'] ?? 0));
    $exp    = $days > 0 ? time() + $days * 86400 : 0;

    $keyId = '';
    for ($i = 0; $i < 8; $i++) {
        $cand = bin2hex(random_bytes(6));
        if (!guard_key_by_public_id($cand)) {
            $keyId = $cand;
            break;
        }
    }
    if ($keyId === '') return null;

    $made = guard_token_make([
        'key_id' => $keyId, 'domain' => $domain, 'folder' => $folder,
        'category' => $cat, 'exp' => $exp,
    ]);
    $now = date('Y-m-d H:i:s');
    $st = db()->prepare('INSERT INTO guard_keys (key_id, title, domain, folder, category, status, exp, token, sig_hash, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
    $st->execute([
        $keyId,
        $title !== '' ? $title : ('Ключ · ' . ($folder === '*' ? 'все демо' : $folder)),
        $domain, $folder, $cat, 1, $exp, $made['token'], $made['sig_hash'], $now, $now,
    ]);
    return guard_key_by_public_id($keyId);
}

/** Перегенерировать ключ: новая подпись и срок, старый токен становится недействительным. */
function guard_key_rotate(int $id): ?array
{
    $key = guard_key_by_id($id);
    if (!$key) return null;
    $made = guard_token_make([
        'key_id' => (string)$key['key_id'], 'domain' => (string)$key['domain'],
        'folder' => (string)$key['folder'], 'category' => (string)$key['category'],
        'exp' => (int)$key['exp'],
    ]);
    db()->prepare('UPDATE guard_keys SET token = ?, sig_hash = ?, updated_at = ? WHERE id = ?')
        ->execute([$made['token'], $made['sig_hash'], date('Y-m-d H:i:s'), $id]);
    return guard_key_by_id($id);
}

function guard_key_set_status(int $id, int $status): void
{
    db()->prepare('UPDATE guard_keys SET status = ?, updated_at = ? WHERE id = ?')
        ->execute([$status ? 1 : 0, date('Y-m-d H:i:s'), $id]);
}

function guard_key_update_fields(int $id, string $title, string $domain, string $folder, string $category, int $days): ?array
{
    $key = guard_key_by_id($id);
    if (!$key) return null;
    $domain = strtolower(trim($domain));
    $domain = (string)preg_replace('#^https?://#i', '', $domain);
    $domain = (string)preg_replace('#/.*$#', '', $domain);
    if ($domain === '' || !preg_match('/^(\*\.)?[a-z0-9.-]+$/i', $domain)) return null;
    $folder = guard_clean_folder($folder);
    $exp = $days > 0 ? time() + $days * 86400 : 0;
    $made = guard_token_make([
        'key_id' => (string)$key['key_id'], 'domain' => $domain, 'folder' => $folder,
        'category' => mb_substr(trim($category), 0, 80), 'exp' => $exp,
    ]);
    db()->prepare('UPDATE guard_keys SET title = ?, domain = ?, folder = ?, category = ?, exp = ?, token = ?, sig_hash = ?, updated_at = ? WHERE id = ?')
        ->execute([mb_substr(trim($title), 0, 150) ?: (string)$key['title'], $domain, $folder, mb_substr(trim($category), 0, 80), $exp, $made['token'], $made['sig_hash'], date('Y-m-d H:i:s'), $id]);
    return guard_key_by_id($id);
}

/** Действующий ключ, подходящий папке на нашем домене. */
function guard_key_for_folder(string $folder): ?array
{
    guard_schema();
    $host = guard_site_host();
    try {
        $st = db()->prepare('SELECT * FROM guard_keys WHERE status = 1 AND (folder = ? OR folder = ?) ORDER BY id DESC');
        $st->execute([$folder, '*']);
        $rows = $st->fetchAll();
    } catch (Throwable $e) {
        return null;
    }
    // сначала ключи именно этой папки
    usort($rows, static fn(array $a, array $b): int => ((int)((string)$a['folder'] === $folder)) <=> ((int)((string)$b['folder'] === $folder)));
    foreach ($rows as $r) {
        if (guard_domain_match((string)$r['domain'], $host)) return $r;
    }
    return null;
}

/* =====================================================================
   ДЕМО (guard_demos)
   ===================================================================== */

function guard_demo_row(string $folder): ?array
{
    guard_schema();
    try {
        $st = db()->prepare('SELECT * FROM guard_demos WHERE folder = ? LIMIT 1');
        $st->execute([$folder]);
        $r = $st->fetch();
        return $r ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

function guard_demo_save(string $folder, array $d): void
{
    guard_schema();
    $row = guard_demo_row($folder);
    $now = date('Y-m-d H:i:s');
    if ($row) {
        $sets = []; $vals = [];
        foreach (['title', 'key_id', 'source', 'protected_at', 'size'] as $c) {
            if (array_key_exists($c, $d)) { $sets[] = "$c = ?"; $vals[] = $d[$c]; }
        }
        $sets[] = 'updated_at = ?'; $vals[] = $now;
        $vals[] = (int)$row['id'];
        db()->prepare('UPDATE guard_demos SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($vals);
    } else {
        db()->prepare('INSERT INTO guard_demos (folder, title, key_id, source, protected_at, updated_at, size) VALUES (?,?,?,?,?,?,?)')
            ->execute([
                $folder,
                (string)($d['title'] ?? ''),
                (string)($d['key_id'] ?? ''),
                $d['source'] ?? null,
                (string)($d['protected_at'] ?? ''),
                $now,
                (int)($d['size'] ?? 0),
            ]);
    }
}

/** @return array<string,array<string,mixed>> folder => строка guard_demos */
function guard_demo_rows(): array
{
    guard_schema();
    $out = [];
    try {
        foreach (db()->query('SELECT * FROM guard_demos')->fetchAll() as $r) $out[(string)$r['folder']] = $r;
    } catch (Throwable $e) {
        error_log('[aura-guard] demos: ' . $e->getMessage());
    }
    return $out;
}

/** @return array<string,array{folder:string,file:string,size:int,mtime:int}> */
function guard_demo_folders(): array
{
    $base = dirname(__DIR__) . '/demo';
    $out  = [];
    foreach (glob($base . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
        $f = basename($dir);
        if ($f === '' || $f[0] === '.') continue;
        $idx = $dir . '/index.html';
        if (!is_file($idx)) continue;
        $out[$f] = ['folder' => $f, 'file' => $idx, 'size' => (int)@filesize($idx), 'mtime' => (int)@filemtime($idx)];
    }
    ksort($out);
    return $out;
}

/** Название/категория демо из каталога (products.demo_url → /demo/<папка>/). */
function guard_meta_for_folder(string $folder): array
{
    $out = ['title' => '', 'category' => ''];
    try {
        $rows = db()->query('SELECT title, category, demo_url FROM products')->fetchAll();
    } catch (Throwable $e) {
        return $out;
    }
    $needle = '/' . strtolower($folder) . '/';
    foreach ($rows as $r) {
        $u = strtolower(trim((string)($r['demo_url'] ?? '')));
        if ($u !== '' && (str_contains($u, $needle) || str_ends_with($u, '/' . strtolower($folder)))) {
            $out['title']   = (string)($r['title'] ?? '');
            $out['category'] = (string)($r['category'] ?? '');
            break;
        }
    }
    return $out;
}

/* =====================================================================
   ОБОЛОЧКА: СБОРКА / РАЗБОР
   ===================================================================== */

function guard_api_url(): string
{
    $base = rtrim((string)(cfg()['site_url'] ?? ''), '/');
    return $base . '/guard-api.php';
}

function guard_extract_lang(string $html): string
{
    if (preg_match('#<html\b[^>]*\blang\s*=\s*["\']([a-zA-Z-]{2,12})["\']#i', $html, $m)) return strtolower($m[1]);
    return 'ru';
}

function guard_extract_title(string $html): string
{
    if (preg_match('#<title\b[^>]*>(.*?)</title>#si', $html, $m)) {
        $t = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        return mb_substr((string)preg_replace('/\s+/u', ' ', $t), 0, 200);
    }
    return '';
}

function guard_extract_desc(string $html): string
{
    if (preg_match_all('#<meta\b[^>]*>#i', $html, $mm)) {
        foreach ($mm[0] as $tag) {
            if (!preg_match('#\bname\s*=\s*["\']description["\']#i', $tag)) continue;
            if (preg_match('#\bcontent\s*=\s*"([^"]*)"#i', $tag, $c) || preg_match("#\\bcontent\\s*=\\s*'([^']*)'#i", $tag, $c)) {
                return mb_substr(trim(html_entity_decode($c[1], ENT_QUOTES | ENT_HTML5, 'UTF-8')), 0, 300);
            }
        }
    }
    return '';
}

/** Защищённая оболочка? */
function guard_is_shell(string $html): bool
{
    return str_contains($html, 'id="aura-vault"') && str_contains($html, 'id="aura-guard"');
}

/** @return array{token:string,vault:string} */
function guard_shell_parse(string $shell): array
{
    $out = ['token' => '', 'vault' => ''];
    if (preg_match('#<script[^>]*id="aura-guard"[^>]*>(.*?)</script>#s', $shell, $m)) {
        $cfg = json_decode(trim($m[1]), true);
        if (is_array($cfg) && isset($cfg['t'])) $out['token'] = (string)$cfg['t'];
    }
    if (preg_match('#<script[^>]*id="aura-vault"[^>]*>(.*?)</script>#s', $shell, $m)) {
        $out['vault'] = trim($m[1]);
    }
    return $out;
}

/** Исходный (незащищённый) HTML: из оболочки (расшифровка) или как есть. */
function guard_extract_plain(string $html): ?string
{
    if (!guard_is_shell($html)) return $html;
    $p = guard_shell_parse($html);
    if ($p['token'] === '' || $p['vault'] === '') return null;
    return guard_decrypt($p['vault'], $p['token']);
}

function guard_stub_css(): string
{
    return 'html.aura-boot #aura-lock{visibility:hidden}'
        . '*,*::before,*::after{box-sizing:border-box}'
        . 'html,body{margin:0;padding:0}'
        . '#aura-lock{position:fixed;inset:0;z-index:2147483600;display:flex;align-items:center;justify-content:center;padding:22px;overflow:auto;'
        . 'background:#07070e;color:#f2f2f8;font:16px/1.6 system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;'
        . 'background-image:radial-gradient(620px 440px at 12% 0%,rgba(139,92,246,.2),transparent 62%),radial-gradient(620px 440px at 92% 100%,rgba(34,211,238,.14),transparent 62%)}'
        . '.a-lock-card{position:relative;width:min(520px,100%);padding:42px 36px 26px;border-radius:24px;text-align:center;'
        . 'background:rgba(18,18,30,.88);border:1px solid rgba(255,255,255,.1);border-top:3px solid #8b5cf6;box-shadow:0 34px 90px -30px rgba(0,0,0,.85)}'
        . '.a-lock-ico{width:64px;height:64px;margin:0 auto 18px;border-radius:20px;display:flex;align-items:center;justify-content:center;'
        . 'background:linear-gradient(135deg,rgba(139,92,246,.25),rgba(34,211,238,.18));border:1px solid rgba(139,92,246,.4);color:#c4b5fd}'
        . '.a-lock-ico svg{width:30px;height:30px;display:block}'
        . '.a-lock-kicker{display:inline-block;font-size:11px;font-weight:800;letter-spacing:.22em;text-transform:uppercase;color:#a78bfa}'
        . '#aura-lock h1{margin:8px 0 12px;font-size:clamp(22px,4.6vw,30px);line-height:1.15;font-weight:800;color:#fff}'
        . '#aura-lock p{margin:0;font-size:14.5px;line-height:1.65;color:#a6a6bd}'
        . '#aura-lock p b{color:#e8e8f7}'
        . '#aura-lock .a-lock-cta{margin-top:18px;font-weight:700;color:#f2f2f8}'
        . '.a-lock-btns{display:flex;flex-wrap:wrap;gap:10px;justify-content:center;margin:12px 0 2px}'
        . '.a-lock-btns a{display:inline-flex;align-items:center;padding:11px 20px;border-radius:999px;font-size:13.5px;font-weight:700;text-decoration:none;'
        . 'background:linear-gradient(92deg,#8b5cf6,#22d3ee);color:#fff;transition:filter .2s}'
        . '.a-lock-btns a.sec{background:transparent;border:1px solid rgba(255,255,255,.16);color:#e8e8f7}'
        . '.a-lock-btns a:hover{filter:brightness(1.12)}'
        . '.a-lock-foot{display:flex;flex-wrap:wrap;justify-content:space-between;gap:8px;margin-top:22px;padding-top:14px;border-top:1px dashed rgba(255,255,255,.14);font-size:12px;color:#7d7d95}'
        . '.a-lock-foot b{color:#c4b5fd;font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace}'
        . '.a-lock-foot a{color:#a78bfa;text-decoration:none;font-weight:600}'
        . '.a-lock-foot a:hover{text-decoration:underline}';
}

function guard_stub_html(): string
{
    $brand = (string)(cfg()['brand'] ?? 'aura•sites');
    $site  = rtrim((string)(cfg()['site_url'] ?? ''), '/');
    $siteHost = (string)preg_replace('#^https?://#i', '', $site);

    $tg = function_exists('tg_url') ? tg_url() : '';
    $vk = function_exists('vk_url') ? vk_url() : '';
    $em = function_exists('seller_email') ? seller_email() : '';

    $btns = '';
    if ($tg !== '') $btns .= '<a href="' . e($tg) . '" target="_blank" rel="noopener">Написать в Telegram</a>';
    if ($vk !== '') $btns .= '<a class="sec" href="' . e($vk) . '" target="_blank" rel="noopener">Написать во ВКонтакте</a>';
    if ($em !== '') $btns .= '<a class="sec" href="mailto:' . e($em) . '">' . e($em) . '</a>';

    $lock = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . '<rect x="4" y="10.5" width="16" height="10.5" rx="2.5"/><path d="M8 10.5V7a4 4 0 0 1 8 0v3.5"/><path d="M12 14.6v2.6"/></svg>';

    $foot = '<span>Код ошибки: <b id="aura-lock-code">—</b></span>';
    if ($site !== '') $foot .= '<a href="' . e($site) . '" target="_blank" rel="noopener">' . e($siteHost) . ' ↗</a>';

    return '<div id="aura-lock" role="alertdialog" aria-live="assertive" aria-label="Сайт заблокирован">'
        . '<div class="a-lock-card">'
        . '<div class="a-lock-ico">' . $lock . '</div>'
        . '<span class="a-lock-kicker">' . e($brand) . ' · защита демо</span>'
        . '<h1>Сайт заблокирован</h1>'
        . '<p>Были нарушены правила сервиса и условия договора с компанией <b>' . e($brand) . '</b>, в связи с этим действующий сайт был заблокирован.</p>'
        . '<p class="a-lock-cta">Свяжитесь с разработчиком:</p>'
        . '<div class="a-lock-btns">' . $btns . '</div>'
        . '<div class="a-lock-foot">' . $foot . '</div>'
        . '</div></div>';
}

/**
 * Сборка защищённой страницы: заголовок/описание остаются для SEO,
 * тело шифруется, ключ и проверяющий скрипт встраиваются внутрь.
 */
function guard_shell_build(string $html, string $token): string
{
    $jsFile = dirname(__DIR__) . '/assets/js/aura-guard.min.js';
    $js = (string)@file_get_contents($jsFile);
    if ($js === '' || stripos($js, '</script') !== false) return '';

    $id = guard_identity();
    $vault = guard_encrypt($html, $token);
    $cfgJson = json_encode([
        'v'   => 1,
        't'   => $token,
        'pk'  => $id['pk'],
        'api' => guard_api_url(),
        'br'  => (string)(cfg()['brand'] ?? 'aura•sites'),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($cfgJson === false) return '';

    $title = guard_extract_title($html);
    $desc  = guard_extract_desc($html);
    $lang  = guard_extract_lang($html);

    $out  = "<!DOCTYPE html>\n<html lang=\"" . e($lang) . "\">\n<head>\n<meta charset=\"utf-8\">\n";
    $out .= "<meta name=\"viewport\" content=\"width=device-width, initial-scale=1\">\n";
    $out .= '<title>' . e($title !== '' ? $title : 'Демо-сайт') . "</title>\n";
    if ($desc !== '') $out .= '<meta name="description" content="' . e($desc) . "\">\n";
    $out .= "<meta name=\"generator\" content=\"aura-guard v1\">\n";
    $out .= '<style id="aura-lock-css">' . guard_stub_css() . "</style>\n";
    $out .= '<script id="aura-vault" type="application/octet-stream">' . $vault . "</script>\n";
    $out .= '<script id="aura-guard" type="application/json">' . $cfgJson . "</script>\n";
    $out .= '<script>' . $js . "</script>\n";
    $out .= "</head>\n<body>\n" . guard_stub_html() . "\n"
          . '<noscript><div style="position:fixed;inset:0;background:#07070e;color:#f2f2f8;display:flex;align-items:center;justify-content:center;padding:24px;text-align:center;font:16px/1.6 system-ui,sans-serif">'
          . 'Сайт заблокирован: для просмотра включите JavaScript и обновите страницу.</div></noscript>'
          . "\n</body>\n</html>\n";
    return $out;
}

/* =====================================================================
   ЗАПИСЬ ФАЙЛА
   ===================================================================== */

function guard_file_put(string $file, string $content): bool
{
    $dir = dirname($file);
    if (!is_dir($dir) || !is_writable($dir)) {
        return false;
    }
    $tmp = $dir . '/.' . basename($file) . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (@file_put_contents($tmp, $content) !== false) {
        @chmod($tmp, 0644);
        if (@rename($tmp, $file)) return true;
        @unlink($tmp);
    }
    return @file_put_contents($file, $content) !== false;
}

/* =====================================================================
   ЗАЩИТА / СНЯТИЕ ЗАЩИТЫ ДЕМО
   ===================================================================== */

/**
 * Защитить (или перезащитить) демо-папку.
 * @return array{0:bool,1:string} [успех, сообщение]
 */
function guard_protect(string $folder, string $keyPublicId = ''): array
{
    guard_schema();
    $folder = guard_clean_folder($folder);
    $fs = guard_demo_folders();
    if ($folder === '*' || !isset($fs[$folder])) {
        return [false, 'Демо «' . $folder . '» не найдено в папке /demo/.'];
    }
    $file = $fs[$folder]['file'];
    $raw  = (string)@file_get_contents($file);
    $row  = guard_demo_row($folder);

    $html = '';
    if (guard_is_shell($raw)) {
        $html = (string)($row['source'] ?? '');
        if ($html === '') $html = (string)(guard_extract_plain($raw) ?? '');
    } else {
        $html = $raw;
    }
    if (trim($html) === '') {
        return [false, 'Не удалось прочитать исходник демо «' . $folder . '».'];
    }

    // 1. ключ: явно указанный → привязанный к демо → подходящий папке → новый
    $key = null;
    if ($keyPublicId !== '') $key = guard_key_by_public_id($keyPublicId);
    if (!$key && $row && (string)$row['key_id'] !== '') $key = guard_key_by_public_id((string)$row['key_id']);
    if (!$key) $key = guard_key_for_folder($folder);

    if (!$key || (int)$key['status'] !== 1) {
        $meta  = guard_meta_for_folder($folder);
        $title = $meta['title'] !== '' ? $meta['title'] : (guard_extract_title($html) ?: $folder);
        $key = guard_key_issue([
            'domain'   => guard_site_host(),
            'folder'   => $folder,
            'category' => $meta['category'],
            'title'    => $title,
        ]);
    }
    if (!$key) return [false, 'Не удалось выпустить ключ для демо «' . $folder . '».'];

    // 2. проверяем, что ключ действительно действует на нашем домене
    if (!guard_domain_match((string)$key['domain'], guard_site_host())) {
        return [false, 'Ключ ' . $key['key_id'] . ' выдан для домена ' . $key['domain'] . ' — он не подойдёт для ' . guard_site_host() . '. Выпустите ключ для своего домена.'];
    }
    if (!guard_folder_match((string)$key['folder'], $folder)) {
        return [false, 'Ключ ' . $key['key_id'] . ' выдан для папки «' . $key['folder'] . '» — для «' . $folder . '» нужен свой ключ.'];
    }

    try {
        $shell = guard_shell_build($html, (string)$key['token']);
    } catch (Throwable $e) {
        error_log('[aura-guard] build ' . $folder . ': ' . $e->getMessage());
        return [false, 'Ошибка сборки защиты: ' . $e->getMessage()];
    }
    if ($shell === '') return [false, 'Не удалось собрать защищённую страницу для «' . $folder . '».'];

    if (!guard_file_put($file, $shell)) {
        return [false, 'Нет прав на запись файла ' . $file . ' — проверьте права на папку /demo/' . $folder . '/.'];
    }
    guard_demo_save($folder, [
        'title'        => guard_extract_title($html) ?: $folder,
        'key_id'       => (string)$key['key_id'],
        'source'       => $html,
        'protected_at' => date('Y-m-d H:i:s'),
        'size'         => strlen($shell),
    ]);
    return [true, 'Демо «' . $folder . '» защищено · ключ ' . $key['key_id'] . ' · домен ' . $key['domain']];
}

/** Снять защиту: вернуть демо исходный (незашифрованный) вид. */
function guard_unprotect(string $folder): array
{
    guard_schema();
    $folder = guard_clean_folder($folder);
    $fs = guard_demo_folders();
    if ($folder === '*' || !isset($fs[$folder])) return [false, 'Демо «' . $folder . '» не найдено.'];
    $file = $fs[$folder]['file'];
    $raw  = (string)@file_get_contents($file);
    if (!guard_is_shell($raw)) return [true, 'Демо «' . $folder . '» и так без защиты.'];

    $row  = guard_demo_row($folder);
    $html = (string)($row['source'] ?? '');
    if ($html === '') $html = (string)(guard_extract_plain($raw) ?? '');
    if ($html === '') return [false, 'Не удалось расшифровать исходник демо «' . $folder . '».'];

    if (!guard_file_put($file, $html)) return [false, 'Нет прав на запись файла ' . $file . '.'];
    guard_demo_save($folder, ['key_id' => '', 'protected_at' => '', 'size' => strlen($html)]);
    return [true, 'Защита снята — демо «' . $folder . '» снова обычная статическая страница.'];
}

/**
 * Защитить все демо: незащищённые — защищаем, у защищённых обновляем
 * оболочку (перешифровываем исходник текущим ключом).
 * @return array{ok:int,fail:array<int,array{0:string,1:string}>}
 */
function guard_protect_all(): array
{
    $ok = 0; $fail = [];
    foreach (array_keys(guard_demo_folders()) as $folder) {
        $r = guard_protect($folder);
        if ($r[0]) $ok++; else $fail[] = [$folder, $r[1]];
    }
    return ['ok' => $ok, 'fail' => $fail];
}

/** Режим «первого запуска»: ключей ещё нет, демо не защищены. */
function guard_boot_needed(): bool
{
    guard_schema();
    if (setting('guard_boot_done', '0') === '1') return false;
    $keys = guard_keys_all();
    $demos = guard_demo_folders();
    if (!$demos) return false;
    if ($keys) return false;
    foreach ($demos as $f) {
        $raw = (string)@file_get_contents($f['file']);
        if (guard_is_shell($raw)) return false;
    }
    return true;
}
