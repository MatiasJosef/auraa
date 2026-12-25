<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/texts.php';

/* ---------- конфигурация ---------- */

function cfg(): array
{
    static $cfg = null;
    if ($cfg === null) {
        $base  = dirname(__DIR__);
        $cfg   = require $base . '/config.php';
        $local = $base . '/config.local.php';
        if (is_file($local)) {
            $cfg = array_replace_recursive($cfg, require $local);
        }
        ini_set('display_errors', !empty($cfg['debug']) ? '1' : '0');
        error_reporting(E_ALL);
    }
    return $cfg;
}

function is_installed(): bool
{
    return is_file(dirname(__DIR__) . '/data/install.lock');
}

/* ---------- вывод ---------- */

function e(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function money(int $n): string
{
    return number_format($n, 0, '', "\u{00A0}") . "\u{00A0}₽";
}

function redirect(string $url): never
{
    header('Location: ' . $url, true, 302);
    exit;
}

function discount_pct(array $p): int
{
    $price = (int)$p['price'];
    $old   = (int)($p['old_price'] ?? 0);
    if ($old > $price && $old > 0) {
        return (int)round((1 - $price / $old) * 100);
    }
    return 0;
}

function image_url(?string $img): string
{
    $img = trim((string)$img);
    if ($img === '') return '';
    if (preg_match('#^https?://#i', $img)) return $img;
    return '/' . ltrim($img, '/');
}

/* ---------- настройки (таблица settings) ---------- */

function setting(string $key, ?string $default = null): ?string
{
    /* кэш в $GLOBALS, чтобы set_setting() мог его обновлять в рамках запроса */
    if (!isset($GLOBALS['__settings_cache'])) $GLOBALS['__settings_cache'] = [];
    $cache = &$GLOBALS['__settings_cache'];
    if (array_key_exists($key, $cache)) return $cache[$key];
    $st = db()->prepare('SELECT v FROM settings WHERE k = ?');
    $st->execute([$key]);
    $row = $st->fetch();
    $cache[$key] = $row ? (string)$row['v'] : $default;
    return $cache[$key];
}

function set_setting(string $key, string $value): void
{
    if (db_driver() === 'sqlite') {
        $st = db()->prepare('INSERT OR REPLACE INTO settings (k, v) VALUES (?, ?)');
        $st->execute([$key, $value]);
    } else {
        $st = db()->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)');
        $st->execute([$key, $value]);
    }
    $GLOBALS['__settings_cache'][$key] = $value; // сразу видно в этом же запросе
}

function sales_open(): bool
{
    return setting('sales_open', '1') === '1';
}

function vk_url(): string
{
    $v = rtrim(trim((string)setting('vk_url', '')), '/');
    // Старые дефолты (группа вместо лички) заменяем на актуальную личку ВК.
    // Своя ссылка (например https://vk.me/alvaroh — сразу диалог) сохраняется.
    $legacy = ['', 'https://vk.com/alvaroh', 'https://vk.com/aurasites', 'https://vk.ru/aurasites', 'https://vk.me/aurasites'];
    if (in_array(strtolower($v), $legacy, true)) return 'https://vk.ru/alvaroh';
    return $v;
}

/** Telegram: @username или ссылка; пустое значение в админке = скрыть с сайта */
function tg_url(): string
{
    $v = trim((string)setting('tg_url', 'https://t.me/aurasites'));
    if ($v === '') return '';
    if ($v[0] === '@') return 'https://t.me/' . substr($v, 1);
    if (!preg_match('#^https?://#i', $v)) return 'https://t.me/' . ltrim($v, '/');
    return $v;
}

/** Telegram-канал с новостями: @username или ссылка; пустое значение = скрыть */
function tg_channel_url(): string
{
    $v = trim((string)setting('tg_channel_url', 'https://t.me/aurasite'));
    if ($v === '') return '';
    if ($v[0] === '@') return 'https://t.me/' . substr($v, 1);
    if (!preg_match('#^https?://#i', $v)) return 'https://t.me/' . ltrim($v, '/');
    return $v;
}

/** Ссылка на сообщество ВКонтакте (иконка в шапке, контакты в подвале) */
function vk_group_url(): string
{
    $v = trim((string)setting('vk_group_url', 'https://vk.ru/aurasites'));
    if ($v === '') return '';
    if (!preg_match('#^https?://#i', $v)) $v = 'https://vk.com/' . ltrim($v, '/');
    return $v;
}

/* ---------- реквизиты и документы (оферта, политика) ---------- */

function seller_full(): string
{
    return trim((string)setting('seller_full', 'Самозанятый веб-мастер')) ?: 'Самозанятый веб-мастер';
}

function seller_address(): string
{
    return trim((string)setting('seller_address', ''));
}

function seller_email(): string
{
    return trim((string)setting('seller_email', 'support@aura-assistant.ru'));
}

function docs_updated_fmt(): string
{
    $ts = strtotime((string)setting('docs_updated', date('Y-m-d')));
    if ($ts === false) $ts = time();
    $m = [1=>'января','февраля','марта','апреля','мая','июня','июля','августа','сентября','октября','ноября','декабря'];
    return date('j', $ts) . ' ' . $m[(int)date('n', $ts)] . ' ' . date('Y', $ts) . ' г.';
}

/* ---------- контакты ---------- */

function contact_handle(string $url): string
{
    $p = parse_url($url);
    if (($p['scheme'] ?? '') === 'mailto') return $p['path'] ?? $url;
    $host = strtolower($p['host'] ?? '');
    $path = trim($p['path'] ?? '', '/');
    if ($host === 't.me' || $host === 'telegram.me') return '@' . $path;
    if ($host === 'vk.me') $host = 'vk.com';
    return $host . ($path !== '' ? '/' . $path : '');
}

function contact_icon(string $type): string
{
    if ($type === 'vk') {
        return '<svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor" aria-hidden="true"><path d="M12.8 17.2c-5.4 0-8.6-3.8-8.7-10h2.7c.1 4.6 2.2 6.5 3.8 6.9V7.2h2.6v3.9c1.6-.2 3.3-2 3.9-3.9h2.6c-.4 2.3-2.1 4.1-3.3 4.9 1.2.6 3.1 2.2 3.9 5.1h-2.9c-.6-1.9-2.1-3.4-4.2-3.6v3.6h-.4z"/></svg>';
    }
    if ($type === 'tg') {
        return '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 2L11 13"/><path d="M22 2l-7 20-4-9-9-4 20-7z"/></svg>';
    }
    if ($type === 'tgch') {
        return '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 10v4a1 1 0 0 0 1 1h1.6l4.4 3V6L6.6 9H5a1 1 0 0 0-1 1z"/><path d="M15 8.2a5 5 0 0 1 0 7.6"/><path d="M18 5.6a9 9 0 0 1 0 12.8"/></svg>';
    }
    if ($type === 'email') {
        return '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="4" width="20" height="16" rx="3"/><path d="M3 7l9 6 9-6"/></svg>';
    }
    return '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.5 2.6 3.8 5.7 3.8 9s-1.3 6.4-3.8 9c-2.5-2.6-3.8-5.7-3.8-9S9.5 5.6 12 3z"/></svg>';
}

/**
 * Список контактов: личка ВК (основной), личка Telegram (заказы),
 * сообщения сообщества ВК и email. Один набор — для подвала, меню и блока связи.
 */
function contacts(): array
{
    $out = [];
    $vk = vk_url();
    if ($vk !== '') $out[] = ['type' => 'vk', 'url' => $vk, 'label' => t('vk_dm_label'), 'handle' => contact_handle($vk)];
    $tg = tg_url();
    if ($tg !== '') {
        $note = trim(t('tg_dm_note'));
        $out[] = ['type' => 'tg', 'url' => $tg, 'label' => t('tg_dm_label'), 'handle' => contact_handle($tg) . ($note !== '' ? ' · ' . $note : '')];
    }
    $ch = tg_channel_url();
    if ($ch !== '') {
        $note = trim(t('tg_channel_note'));
        $out[] = ['type' => 'tgch', 'url' => $ch, 'label' => t('tg_channel_label'), 'handle' => contact_handle($ch) . ($note !== '' ? ' · ' . $note : '')];
    }
    $group = vk_group_url();
    if ($group !== '' && $group !== $vk) $out[] = ['type' => 'vk', 'url' => $group, 'label' => t('vk_group_label'), 'handle' => contact_handle($group)];
    $em = seller_email();
    if ($em !== '') $out[] = ['type' => 'email', 'url' => 'mailto:' . $em, 'label' => 'Email', 'handle' => $em];
    return $out;
}

function pause_message(): string
{
    return setting('pause_message', 'Заказы временно не принимаются') ?: 'Заказы временно не принимаются';
}

/* ---------- товары ---------- */

function active_products(): array
{
    return db()->query(
        'SELECT * FROM products WHERE is_active = 1 ORDER BY sort ASC, id DESC'
    )->fetchAll();
}

function all_products(): array
{
    return db()->query('SELECT * FROM products ORDER BY sort ASC, id DESC')->fetchAll();
}

function find_product(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM products WHERE id = ?');
    $st->execute([$id]);
    $p = $st->fetch();
    return $p ?: null;
}

function product_categories(array $products): array
{
    $cats = [];
    foreach ($products as $p) {
        $c = trim((string)$p['category']);
        if ($c !== '') $cats[$c] = true;
    }
    return array_keys($cats);
}

/* ---------- списки категорий и бейджей (управляются в админке) ---------- */

function list_setting(string $key, array $defaults): array
{
    $arr = json_decode((string)setting($key, ''), true);
    if (!is_array($arr)) return $defaults;
    $out = [];
    foreach ($arr as $v) {
        $v = trim((string)$v);
        if ($v !== '' && !in_array($v, $out, true)) $out[] = $v;
    }
    return $out;
}

function category_defaults(): array
{
    return ['Лендинг', 'Сайт-визитка', 'Портфолио', 'Магазин-витрина', 'Страница события', 'Промо-страница'];
}

function badge_defaults(): array
{
    return ['Хит', 'Новинка', 'Выбор недели', 'Premium', 'Последний шанс', 'Готов к запуску'];
}

/** категории для выбора: список из настроек + уже используемые на товарах */
function category_options(): array
{
    $opts = list_setting('cat_list', category_defaults());
    foreach (product_categories(all_products()) as $c) {
        if (!in_array($c, $opts, true)) $opts[] = $c;
    }
    return $opts;
}

function badge_options(): array
{
    return list_setting('badge_list', badge_defaults());
}

/* ---------- новогоднее оформление ---------- */

function ny_enabled(): bool
{
    return setting('ny_mode', '1') === '1';
}

/* ---------- порядок блоков главной страницы ---------- */

/** Описание блоков главной: id => [иконка, название, пояснение] (для админки) */
function home_block_defs(): array
{
    return [
        'hero'    => ['✦', 'Первый экран', 'Заголовок, счётчики и бегущая строка'],
        'catalog' => ['▤', 'Каталог', 'Витрина готовых сайтов'],
        'process' => ['➤', 'Как это работает', 'Четыре шага заказа'],
        'works'   => ['▣', 'Наши работы', 'Портфолио · скрыт, если работ нет'],
        'reviews' => ['★', 'Отзывы', 'Скрыт, если отзывов нет'],
        'custom'  => ['✎', 'Под заказ', 'Тарифы и кнопка «Обсудить проект»'],
        'lead'    => ['✉', 'Быстрая заявка', 'Форма · скрыта при паузе продаж'],
        'faq'     => ['?', 'Вопросы и ответы', 'Аккордеон с частыми вопросами'],
        'connect' => ['✈', 'Связь и соцсети', 'Единый блок контактов и покупки'],
    ];
}

/** Актуальный порядок блоков: сохранённый в админке + новые блоки в конце */
function home_blocks(): array
{
    $defs  = array_keys(home_block_defs());
    $saved = json_decode((string)setting('home_blocks', ''), true);
    if (!is_array($saved)) return $defs;
    $out = [];
    foreach ($saved as $id) {
        $id = (string)$id;
        if (in_array($id, $defs, true) && !in_array($id, $out, true)) $out[] = $id;
    }
    foreach ($defs as $id) {
        if (!in_array($id, $out, true)) $out[] = $id;
    }
    return $out;
}

/* ---------- сессия админки / CSRF / flash ---------- */

function admin_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    // Сессию уже закрыли (chat_session_release) — заново не открываем,
    // иначе снова возьмём блокировку на файле сессии и вернём задержки.
    if (!empty($GLOBALS['aura_session_closed'])) return;
    session_name('aura_admin');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    session_start();
}

function csrf_token(): string
{
    admin_session();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    admin_session();
    $ok = isset($_POST['csrf'], $_SESSION['csrf'])
        && hash_equals((string)$_SESSION['csrf'], (string)$_POST['csrf']);
    if (!$ok) {
        http_response_code(403);
        exit('Сессия устарела. Обновите страницу и попробуйте ещё раз.');
    }
}

function is_admin(): bool
{
    admin_session();
    // Админка через профиль разработчика: если роль сняли или аккаунт
    // заблокирован, доступ отзывается сразу (резервный пароль не трогаем).
    if (!empty($_SESSION['admin_via_acc']) && function_exists('acc_user')) {
        acc_user();
    }
    return !empty($_SESSION['admin']);
}

function require_admin(): void
{
    if (!is_admin()) redirect('/admin/login');
    // Роли команды: закрываем разделы, не разрешённые ролью (lib/roles.php).
    if (function_exists('admin_enforce_section')) admin_enforce_section();
}

function flash(string $msg, string $type = 'ok'): void
{
    admin_session();
    $_SESSION['flash'] = ['msg' => $msg, 'type' => $type];
}

function take_flash(): ?array
{
    admin_session();
    if (empty($_SESSION['flash'])) return null;
    $f = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $f;
}

/* ---------- защита входа ---------- */

function login_locked_seconds(): int
{
    $until = (int)setting('login_lock_until', '0');
    return max(0, $until - time());
}

function login_register_fail(): void
{
    $fails = (int)setting('login_fails', '0') + 1;
    set_setting('login_fails', (string)$fails);
    if ($fails >= 5) {
        set_setting('login_lock_until', (string)(time() + 900)); // 15 минут
        set_setting('login_fails', '0');
    }
}

function login_reset_fails(): void
{
    set_setting('login_fails', '0');
    set_setting('login_lock_until', '0');
}

/* ---------- загрузка картинок ---------- */

/** Сколько байт в записи php.ini вида «128M» / «1G» / «-1». */
function ini_bytes(string $v): int
{
    $v = trim($v);
    if ($v === '' || $v === '-1') return PHP_INT_MAX;
    $n = (int)$v;
    $l = strtolower(substr($v, -1));
    if ($l === 'g') return $n * 1024 * 1024 * 1024;
    if ($l === 'm') return $n * 1024 * 1024;
    if ($l === 'k') return $n * 1024;
    return max(0, $n);
}

/**
 * Поднимаем лимиты PHP перед обработкой большой картинки.
 * На shared-хостинге ini_set() может быть запрещён — тогда просто
 * работаем с тем, что есть (ниже есть запасной путь без GD).
 */
function aura_raise_upload_limits(int $needBytes): int
{
    @set_time_limit(120);
    @ini_set('max_execution_time', '120');
    $cur = ini_bytes((string)ini_get('memory_limit'));
    if ($cur > 0 && $cur < $needBytes) {
        $want = (int)ceil($needBytes / 1048576) + 32;
        @ini_set('memory_limit', max(128, $want) . 'M');
    }
    return ini_bytes((string)ini_get('memory_limit'));
}

/**
 * Загрузка картинки: проверка типа и размера, перекодировка через GD
 * (убирает посторонний код из файла) и запасной путь без GD для очень
 * больших файлов — иначе декодировка съедает memory_limit, PHP падает
 * с фатальной ошибкой, и хостинг отдаёт пустую страницу HTTP 500.
 *
 * Возвращает 'uploads/xxxx.jpg' либо null (текст причины — в $error).
 */
function handle_image_upload(string $field, ?string &$error = null): ?string
{
    if (empty($_FILES[$field]) || !is_array($_FILES[$field])) return null;
    $f = $_FILES[$field];
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    $maxMb = (int)(cfg()['upload_max_mb'] ?? 6);
    if (($f['error'] ?? -1) !== UPLOAD_ERR_OK) {
        $code = (int)($f['error'] ?? 0);
        $error = ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE)
            ? "Файл больше {$maxMb} МБ — уменьшите фото и попробуйте снова."
            : 'Файл не загрузился (код ' . $code . '). Попробуйте ещё раз или уменьшите фото.';
        return null;
    }
    if ((int)($f['size'] ?? 0) > $maxMb * 1024 * 1024) {
        $error = "Файл больше {$maxMb} МБ — уменьшите фото и попробуйте снова.";
        return null;
    }
    $tmp = (string)($f['tmp_name'] ?? '');
    if ($tmp === '' || !is_file($tmp)) {
        $error = 'Файл не был принят сервером. Попробуйте ещё раз.';
        return null;
    }

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];
    $mime = class_exists('finfo') ? (string)@(new finfo(FILEINFO_MIME_TYPE))->file($tmp) : '';
    $info = @getimagesize($tmp);
    if (!isset($allowed[$mime]) || $info === false) {
        $error = 'Можно загружать только картинки JPG, PNG, WEBP или GIF.';
        return null;
    }

    $ext  = $allowed[$mime];
    $name = bin2hex(random_bytes(8)) . '.' . $ext;
    $dir  = dirname(__DIR__) . '/uploads';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $dest = $dir . '/' . $name;

    /* GD держит картинку в памяти как truecolor (~4 байта на пиксель)
       плюс буферы декодирования. Если памяти не хватает — не декодируем. */
    $w    = max(1, (int)$info[0]);
    $h    = max(1, (int)$info[1]);
    $need = $w * $h * 5 + 8 * 1024 * 1024;
    $have = aura_raise_upload_limits($need);

    $done = false;
    if ($ext !== 'gif' && function_exists('imagecreatefromstring') && ($have <= 0 || $have >= $need)) {
        $raw = (string)@file_get_contents($tmp);
        $im  = $raw !== '' ? @imagecreatefromstring($raw) : false;
        unset($raw);
        if ($im !== false) {
            /* Длинные скриншоты ужимаем до 2400 px по длинной стороне:
               файл легче, попап открывается быстрее, памяти уходит меньше. */
            $long = max($w, $h);
            if ($long > 2400) {
                $k      = 2400 / $long;
                $scaled = @imagescale($im, max(1, (int)round($w * $k)), max(1, (int)round($h * $k)));
                if ($scaled !== false) $im = $scaled;
            }
            imagesavealpha($im, true);
            if ($ext === 'png') {
                imagepng($im, $dest, 8);
                $done = is_file($dest) && (int)@filesize($dest) > 0;
            } elseif ($ext === 'webp') {
                $done = function_exists('imagewebp') ? (bool)imagewebp($im, $dest, 88) : false;
            } else {
                $done = (bool)imagejpeg($im, $dest, 88);
            }
            $im = null; // освобождаем память до следующего файла
        }
    }

    /* Запасной путь: без GD (или если GD не справился) просто переносим файл.
       Тип уже проверен по сигнатуре, имя файлу назначает сервер. */
    if (!$done || !is_file($dest) || (int)@filesize($dest) === 0) {
        if (is_file($dest)) @unlink($dest);
        if (!@move_uploaded_file($tmp, $dest)) {
            $error = 'Не удалось сохранить файл. Проверьте права на папку uploads.';
            return null;
        }
    }
    gc_collect_cycles();
    return 'uploads/' . $name;
}

/* ---------- иконки сайта ---------- */

/**
 * Единый блок <head> для фавиконов, иконок iOS (домашний экран)
 * и web-манифеста. Выводится на всех страницах сайта.
 */
function font_preload(): string
{
    $files = ['manrope-cyrillic.woff2', 'manrope-latin.woff2', 'unbounded-cyrillic.woff2', 'unbounded-latin.woff2'];
    $out = [];
    foreach ($files as $f) {
        $out[] = '<link rel="preload" href="/assets/fonts/' . $f . '" as="font" type="font/woff2" crossorigin>';
    }
    return implode("\n", $out);
}

function icons_head(): string
{
    $brand = e((string)(cfg()['brand'] ?? 'aura•sites'));
    $links = [
        '<link rel="icon" href="/favicon.ico" sizes="any">',
        '<link rel="icon" type="image/png" sizes="32x32" href="/assets/img/favicon-32x32.png">',
        '<link rel="icon" type="image/png" sizes="16x16" href="/assets/img/favicon-16x16.png">',
        '<link rel="icon" type="image/svg+xml" href="/assets/img/favicon.svg">',
        '<link rel="apple-touch-icon" sizes="180x180" href="/assets/img/apple-touch-icon.png">',
        '<link rel="apple-touch-icon" sizes="167x167" href="/assets/img/apple-touch-icon-167x167.png">',
        '<link rel="apple-touch-icon" sizes="152x152" href="/assets/img/apple-touch-icon-152x152.png">',
        '<link rel="apple-touch-icon" sizes="120x120" href="/assets/img/apple-touch-icon-120x120.png">',
        '<link rel="manifest" href="/site.webmanifest">',
        '<meta name="apple-mobile-web-app-title" content="' . $brand . '">',
        '<meta name="application-name" content="' . $brand . '">',
    ];
    return implode("\n", $links);
}


/* ---------- Яндекс.Метрика и согласие на cookie ---------- */

/** Счётчик Метрики: загружается только после согласия посетителя. */
function metrika_snippet(): void
{
    $id = (int)preg_replace('/\D/', '', (string)setting('metrika_id', ''));
    if ($id <= 0) return;
    ?>
<script>
(function () {
  var YM_ID = <?= $id ?>;
  function start() {
    if (window.__auraYm) return;
    window.__auraYm = true;
    (function (m, e, t, r, i, k, a) {
      m[i] = m[i] || function () { (m[i].a = m[i].a || []).push(arguments); };
      m[i].l = 1 * new Date();
      for (var j = 0; j < document.scripts.length; j++) { if (document.scripts[j].src === r) return; }
      k = e.createElement(t); a = e.getElementsByTagName(t)[0]; k.async = 1; k.src = r;
      a.parentNode.insertBefore(k, a);
    })(window, document, 'script', 'https://mc.yandex.ru/metrika/tag.js', 'ym');
    ym(YM_ID, 'init', { clickmap: true, trackLinks: true, accurateTrackBounce: true, webvisor: true });
  }
  var ok = false;
  try { ok = localStorage.getItem('aura_cc') === '1'; } catch (e) { ok = false; }
  if (ok) start(); else window.__auraYmStart = start;
})();
</script>
<?php
}

/** Баннер о cookie (справа внизу): показывается один раз, до согласия. */
function cookie_consent_html(): void
{
    $id = (int)preg_replace('/\D/', '', (string)setting('metrika_id', ''));
    if ($id <= 0) return; // счётчика нет — баннер не нужен
    ?>
<div class="cookie-consent" id="cookieConsent" hidden role="dialog" aria-live="polite" aria-label="Согласие на обработку cookie">
    <b>🍪 Мы используем cookie</b>
    <p>На сайте работает Яндекс.Метрика — она помогает понимать, какие страницы полезны посетителям. Для этого используются аналитические файлы cookie. Нажимая «Принять», вы соглашаетесь на их обработку. Подробнее — в <a href="/privacy#cookies">политике конфиденциальности</a>.</p>
    <div class="cookie-consent-actions">
        <button type="button" class="cookie-consent-btn cookie-consent-ok" id="cookieConsentOk">Принять</button>
        <a class="cookie-consent-btn cookie-consent-more" href="/privacy#cookies">Подробнее</a>
    </div>
</div>
<style>
.cookie-consent{
  position:fixed;right:18px;bottom:18px;z-index:900;
  max-width:min(370px,calc(100vw - 28px));
  background:#14141f;border:1px solid rgba(255,255,255,.14);border-radius:16px;
  padding:16px;color:#e6e6f2;box-shadow:0 24px 60px -20px rgba(0,0,0,.75);
  font:13.5px/1.55 Manrope,system-ui,sans-serif;display:grid;gap:10px;
  animation:cookieConsentIn .35s ease-out;
}
.cookie-consent[hidden]{display:none}
@keyframes cookieConsentIn{from{opacity:0;transform:translateY(14px)}to{opacity:1;transform:none}}
.cookie-consent b{font-size:14.5px}
.cookie-consent p{margin:0;color:#b7b7cb;font-size:12.5px}
.cookie-consent a{color:#a78bfa;text-decoration:underline}
.cookie-consent-actions{display:flex;gap:8px;flex-wrap:wrap}
.cookie-consent-btn{
  font:inherit;font-size:13px;font-weight:700;border-radius:10px;padding:9px 14px;
  cursor:pointer;border:1px solid transparent;text-decoration:none;
}
.cookie-consent-ok{background:linear-gradient(135deg,#7c3aed,#06b6d4);color:#fff}
.cookie-consent-more{background:transparent;color:#c9c9dc;border-color:rgba(255,255,255,.18);text-decoration:none}
@media (max-width:480px){.cookie-consent{right:10px;left:10px;bottom:10px;max-width:none}}
</style>
<script>
(function () {
  var box = document.getElementById('cookieConsent');
  var btn = document.getElementById('cookieConsentOk');
  if (!box || !btn) return;
  var ok = false;
  try { ok = localStorage.getItem('aura_cc') === '1'; } catch (e) { ok = false; }
  if (!ok) box.hidden = false;
  btn.addEventListener('click', function () {
    try { localStorage.setItem('aura_cc', '1'); } catch (e) {}
    box.hidden = true;
    if (typeof window.__auraYmStart === 'function') window.__auraYmStart();
  });
})();
</script>
<?php
}

/* ---------- технические работы (AURA ✦) ---------- */
require_once __DIR__ . '/maintenance.php';
maintenance_gate();
