<?php
declare(strict_types=1);

/**
 * Наши работы (портфолио). Таблица создаётся автоматически при первом
 * открытии — отдельная установка не нужна (MySQL и SQLite).
 *
 * Важно: колонка gallery добавляется отдельной миграцией и проверяется
 * реальным запросом, а не только флагом в settings. Раньше на уже
 * установленном сайте works_schema() выходил по раннему return, ALTER не
 * выполнялся, и сохранение работы падало с HTTP 500 (unknown column gallery).
 */

/** Есть ли в таблице works колонка gallery (реальная проверка, не по флагу). */
function works_has_gallery_column(): bool
{
    try {
        db()->query('SELECT gallery FROM works LIMIT 0');
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

function works_schema(): void
{
    static $done = false;
    if ($done) return;
    $done = true;

    // 1. Первичная установка: сразу создаём таблицу вместе с gallery.
    if (setting('works_schema', '0') !== '1') {
        $sqlite = db_driver() === 'sqlite';
        $pk  = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT AUTO_INCREMENT PRIMARY KEY';
        $opt = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';

        try {
            db()->exec("CREATE TABLE IF NOT EXISTS works (
                id $pk,
                title VARCHAR(160) NOT NULL DEFAULT '',
                description TEXT,
                tag VARCHAR(80) NOT NULL DEFAULT '',
                url VARCHAR(255) NOT NULL DEFAULT '',
                image VARCHAR(255) NOT NULL DEFAULT '',
                gallery TEXT NULL,
                is_active INT NOT NULL DEFAULT 1,
                sort INT NOT NULL DEFAULT 0,
                created_at VARCHAR(19) NOT NULL DEFAULT ''
            )$opt");
        } catch (Throwable $e) {
            // Нет прав на CREATE — не роняем админку с HTTP 500, ошибку увидим при SELECT.
            error_log('[aura-works] create table: ' . $e->getMessage());
        }

        set_setting('works_schema', '1');
        set_setting('works_schema_v2', '1');
        set_setting('works_gallery_ok', '1');
        return;
    }

    // 2. Старая установка: гарантируем, что колонка gallery существует.
    //    Флаг works_gallery_ok ставим только после реальной проверки,
    //    поэтому дальше лишних запросов на каждый pageview нет.
    if (setting('works_gallery_ok', '0') === '1') return;

    if (!works_has_gallery_column()) {
        try {
            db()->exec('ALTER TABLE works ADD COLUMN gallery TEXT NULL');
        } catch (Throwable $e) {
            // Колонку мог добавить параллельный запрос — проверим ещё раз ниже.
            error_log('[aura-works] gallery alter: ' . $e->getMessage());
        }
    }

    if (works_has_gallery_column()) {
        set_setting('works_schema_v2', '1');
        set_setting('works_gallery_ok', '1');
    }
}

/** Все фото работы: обложка + галерея (без дублей), как у товаров. */
function work_gallery(array $w): array
{
    $items = [];
    if (($w['image'] ?? '') !== '') $items[] = $w['image'];
    $g = json_decode((string)($w['gallery'] ?? ''), true);
    if (is_array($g)) foreach ($g as $img) if (is_string($img) && $img !== '') $items[] = $img;
    $out = [];
    foreach ($items as $img) if (!in_array($img, $out, true)) $out[] = $img;
    return $out;
}

function works_active(): array
{
    works_schema();
    return db()->query('SELECT * FROM works WHERE is_active = 1 ORDER BY sort ASC, id DESC')->fetchAll();
}

function works_all(): array
{
    works_schema();
    return db()->query('SELECT * FROM works ORDER BY sort ASC, id DESC')->fetchAll();
}

function find_work(int $id): ?array
{
    works_schema();
    $st = db()->prepare('SELECT * FROM works WHERE id = ?');
    $st->execute([$id]);
    $r = $st->fetch();
    return $r ?: null;
}
