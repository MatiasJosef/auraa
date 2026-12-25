<?php
declare(strict_types=1);

/**
 * ============================================================
 *  aura•sites — выдача готовых сайтов из /dist
 * ============================================================
 *  В /dist лежат чистые исходники (html + css + js + img + fonts)
 *  и zip-архивы. Прямой доступ к папке закрыт .htaccess.
 *  Клиент получает архив только по одноразовому ключу:
 *      /dist/<slug>-<key>  →  download.php
 *
 *  Ключ можно выпустить в админке («Выдача сайтов»), прикрепить
 *  к покупке в аккаунте клиента или выдать материалом в чате.
 * ============================================================
 */

require_once __DIR__ . '/helpers.php';

/* =====================================================================
   1. СХЕМА
   ===================================================================== */

function dist_schema(): void
{
    static $done = false;
    if ($done || !is_installed()) {
        return;
    }
    $done = true;
    if (setting('dist_schema_v1', '0') === '1') {
        return;
    }

    $sqlite = db_driver() === 'sqlite';
    $pk  = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY';
    $opt = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

    db()->exec("CREATE TABLE IF NOT EXISTS dist_keys (
        id $pk,
        key_code VARCHAR(64) NOT NULL DEFAULT '',
        slug VARCHAR(190) NOT NULL DEFAULT '',
        title VARCHAR(190) NOT NULL DEFAULT '',
        user_id INT NOT NULL DEFAULT 0,
        purchase_id INT NOT NULL DEFAULT 0,
        order_id INT NOT NULL DEFAULT 0,
        thread_id INT NOT NULL DEFAULT 0,
        note VARCHAR(500) NOT NULL DEFAULT '',
        max_uses INT NOT NULL DEFAULT 1,
        uses INT NOT NULL DEFAULT 0,
        expires_at VARCHAR(19) NOT NULL DEFAULT '',
        revoked INT NOT NULL DEFAULT 0,
        created_by VARCHAR(160) NOT NULL DEFAULT '',
        created_at VARCHAR(19) NOT NULL DEFAULT '',
        first_used_at VARCHAR(19) NOT NULL DEFAULT '',
        last_used_at VARCHAR(19) NOT NULL DEFAULT '',
        last_ip VARCHAR(45) NOT NULL DEFAULT '',
        last_ua VARCHAR(255) NOT NULL DEFAULT ''
    )$opt");

    db()->exec("CREATE TABLE IF NOT EXISTS dist_downloads (
        id $pk,
        key_id INT NOT NULL DEFAULT 0,
        slug VARCHAR(190) NOT NULL DEFAULT '',
        ip VARCHAR(45) NOT NULL DEFAULT '',
        ua VARCHAR(255) NOT NULL DEFAULT '',
        created_at VARCHAR(19) NOT NULL DEFAULT ''
    )$opt");

    foreach ([
        'CREATE UNIQUE INDEX idx_dist_keys_code ON dist_keys (key_code)',
        'CREATE INDEX idx_dist_keys_slug ON dist_keys (slug)',
        'CREATE INDEX idx_dist_keys_user ON dist_keys (user_id)',
        'CREATE INDEX idx_dist_keys_thread ON dist_keys (thread_id)',
        'CREATE INDEX idx_dist_dl_key ON dist_downloads (key_id)',
    ] as $sql) {
        try { db()->exec($sql); } catch (Throwable $e) { /* индекс уже есть */ }
    }

    set_setting('dist_schema_v1', '1');
}

/* =====================================================================
   2. ПАКЕТЫ В /dist
   ===================================================================== */

function dist_root(): string
{
    return dirname(__DIR__) . '/dist';
}

/** @return array<string,array<string,mixed>> пакеты, отсортированные по названию */
function dist_packages(bool $fresh = false): array
{
    static $cache = null;
    if ($cache !== null && !$fresh) {
        return $cache;
    }
    $out = [];
    $root = dist_root();
    foreach (glob($root . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
        $slug = basename($dir);
        if ($slug === '' || $slug[0] === '.' || $slug === 'assets') {
            continue;
        }
        if (!preg_match('/^[a-z0-9][a-z0-9-]{0,80}$/', $slug) || !is_file($dir . '/index.html')) {
            continue;
        }
        $title = dist_extract_title($dir . '/index.html');
        $zip   = $root . '/' . $slug . '.zip';
        $files = dist_count_files($dir);
        $out[$slug] = [
            'slug'     => $slug,
            'title'    => $title !== '' ? $title : $slug,
            'dir'      => $dir,
            'zip'      => $zip,
            'zip_ok'   => is_file($zip),
            'zip_size' => is_file($zip) ? (int)filesize($zip) : 0,
            'files'    => $files,
            'bytes'    => dist_dir_size($dir),
            'mtime'    => (int)@filemtime($dir . '/index.html'),
        ];
    }
    uasort($out, static fn($a, $b) => strcasecmp((string)$a['title'], (string)$b['title']));
    $cache = $out;
    return $out;
}

function dist_package(string $slug): ?array
{
    $slug = strtolower(trim($slug));
    if ($slug === '' || !preg_match('/^[a-z0-9][a-z0-9-]{0,80}$/', $slug)) {
        return null;
    }
    $packages = dist_packages();
    return $packages[$slug] ?? null;
}

function dist_extract_title(string $file): string
{
    $html = @file_get_contents($file, false, null, 0, 8192);
    if (!is_string($html) || $html === '') {
        return '';
    }
    if (!preg_match('#<title[^>]*>(.*?)</title>#is', $html, $m)) {
        return '';
    }
    $title = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES, 'UTF-8'));
    $parts = preg_split('/\s+[—–]\s+/u', $title, 2);
    if (is_array($parts) && trim($parts[0]) !== '') {
        $title = trim($parts[0]);
    }
    return mb_substr($title, 0, 190);
}

function dist_count_files(string $dir): int
{
    $n = 0;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if ($f->isFile()) {
            $n++;
        }
    }
    return $n;
}

function dist_dir_size(string $dir): int
{
    $sum = 0;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if ($f->isFile()) {
            $sum += (int)$f->getSize();
        }
    }
    return $sum;
}

function dist_format_size(int $bytes): string
{
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 1, ',', ' ') . ' МБ';
    }
    if ($bytes >= 1024) {
        return number_format($bytes / 1024, 0, '', ' ') . ' КБ';
    }
    return $bytes . ' Б';
}

/** zip отсутствует или старше исходников */
function dist_zip_is_fresh(array $pkg): bool
{
    clearstatcache(true, (string)$pkg['zip']);
    if (!is_file((string)$pkg['zip'])) {
        return false;
    }
    $zipTime = (int)@filemtime((string)$pkg['zip']);
    if ($zipTime <= 0) {
        return false;
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator((string)$pkg['dir'], FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if ($f->isFile() && $f->getMTime() > $zipTime + 1) {
            return false;
        }
    }
    return true;
}

/**
 * Пересобрать архив сайта (index.html лежит в корне архива).
 * @return array{ok:bool,msg:string,size:int}
 */
function dist_rebuild_zip(string $slug): array
{
    $pkg = dist_package($slug);
    if (!$pkg) {
        return ['ok' => false, 'msg' => 'Сайт не найден в /dist.', 'size' => 0];
    }
    if (!class_exists('ZipArchive')) {
        return ['ok' => false, 'msg' => 'На хостинге не включено расширение PHP ZipArchive — архив нужно собрать вручную.', 'size' => 0];
    }
    $zipPath = (string)$pkg['zip'];
    $tmp = $zipPath . '.tmp-' . bin2hex(random_bytes(4));
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        return ['ok' => false, 'msg' => 'Не удалось создать архив: проверьте права на папку /dist.', 'size' => 0];
    }
    $files = 0;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator((string)$pkg['dir'], FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if (!$f->isFile()) {
            continue;
        }
        $name = $f->getFilename();
        if ($name === '' || $name[0] === '.' || in_array($name, ['desktop.ini', 'Thumbs.db'], true)) {
            continue;
        }
        $full = $f->getPathname();
        $local = ltrim(str_replace('\\', '/', substr($full, strlen((string)$pkg['dir']))), '/');
        $zip->addFile($full, $local);
        $files++;
    }
    $zip->close();
    if ($files === 0 || !is_file($tmp)) {
        @unlink($tmp);
        return ['ok' => false, 'msg' => 'В папке сайта нет файлов для архива.', 'size' => 0];
    }
    if (!@rename($tmp, $zipPath)) {
        @unlink($tmp);
        return ['ok' => false, 'msg' => 'Не удалось заменить архив: проверьте права на файл ' . basename($zipPath) . '.', 'size' => 0];
    }
    clearstatcache(true, $zipPath);
    return ['ok' => true, 'msg' => 'Архив обновлён: ' . $files . ' файлов.', 'size' => (int)filesize($zipPath)];
}

/**
 * Гарантировать актуальный zip перед скачиванием.
 * Если пересобрать не удалось (нет прав / нет ZipArchive), но готовый архив
 * уже лежит в /dist — отдаём его: клиент не должен пострадать из-за хостинга.
 */
function dist_ensure_zip(array $pkg): array
{
    $zipPath = (string)$pkg['zip'];
    $exists  = is_file($zipPath);
    if ($exists && dist_zip_is_fresh($pkg)) {
        return ['ok' => true, 'msg' => '', 'size' => (int)filesize($zipPath)];
    }
    $r = dist_rebuild_zip((string)$pkg['slug']);
    if ($r['ok']) {
        return $r;
    }
    if ($exists) {
        return ['ok' => true, 'msg' => '', 'size' => (int)filesize($zipPath)];
    }
    return $r;
}

/* =====================================================================
   3. ОДНОРАЗОВЫЕ КЛЮЧИ
   ===================================================================== */

function dist_key_code(): string
{
    $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789'; // без i, l, o, 0, 1
    $max = strlen($alphabet) - 1;
    $code = '';
    for ($i = 0; $i < 12; $i++) {
        $code .= $alphabet[random_int(0, $max)];
    }
    return $code;
}

/** Нормализовать ключ из URL/формы. */
function dist_key_normalize(string $code): string
{
    $code = strtolower(trim($code));
    $code = preg_replace('/[^a-z0-9]/', '', $code) ?? '';
    return strlen($code) > 40 ? substr($code, 0, 40) : $code;
}

/**
 * Выпустить ключ.
 * @param array{slug:string,user_id?:int,purchase_id?:int,order_id?:int,thread_id?:int,note?:string,max_uses?:int,days?:int,created_by?:string} $o
 * @return array<string,mixed>|null
 */
function dist_key_create(array $o): ?array
{
    dist_schema();
    $pkg = dist_package((string)($o['slug'] ?? ''));
    if (!$pkg) {
        return null;
    }
    $maxUses = max(1, min(50, (int)($o['max_uses'] ?? 1)));
    $days    = max(0, min(3650, (int)($o['days'] ?? 30)));
    $expires = $days > 0 ? date('Y-m-d H:i:s', time() + $days * 86400) : '';
    $note    = mb_substr(trim((string)($o['note'] ?? '')), 0, 500);

    $code = '';
    for ($try = 0; $try < 8; $try++) {
        $candidate = dist_key_code();
        $st = db()->prepare('SELECT id FROM dist_keys WHERE key_code = ? LIMIT 1');
        $st->execute([$candidate]);
        if (!$st->fetch()) {
            $code = $candidate;
            break;
        }
    }
    if ($code === '') {
        return null;
    }

    db()->prepare('INSERT INTO dist_keys
        (key_code, slug, title, user_id, purchase_id, order_id, thread_id, note, max_uses, uses, expires_at, revoked, created_by, created_at)
        VALUES (?,?,?,?,?,?,?,?,?,0,?,0,?,?)')
        ->execute([
            $code,
            (string)$pkg['slug'],
            (string)$pkg['title'],
            max(0, (int)($o['user_id'] ?? 0)),
            max(0, (int)($o['purchase_id'] ?? 0)),
            max(0, (int)($o['order_id'] ?? 0)),
            max(0, (int)($o['thread_id'] ?? 0)),
            $note,
            $maxUses,
            $expires,
            mb_substr(trim((string)($o['created_by'] ?? '')), 0, 160),
            date('Y-m-d H:i:s'),
        ]);

    return dist_key_find($code);
}

function dist_key_find(string $code): ?array
{
    dist_schema();
    $code = dist_key_normalize($code);
    if ($code === '' || strlen($code) < 6) {
        return null;
    }
    $st = db()->prepare('SELECT * FROM dist_keys WHERE key_code = ? LIMIT 1');
    $st->execute([$code]);
    $row = $st->fetch();
    return $row ?: null;
}

/** @return array{ok:bool,reason:string,label:string} */
function dist_key_state(?array $row): array
{
    if (!$row) {
        return ['ok' => false, 'reason' => 'notfound', 'label' => 'Ключ не найден'];
    }
    if ((int)$row['revoked'] === 1) {
        return ['ok' => false, 'reason' => 'revoked', 'label' => 'Ключ отозван'];
    }
    if ((string)$row['expires_at'] !== '' && date('Y-m-d H:i:s') > (string)$row['expires_at']) {
        return ['ok' => false, 'reason' => 'expired', 'label' => 'Срок действия истёк'];
    }
    if ((int)$row['uses'] >= (int)$row['max_uses']) {
        return ['ok' => false, 'reason' => 'used', 'label' => 'Ключ уже использован'];
    }
    return ['ok' => true, 'reason' => '', 'label' => 'Ключ активен'];
}

function dist_key_link(array $row): string
{
    return rtrim((string)cfg()['site_url'], '/') . '/dist/' . rawurlencode((string)$row['slug']) . '-' . (string)$row['key_code'];
}

/**
 * Погасить одно скачивание. Архив проверяется ДО списания ключа.
 * @return array{ok:bool,reason:string,row:?array,pkg:?array,zip:?string,size:int,msg:string}
 */
function dist_key_redeem(string $code, string $ip = '', string $ua = ''): array
{
    $row = dist_key_find($code);
    $state = dist_key_state($row);
    if (!$row || !$state['ok']) {
        return ['ok' => false, 'reason' => $state['reason'], 'row' => $row, 'pkg' => null, 'zip' => null, 'size' => 0, 'msg' => $state['label']];
    }
    $pkg = dist_package((string)$row['slug']);
    if (!$pkg) {
        return ['ok' => false, 'reason' => 'nopackage', 'row' => $row, 'pkg' => null, 'zip' => null, 'size' => 0, 'msg' => 'Файлы сайта не найдены.'];
    }
    $zip = dist_ensure_zip($pkg);
    if (!$zip['ok']) {
        return ['ok' => false, 'reason' => 'nozip', 'row' => $row, 'pkg' => $pkg, 'zip' => null, 'size' => 0, 'msg' => $zip['msg']];
    }

    $st = db()->prepare('UPDATE dist_keys SET uses = uses + 1, first_used_at = CASE WHEN first_used_at = ? THEN ? ELSE first_used_at END, last_used_at = ?, last_ip = ?, last_ua = ? WHERE id = ? AND revoked = 0 AND uses < max_uses');
    $now = date('Y-m-d H:i:s');
    $st->execute(['', $now, $now, mb_substr($ip, 0, 45), mb_substr($ua, 0, 255), (int)$row['id']]);
    if ($st->rowCount() < 1) {
        return ['ok' => false, 'reason' => 'used', 'row' => dist_key_find($code), 'pkg' => $pkg, 'zip' => null, 'size' => 0, 'msg' => 'Ключ уже использован.'];
    }

    db()->prepare('INSERT INTO dist_downloads (key_id, slug, ip, ua, created_at) VALUES (?,?,?,?,?)')
        ->execute([(int)$row['id'], (string)$row['slug'], mb_substr($ip, 0, 45), mb_substr($ua, 0, 255), $now]);

    return [
        'ok'    => true,
        'reason'=> '',
        'row'   => dist_key_find($code),
        'pkg'   => $pkg,
        'zip'   => (string)$pkg['zip'],
        'size'  => (int)filesize((string)$pkg['zip']),
        'msg'   => 'Ключ принят.',
    ];
}

function dist_key_revoke(int $id): void
{
    dist_schema();
    db()->prepare('UPDATE dist_keys SET revoked = 1 WHERE id = ?')->execute([$id]);
}

function dist_key_delete(int $id): void
{
    dist_schema();
    db()->prepare('DELETE FROM dist_downloads WHERE key_id = ?')->execute([$id]);
    db()->prepare('DELETE FROM dist_keys WHERE id = ?')->execute([$id]);
}

/** @return array<int,array> */
function dist_keys_all(int $limit = 300, string $q = ''): array
{
    dist_schema();
    $limit = max(1, min(1000, $limit));
    $q = trim($q);
    if ($q !== '') {
        $st = db()->prepare('SELECT * FROM dist_keys WHERE key_code LIKE ? OR title LIKE ? OR note LIKE ? ORDER BY id DESC LIMIT ' . $limit);
        $like = '%' . $q . '%';
        $st->execute([$like, $like, $like]);
        return $st->fetchAll();
    }
    return db()->query('SELECT * FROM dist_keys ORDER BY id DESC LIMIT ' . $limit)->fetchAll();
}

function dist_keys_for_thread(int $threadId): array
{
    dist_schema();
    if ($threadId <= 0) {
        return [];
    }
    $st = db()->prepare('SELECT * FROM dist_keys WHERE thread_id = ? ORDER BY id DESC');
    $st->execute([$threadId]);
    return $st->fetchAll();
}

function dist_keys_for_purchase(int $purchaseId): array
{
    dist_schema();
    if ($purchaseId <= 0) {
        return [];
    }
    $st = db()->prepare('SELECT * FROM dist_keys WHERE purchase_id = ? ORDER BY id DESC');
    $st->execute([$purchaseId]);
    return $st->fetchAll();
}

function dist_stats(): array
{
    dist_schema();
    return [
        'packages'  => count(dist_packages()),
        'keys'      => (int)db()->query('SELECT COUNT(*) FROM dist_keys')->fetchColumn(),
        'active'    => (int)db()->query('SELECT COUNT(*) FROM dist_keys WHERE revoked = 0 AND uses < max_uses')->fetchColumn(),
        'downloads' => (int)db()->query('SELECT COUNT(*) FROM dist_downloads')->fetchColumn(),
    ];
}

/**
 * Универсальная выдача: ключ + готовая ссылка.
 * @return array{ok:bool,row:?array,link:string,error:string}
 */
function dist_issue(array $o): array
{
    $row = dist_key_create($o);
    if (!$row) {
        return ['ok' => false, 'row' => null, 'link' => '', 'error' => 'Не удалось выпустить ключ: проверьте сайт и права на /dist.'];
    }
    return ['ok' => true, 'row' => $row, 'link' => dist_key_link($row), 'error' => ''];
}

/** Слаг пакета по товару каталога (/demo/<slug>/ или совпадение slug). */
function dist_slug_from_product(array $p): string
{
    $demo = trim((string)($p['demo_url'] ?? ''));
    if ($demo !== '' && preg_match('#/demo/([a-z0-9-]+)/?#i', $demo, $m)) {
        $slug = strtolower($m[1]);
        if (dist_package($slug)) {
            return $slug;
        }
    }
    $slug = strtolower(trim((string)($p['slug'] ?? '')));
    if ($slug !== '' && dist_package($slug)) {
        return $slug;
    }
    return '';
}

function dist_default_install_note(): string
{
    return "1. Распакуйте архив.\n"
        . "2. Загрузите файлы в корневую папку сайта (обычно public_html) по FTP или через файловый менеджер хостинга.\n"
        . "3. Откройте домен в браузере — сайт готов.\n"
        . "4. Замените контакты, тексты и фото на свои. Главная страница — index.html.";
}

/** Статус для бейджа в админке. @return array{label:string,class:string} */
function dist_status_view(array $row): array
{
    $state = dist_key_state($row);
    if ($state['ok']) {
        return ['label' => 'активен', 'class' => 'on'];
    }
    return match ($state['reason']) {
        'used'    => ['label' => 'использован', 'class' => 'off'],
        'expired' => ['label' => 'истёк', 'class' => 'warn'],
        'revoked' => ['label' => 'отозван', 'class' => 'off'],
        default   => ['label' => $state['label'], 'class' => 'off'],
    };
}
