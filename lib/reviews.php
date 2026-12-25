<?php
declare(strict_types=1);

/**
 * Отзывы клиентов. Таблица создаётся автоматически при первом открытии —
 * отдельная установка не нужна (MySQL и SQLite).
 */
function reviews_schema(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    if (setting('reviews_schema', '0') === '1') return;

    $sqlite = db_driver() === 'sqlite';
    $pk  = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT AUTO_INCREMENT PRIMARY KEY';
    $opt = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';

    db()->exec("CREATE TABLE IF NOT EXISTS reviews (
        id $pk,
        author VARCHAR(120) NOT NULL DEFAULT '',
        text TEXT,
        rating INT NOT NULL DEFAULT 5,
        link VARCHAR(255) NOT NULL DEFAULT '',
        review_date VARCHAR(10) NOT NULL DEFAULT '',
        is_active INT NOT NULL DEFAULT 1,
        sort INT NOT NULL DEFAULT 0,
        created_at VARCHAR(19) NOT NULL DEFAULT ''
    )$opt");

    set_setting('reviews_schema', '1');
}

function reviews_active(): array
{
    reviews_schema();
    return db()->query('SELECT * FROM reviews WHERE is_active = 1 ORDER BY sort ASC, id DESC')->fetchAll();
}

function reviews_all(): array
{
    reviews_schema();
    return db()->query('SELECT * FROM reviews ORDER BY sort ASC, id DESC')->fetchAll();
}

function find_review(int $id): ?array
{
    reviews_schema();
    $st = db()->prepare('SELECT * FROM reviews WHERE id = ?');
    $st->execute([$id]);
    $r = $st->fetch();
    return $r ?: null;
}

function review_source_label(string $url): string
{
    $host = strtolower((string)parse_url($url, PHP_URL_HOST));
    if (str_contains($host, 'vk.')) return 'ВКонтакте';
    if (str_contains($host, 't.me') || str_contains($host, 'telegram')) return 'Telegram';
    return 'Источник';
}

function review_date_fmt(string $d): string
{
    $ts = strtotime($d);
    return $ts === false ? '' : date('d.m.Y', $ts);
}
