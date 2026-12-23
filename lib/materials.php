<?php
declare(strict_types=1);

/**
 * ============================================================
 *  aura•sites — библиотека материалов для клиентов
 * ============================================================
 *  Материал = ZIP-архив с готовым сайтом или кодом для клиента.
 *  Хранится в /data/materials (закрыто от прямого доступа).
 *
 *  Выдача (issue) = ссылка вида /dist/<slug>-<key> + одноразовый код.
 *  Клиент открывает ссылку, вводит код из чата и скачивает архив.
 *  Код гасится после первого успешного скачивания.
 * ============================================================
 */

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/account.php';

/* =====================================================================
   1. СХЕМА
   ===================================================================== */

function mat_schema(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    if (setting('mat_schema_v1', '0') === '1') {
        return;
    }

    $sqlite = db_driver() === 'sqlite';
    $pk  = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY';
    $opt = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

    db()->exec("CREATE TABLE IF NOT EXISTS materials (
        id $pk,
        slug VARCHAR(80) NOT NULL DEFAULT '',
        title VARCHAR(190) NOT NULL DEFAULT '',
        note TEXT,
        file VARCHAR(300) NOT NULL DEFAULT '',
        size INT NOT NULL DEFAULT 0,
        downloads INT NOT NULL DEFAULT 0,
        active INT NOT NULL DEFAULT 1,
        created_at VARCHAR(19) NOT NULL DEFAULT ''
    )$opt");

    db()->exec("CREATE TABLE IF NOT EXISTS material_issues (
        id $pk,
        material_id INT NOT NULL DEFAULT 0,
        user_id INT NOT NULL DEFAULT 0,
        thread_id INT NOT NULL DEFAULT 0,
        url_key VARCHAR(32) NOT NULL DEFAULT '',
        code VARCHAR(16) NOT NULL DEFAULT '',
        status VARCHAR(12) NOT NULL DEFAULT 'active',
        used_at VARCHAR(19) NOT NULL DEFAULT '',
        downloads INT NOT NULL DEFAULT 0,
        note TEXT,
        created_by VARCHAR(160) NOT NULL DEFAULT '',
        created_at VARCHAR(19) NOT NULL DEFAULT ''
    )$opt");

    foreach ([
        'CREATE INDEX idx_mat_slug ON materials (slug)',
        'CREATE INDEX idx_mat_issue_key ON material_issues (url_key)',
        'CREATE INDEX idx_mat_issue_user ON material_issues (user_id)',
        'CREATE INDEX idx_mat_issue_mat ON material_issues (material_id)',
    ] as $sql) {
        try { db()->exec($sql); } catch (Throwable $e) { /* индекс уже есть */ }
    }

    set_setting('mat_schema_v1', '1');
}

/* =====================================================================
   2. ФАЙЛЫ И ПАПКИ
   ===================================================================== */

function mat_dir(): string
{
    return dirname(__DIR__) . '/data/materials';
}

function mat_seed_dir(): string
{
    return dirname(__DIR__) . '/data/seed-materials';
}

function mat_ensure_dir(string $dir): bool
{
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return is_dir($dir);
}

/** Разрешённые расширения архивов. */
function mat_ext_ok(string $name): bool
{
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    return in_array($ext, ['zip', 'rar', '7z', 'gz', 'tar'], true);
}

/** Транслит для человекочитаемого slug. */
function mat_slug(string $title): string
{
    $map = [
        'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e', 'ё' => 'e',
        'ж' => 'zh', 'з' => 'z', 'и' => 'i', 'й' => 'y', 'к' => 'k', 'л' => 'l', 'м' => 'm',
        'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u',
        'ф' => 'f', 'х' => 'h', 'ц' => 'ts', 'ч' => 'ch', 'ш' => 'sh', 'щ' => 'sch',
        'ъ' => '', 'ы' => 'y', 'ь' => '', 'э' => 'e', 'ю' => 'yu', 'я' => 'ya',
    ];
    $s = mb_strtolower(trim($title), 'UTF-8');
    $s = strtr($s, $map);
    $s = preg_replace('/[^a-z0-9]+/', '-', $s);
    $s = trim((string)$s, '-');
    return $s !== '' ? substr($s, 0, 70) : 'material';
}

function mat_slug_unique(string $slug, int $excludeId = 0): string
{
    $slug  = $slug !== '' ? $slug : 'material';
    $base  = $slug;
    $i     = 2;
    while (true) {
        $st = db()->prepare('SELECT id FROM materials WHERE slug = ? AND id <> ? LIMIT 1');
        $st->execute([$slug, $excludeId]);
        if (!$st->fetch()) {
            return $slug;
        }
        $slug = $base . '-' . $i;
        $i++;
        if ($i > 999) {
            return $base . '-' . time();
        }
    }
}

/* =====================================================================
   3. БИБЛИОТЕКА
   ===================================================================== */

/** @return array<int,array> */
function mat_all(bool $onlyActive = true): array
{
    $sql = 'SELECT * FROM materials';
    if ($onlyActive) {
        $sql .= ' WHERE active = 1';
    }
    $sql .= ' ORDER BY id DESC';
    return db()->query($sql)->fetchAll();
}

function mat_find(int $id): ?array
{
    if ($id <= 0) {
        return null;
    }
    $st = db()->prepare('SELECT * FROM materials WHERE id = ? LIMIT 1');
    $st->execute([$id]);
    $row = $st->fetch();
    return $row ?: null;
}

function mat_find_by_slug(string $slug): ?array
{
    if ($slug === '') {
        return null;
    }
    $st = db()->prepare('SELECT * FROM materials WHERE slug = ? LIMIT 1');
    $st->execute([$slug]);
    $row = $st->fetch();
    return $row ?: null;
}

function mat_size(int $bytes): string
{
    if ($bytes >= 1048576) {
        return round($bytes / 1048576, 1) . ' МБ';
    }
    if ($bytes >= 1024) {
        return round($bytes / 1024) . ' КБ';
    }
    return $bytes . ' Б';
}

/**
 * Регистрирует уже лежащий на сервере файл в библиотеке.
 * $path — абсолютный путь к файлу.
 */
function mat_register_file(string $path, string $title, string $note = '', string $slug = ''): ?array
{
    if (!is_file($path) || !mat_ext_ok($path)) {
        return null;
    }
    mat_schema();
    $slug = mat_slug_unique($slug !== '' ? $slug : mat_slug($title), 0);
    $file = $slug . '.' . strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $dest = mat_dir() . '/' . $file;

    if (!mat_ensure_dir(mat_dir())) {
        return null;
    }
    if (realpath($path) !== realpath($dest)) {
        if (!@copy($path, $dest)) {
            return null;
        }
    }
    if (!is_file($dest)) {
        return null;
    }

    $now = date('Y-m-d H:i:s');
    db()->prepare('INSERT INTO materials (slug, title, note, file, size, downloads, active, created_at) VALUES (?,?,?,?,?,0,1,?)')
        ->execute([$slug, $title, $note, $file, filesize($dest), $now]);

    return mat_find((int)db()->lastInsertId());
}

/**
 * Загрузка нового материала из формы админки.
 * Возвращает массив материала или null (причина — в $error).
 */
function mat_upload(string $field, string $title, string $note = '', ?string &$error = null): ?array
{
    $error = '';
    if (!isset($_FILES[$field]) || !is_array($_FILES[$field])) {
        $error = 'Файл не выбран.';
        return null;
    }
    $f = $_FILES[$field];
    $err = (int)($f['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err === UPLOAD_ERR_NO_FILE) {
        $error = 'Файл не выбран.';
        return null;
    }
    if ($err !== UPLOAD_ERR_OK) {
        $error = $err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE
            ? 'Файл слишком большой для загрузки на сервер.'
            : 'Ошибка загрузки файла (код ' . $err . ').';
        return null;
    }
    $tmp = (string)($f['tmp_name'] ?? '');
    $name = (string)($f['name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        $error = 'Файл не принят сервером.';
        return null;
    }
    if (!mat_ext_ok($name)) {
        $error = 'Можно загружать только архивы: ZIP, RAR, 7z, TAR, GZ.';
        return null;
    }
    if ((int)($f['size'] ?? 0) <= 0) {
        $error = 'Пустой файл.';
        return null;
    }
    $max = 64 * 1048576;
    try {
        $mb = (int)(cfg()['material_max_mb'] ?? 64);
        if ($mb > 0) {
            $max = $mb * 1048576;
        }
    } catch (Throwable $e) { /* по умолчанию */ }
    if ((int)$f['size'] > $max) {
        $error = 'Файл больше лимита (' . round($max / 1048576) . ' МБ).';
        return null;
    }

    mat_schema();
    if (!mat_ensure_dir(mat_dir())) {
        $error = 'Не удалось создать папку для материалов (data/materials). Проверьте права.';
        return null;
    }

    $title = trim($title);
    if ($title === '') {
        $title = pathinfo($name, PATHINFO_FILENAME);
    }
    $slug = mat_slug_unique(mat_slug($title), 0);
    $file = $slug . '.' . strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (!@move_uploaded_file($tmp, mat_dir() . '/' . $file)) {
        $error = 'Не удалось сохранить файл на сервере.';
        return null;
    }

    $now = date('Y-m-d H:i:s');
    db()->prepare('INSERT INTO materials (slug, title, note, file, size, downloads, active, created_at) VALUES (?,?,?,?,?,0,1,?)')
        ->execute([$slug, $title, trim($note), $file, (int)$f['size'], $now]);

    return mat_find((int)db()->lastInsertId());
}

function mat_delete(int $id): bool
{
    $m = mat_find($id);
    if (!$m) {
        return false;
    }
    db()->prepare('DELETE FROM material_issues WHERE material_id = ?')->execute([$id]);
    db()->prepare('DELETE FROM materials WHERE id = ?')->execute([$id]);
    $path = mat_dir() . '/' . $m['file'];
    if (is_file($path)) {
        @unlink($path);
    }
    return true;
}

/* =====================================================================
   4. ВЫДАЧИ (ссылка + одноразовый код)
   ===================================================================== */

/** Код вида XXXX-XXXX без похожих символов (0/O, 1/I). */
function mat_code(): string
{
    $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    $n = strlen($alphabet) - 1;
    $s = '';
    for ($i = 0; $i < 8; $i++) {
        $s .= $alphabet[random_int(0, $n)];
    }
    return substr($s, 0, 4) . '-' . substr($s, 4, 4);
}

/** Ключ в ссылке: 16 hex-символов. */
function mat_url_key(): string
{
    return bin2hex(random_bytes(8));
}

/** @return array<string,mixed>|null */
function mat_issue_create(int $materialId, int $userId = 0, int $threadId = 0, string $note = ''): ?array
{
    $mat = mat_find($materialId);
    if (!$mat) {
        return null;
    }
    $key  = mat_url_key();
    $code = mat_code();
    $now  = date('Y-m-d H:i:s');
    $by   = seller_full();

    db()->prepare('INSERT INTO material_issues
        (material_id, user_id, thread_id, url_key, code, status, used_at, downloads, note, created_by, created_at)
        VALUES (?,?,?,?,?,?,\'\',0,?,?,?)')
        ->execute([$materialId, $userId, $threadId, $key, $code, 'active', trim($note), $by, $now]);

    return mat_issue_find((int)db()->lastInsertId());
}

function mat_issue_find(int $id): ?array
{
    if ($id <= 0) {
        return null;
    }
    $st = db()->prepare('SELECT i.*, m.title AS mat_title, m.slug AS mat_slug,
            m.file AS mat_file, m.size AS mat_size, m.note AS mat_note
        FROM material_issues i JOIN materials m ON m.id = i.material_id
        WHERE i.id = ? LIMIT 1');
    $st->execute([$id]);
    $row = $st->fetch();
    return $row ?: null;
}

/** Выдача по слагу материала и ключу из ссылки. */
function mat_issue_by_key(string $slug, string $key): ?array
{
    if ($slug === '' || $key === '') {
        return null;
    }
    $st = db()->prepare('SELECT i.*, m.title AS mat_title, m.slug AS mat_slug,
            m.file AS mat_file, m.size AS mat_size, m.note AS mat_note
        FROM material_issues i JOIN materials m ON m.id = i.material_id
        WHERE m.slug = ? AND i.url_key = ? LIMIT 1');
    $st->execute([$slug, $key]);
    $row = $st->fetch();
    return $row ?: null;
}

/** @return array<int,array> */
function mat_issue_by_user(int $userId): array
{
    if ($userId <= 0) {
        return [];
    }
    $st = db()->prepare('SELECT i.*, m.title AS mat_title, m.slug AS mat_slug, m.size AS mat_size
        FROM material_issues i JOIN materials m ON m.id = i.material_id
        WHERE i.user_id = ? ORDER BY i.id DESC');
    $st->execute([$userId]);
    return $st->fetchAll();
}

/** @return array<int,array> */
function mat_issue_all(): array
{
    return db()->query('SELECT i.*, m.title AS mat_title, m.slug AS mat_slug, m.size AS mat_size
        FROM material_issues i JOIN materials m ON m.id = i.material_id
        ORDER BY i.id DESC')->fetchAll();
}

/** Ссылка для клиента. */
function mat_issue_url(array $issue): string
{
    return '/dist/' . $issue['mat_slug'] . '-' . $issue['url_key'];
}

/** Новый код для выдачи (сброс «использовано»). */
function mat_issue_reset(int $id): ?array
{
    $issue = mat_issue_find($id);
    if (!$issue) {
        return null;
    }
    db()->prepare('UPDATE material_issues SET code = ?, status = ?, used_at = ?, downloads = 0 WHERE id = ?')
        ->execute([mat_code(), 'active', '', $id]);
    return mat_issue_find($id);
}

function mat_issue_delete(int $id): bool
{
    $issue = mat_issue_find($id);
    if (!$issue) {
        return false;
    }
    db()->prepare('DELETE FROM material_issues WHERE id = ?')->execute([$id]);
    return true;
}

/** Гасит одноразовый код. */
function mat_issue_consume(array $issue): bool
{
    db()->prepare('UPDATE material_issues SET status = ?, used_at = ?, downloads = downloads + 1 WHERE id = ? AND status = ?')
        ->execute(['used', date('Y-m-d H:i:s'), (int)$issue['id'], 'active']);
    $changed = db()->prepare('SELECT status FROM material_issues WHERE id = ?');
    $changed->execute([(int)$issue['id']]);
    return (string)$changed->fetchColumn() === 'used';
}

/* =====================================================================
   5. ОТДАЧА ФАЙЛА
   ===================================================================== */

function mat_serve(array $mat): void
{
    $file = mat_dir() . '/' . $mat['file'];
    if (!is_file($file)) {
        http_response_code(404);
        exit('Файл не найден на сервере.');
    }
    $slug = (string)($mat['slug'] ?? 'material');
    if (!preg_match('/^[a-z0-9-]+$/i', $slug)) {
        $slug = 'material';
    }
    $name = $slug . '.' . strtolower(pathinfo($file, PATHINFO_EXTENSION));

    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $name . '"');
    header('Content-Length: ' . filesize($file));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
    readfile($file);
    exit;
}

/* =====================================================================
   6. ИМПОРТ ГОТОВЫХ ДЕМО-САЙТОВ
   ===================================================================== */

/**
 * Импортирует архивы из папки data/seed-materials в библиотеку.
 * Повторный вызов безопасен: уже добавленные slug пропускаются.
 */
function mat_seed(string $dir = ''): int
{
    mat_schema();
    $dir = $dir !== '' ? $dir : mat_seed_dir();
    if (!is_dir($dir)) {
        return 0;
    }
    $added = 0;
    foreach (glob(rtrim($dir, '/') . '/*.zip') ?: [] as $path) {
        if (!is_file($path)) {
            continue;
        }
        $base = pathinfo($path, PATHINFO_FILENAME);
        if (mat_find_by_slug($base)) {
            continue;
        }
        $title = str_replace(['-', '_'], ' ', $base);
        $title = mb_convert_case($title, MB_CASE_TITLE, 'UTF-8');
        if (mat_register_file($path, $title, 'Готовый сайт из библиотеки aurasites.', $base)) {
            $added++;
        }
    }
    return $added;
}
