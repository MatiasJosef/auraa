<?php
declare(strict_types=1);

/**
 * ============================================================
 *  aura•sites — личные кабинеты и покупки
 * ============================================================
 *  Модуль использует уже существующие настройки сайта
 *  (config.php, lib/db.php, таблица settings) и общую сессию
 *  с админ-панелью. Отдельной установки не требует: таблицы
 *  account_* создаются при первом открытии любой страницы
 *  кабинета.
 *
 *  Если у пользователя MySQL нет права CREATE TABLE —
 *  импортируйте sql/accounts.sql через phpMyAdmin.
 * ============================================================
 */

require_once __DIR__ . '/helpers.php';

/* =====================================================================
   1. СХЕМА И НАСТРОЙКИ
   ===================================================================== */

function acc_boot(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    if (!is_installed()) {
        return;
    }
    acc_schema();
    acc_verify_schema();
    acc_reset_schema();
    acc_profile_schema();
    acc_roles_schema();
    acc_badges_schema();
    acc_materials_schema();
}

function acc_schema(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    if (acc_setting('accounts_schema', '0') === '1') {
        return;
    }

    $sqlite = db_driver() === 'sqlite';

    if ($sqlite) {
        db()->exec("CREATE TABLE IF NOT EXISTS account_users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            email TEXT NOT NULL,
            name TEXT NOT NULL DEFAULT '',
            pass_hash TEXT NOT NULL,
            status INTEGER NOT NULL DEFAULT 1,
            role TEXT NOT NULL DEFAULT 'user',
            created_at TEXT NOT NULL,
            last_login_at TEXT NULL
        )");
        db()->exec('CREATE UNIQUE INDEX IF NOT EXISTS idx_acc_users_email ON account_users (email)');
        db()->exec('CREATE INDEX IF NOT EXISTS idx_acc_users_role ON account_users (role)');

        db()->exec("CREATE TABLE IF NOT EXISTS account_purchases (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            title TEXT NOT NULL,
            details TEXT NULL,
            amount NUMERIC NOT NULL DEFAULT 0,
            status TEXT NOT NULL DEFAULT 'paid',
            order_no TEXT NOT NULL DEFAULT '',
            access_url TEXT NOT NULL DEFAULT '',
            purchased_at TEXT NOT NULL,
            created_at TEXT NOT NULL
        )");
        db()->exec('CREATE INDEX IF NOT EXISTS idx_acc_purch_user ON account_purchases (user_id)');
        db()->exec('CREATE INDEX IF NOT EXISTS idx_acc_purch_date ON account_purchases (purchased_at)');

        db()->exec("CREATE TABLE IF NOT EXISTS account_events (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            kind TEXT NOT NULL,
            user_id INTEGER NULL,
            email TEXT NOT NULL DEFAULT '',
            ip TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL
        )");
        db()->exec('CREATE INDEX IF NOT EXISTS idx_acc_events_kind ON account_events (kind, created_at)');
        db()->exec('CREATE INDEX IF NOT EXISTS idx_acc_events_email ON account_events (email)');
        db()->exec('CREATE INDEX IF NOT EXISTS idx_acc_events_ip ON account_events (ip)');
    } else {
        db()->exec("CREATE TABLE IF NOT EXISTS account_users (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            email VARCHAR(190) NOT NULL,
            name VARCHAR(100) NOT NULL DEFAULT '',
            pass_hash VARCHAR(255) NOT NULL,
            status TINYINT NOT NULL DEFAULT 1,
            role VARCHAR(16) NOT NULL DEFAULT 'user',
            created_at DATETIME NOT NULL,
            last_login_at DATETIME NULL DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_acc_users_email (email),
            KEY idx_acc_users_role (role)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        db()->exec("CREATE TABLE IF NOT EXISTS account_purchases (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id INT UNSIGNED NOT NULL,
            title VARCHAR(190) NOT NULL,
            details TEXT NULL,
            amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            status VARCHAR(16) NOT NULL DEFAULT 'paid',
            order_no VARCHAR(64) NOT NULL DEFAULT '',
            access_url VARCHAR(255) NOT NULL DEFAULT '',
            purchased_at DATE NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_acc_purch_user (user_id),
            KEY idx_acc_purch_date (purchased_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        db()->exec("CREATE TABLE IF NOT EXISTS account_events (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            kind VARCHAR(32) NOT NULL,
            user_id INT UNSIGNED NULL DEFAULT NULL,
            email VARCHAR(190) NOT NULL DEFAULT '',
            ip VARCHAR(45) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_acc_events_kind (kind, created_at),
            KEY idx_acc_events_email (email),
            KEY idx_acc_events_ip (ip)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    foreach (acc_defaults() as $key => $value) {
        if (setting($key, null) === null) {
            acc_set($key, $value);
        }
    }
    acc_set('accounts_schema', '1');
}

/** @return array<string,string> */
function acc_defaults(): array
{
    return [
        'accounts_reg_open'   => '1',
        'accounts_login_open' => '1',
        'accounts_reg_note'   => 'Сейчас новые аккаунты не создаются — на сайте идут технические работы. Совсем скоро вернёмся ✦',
        'accounts_login_note' => 'Вход в личный кабинет временно недоступен из-за технических работ. Попробуйте немного позже ✦',
        'accounts_notice'     => '',
    ];
}

/** Настройка модуля (с учётом изменений в текущем запросе). */
function acc_setting(string $key, string $default = ''): string
{
    if (isset($GLOBALS['__acc_settings'][$key])) {
        return (string)$GLOBALS['__acc_settings'][$key];
    }
    $value = setting($key, null);
    return $value === null ? $default : (string)$value;
}

function acc_set(string $key, string $value): void
{
    set_setting($key, $value);
    $GLOBALS['__acc_settings'][$key] = $value;
}

function acc_reg_open(): bool
{
    return acc_setting('accounts_reg_open', '1') === '1';
}

function acc_login_open(): bool
{
    return acc_setting('accounts_login_open', '1') === '1';
}

/* =====================================================================
   2. МЕЛОЧИ
   ===================================================================== */

function acc_h(?string $value): string
{
    return e($value);
}

function acc_money(float|int|string $amount): string
{
    $value = (float)$amount;
    $dec   = abs($value - round($value)) > 0.004 ? 2 : 0;
    return number_format($value, $dec, ',', "\u{00A0}") . "\u{00A0}₽";
}

function acc_money_parse(string $raw): ?float
{
    $s = str_replace(["\xc2\xa0", ' ', '₽', 'р.', 'руб.'], '', trim($raw));
    $s = str_replace(',', '.', $s);
    if ($s === '' || !is_numeric($s)) {
        return null;
    }
    $v = (float)$s;
    if ($v < 0 || $v > 999999999) {
        return null;
    }
    return round($v, 2);
}

function acc_date(?string $date, string $format = 'd.m.Y'): string
{
    if (!$date) {
        return '—';
    }
    $ts = strtotime($date);
    return $ts ? date($format, $ts) : '—';
}

/** @return array<string,array{label:string,class:string}> */
function acc_statuses(): array
{
    return [
        'paid'     => ['label' => 'Оплачено',       'class' => 'is-paid'],
        'pending'  => ['label' => 'Ожидает оплаты', 'class' => 'is-pending'],
        'refunded' => ['label' => 'Возврат',        'class' => 'is-refunded'],
        'bonus'    => ['label' => 'Бонус',          'class' => 'is-bonus'],
    ];
}

function acc_status_label(string $status): string
{
    return acc_statuses()[$status]['label'] ?? $status;
}

function acc_status_class(string $status): string
{
    return acc_statuses()[$status]['class'] ?? 'is-pending';
}

function acc_initials(string $name, string $email = ''): string
{
    $name = trim($name);
    if ($name === '') {
        $name = $email !== '' ? $email : '?';
    }
    $parts = preg_split('/\s+/u', $name) ?: [];
    $a = mb_substr((string)($parts[0] ?? $name), 0, 1, 'UTF-8');
    $b = isset($parts[1]) ? mb_substr($parts[1], 0, 1, 'UTF-8') : '';
    return mb_strtoupper($a . $b, 'UTF-8');
}

/** Только внутренний адрес — защита от open redirect. */
function acc_safe_next(?string $next, string $fallback = '/account.php'): string
{
    $next = (string)$next;
    if ($next === '' || $next[0] !== '/' || substr($next, 0, 2) === '//' || strpbrk($next, "\r\n") !== false) {
        return $fallback;
    }
    return $next;
}

/** Ссылка на материалы: http(s) или внутренний путь. */
function acc_safe_link(?string $url): string
{
    $url = trim((string)$url);
    if ($url === '') {
        return '';
    }
    if ($url[0] === '/' && substr($url, 0, 2) !== '//') {
        return $url;
    }
    return preg_match('#^https?://#i', $url) ? $url : '';
}

function acc_client_ip(): string
{
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}

/* =====================================================================
   3. FLASH-СООБЩЕНИЯ И CSRF
   ===================================================================== */

function acc_flash(string $type, string $message): void
{
    admin_session();
    $_SESSION['acc_flash'][] = ['type' => $type, 'msg' => $message];
}

/** @return array<int,array{type:string,msg:string}> */
function acc_flashes(): array
{
    admin_session();
    $list = $_SESSION['acc_flash'] ?? [];
    unset($_SESSION['acc_flash']);
    return is_array($list) ? $list : [];
}

function acc_csrf_field(): string
{
    return csrf_field();
}

function acc_csrf_ok(): bool
{
    admin_session();
    return isset($_POST['csrf'], $_SESSION['csrf'])
        && hash_equals((string)$_SESSION['csrf'], (string)$_POST['csrf']);
}

/* =====================================================================
   4. ПОЛЬЗОВАТЕЛИ И СЕССИЯ
   ===================================================================== */

function acc_user_by_id(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM account_users WHERE id = ? LIMIT 1');
    $st->execute([$id]);
    $user = $st->fetch();
    return $user ?: null;
}

function acc_user_by_email(string $email): ?array
{
    $st = db()->prepare('SELECT * FROM account_users WHERE email = ? LIMIT 1');
    $st->execute([mb_strtolower(trim($email), 'UTF-8')]);
    $user = $st->fetch();
    return $user ?: null;
}

function acc_user(): ?array
{
    static $loaded = false;
    static $user = null;
    if ($loaded) {
        return $user;
    }
    $loaded = true;

    // Не создаём сессию для анонимных посетителей: без cookie сессии
    // пользователь точно не авторизован. Страницы, которым сессия нужна
    // (формы, CSRF, личный кабинет), стартуют её сами — это убирает
    // лишний Set-Cookie и запрет кэширования с публичных страниц.
    if (session_status() !== PHP_SESSION_ACTIVE && empty($_COOKIE['aura_admin'])) {
        return null;
    }

    admin_session();
    $uid = (int)($_SESSION['acc_uid'] ?? 0);
    if ($uid <= 0) {
        return null;
    }

    $row = acc_user_by_id($uid);
    if ($row && (int)$row['status'] === 1) {
        // Админка через профиль: если сняли роль разработчика или роль
        // команды с разделами — доступ отзывается сразу (резервный пароль не трогаем).
        if (!empty($_SESSION['admin_via_acc']) && !acc_has_admin_access($row)) {
            unset($_SESSION['admin'], $_SESSION['admin_via_acc']);
        }
        $user = $row;
        return $user;
    }

    unset($_SESSION['acc_uid'], $_SESSION['admin'], $_SESSION['admin_via_acc']);
    return null;
}

function acc_is_user(): bool
{
    return acc_user() !== null;
}

function acc_require_user(): array
{
    $user = acc_user();
    if ($user) {
        return $user;
    }
    $next = acc_safe_next((string)($_SERVER['REQUEST_URI'] ?? '/account.php'));
    acc_flash('info', 'Войдите в аккаунт — иначе кабинет не открыть.');
    redirect('/login?next=' . urlencode($next));
    return [];
}

function acc_is_dev(?array $user = null): bool
{
    $user ??= acc_user();
    return $user !== null
        && (int)$user['status'] === 1
        && (string)($user['role'] ?? '') === 'dev';
}

/**
 * Вход уже проверенного пользователя.
 * Разработчик и сотрудники с ролью автоматически получают вход
 * в админ-панель: разработчику — все разделы, роли — разрешённые.
 */
function acc_login_user(array $user): void
{
    admin_session();
    session_regenerate_id(true);

    $_SESSION['acc_uid'] = (int)$user['id'];
    unset($_SESSION['csrf']);

    if (acc_has_admin_access($user)) {
        $_SESSION['admin'] = true;
        $_SESSION['admin_via_acc'] = true;
    }

    db()->prepare('UPDATE account_users SET last_login_at = ? WHERE id = ?')
        ->execute([date('Y-m-d H:i:s'), (int)$user['id']]);

    acc_event('login_ok', (int)$user['id'], (string)$user['email']);
}

function acc_logout_user(): void
{
    admin_session();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], (bool)$p['secure'], (bool)$p['httponly']);
    }
    session_destroy();
}

/* =====================================================================
   5. СОБЫТИЯ И ЗАЩИТА ОТ ПОДБОРА
   ===================================================================== */

function acc_event(string $kind, ?int $userId = null, string $email = ''): void
{
    try {
        db()->prepare('INSERT INTO account_events (kind, user_id, email, ip, created_at) VALUES (?,?,?,?,?)')
            ->execute([$kind, $userId, mb_substr($email, 0, 190, 'UTF-8'), acc_client_ip(), date('Y-m-d H:i:s')]);

        if (random_int(1, 100) === 1) {
            db()->prepare('DELETE FROM account_events WHERE created_at < ?')
                ->execute([date('Y-m-d H:i:s', time() - 30 * 86400)]);
        }
    } catch (Throwable $e) {
        // журнал не должен ломать вход
    }
}

/** Секунд до конца блокировки после серии неудачных попыток. */
function acc_lock_seconds(string $email, string $ip): int
{
    try {
        $since = date('Y-m-d H:i:s', time() - 900);
        $st = db()->prepare(
            "SELECT COUNT(*) AS cnt, MAX(created_at) AS last_at FROM account_events
             WHERE kind = 'login_fail' AND created_at >= ? AND (email = ? OR ip = ?)"
        );
        $st->execute([$since, mb_strtolower(trim($email), 'UTF-8'), $ip]);
        $row = $st->fetch() ?: ['cnt' => 0, 'last_at' => null];
        if ((int)$row['cnt'] >= 6 && $row['last_at']) {
            $until = strtotime((string)$row['last_at']) + 900;
            return max(0, $until - time());
        }
    } catch (Throwable $e) {
    }
    return 0;
}

function acc_count_events(string $kind, string $ip, int $minutes = 60): int
{
    try {
        $st = db()->prepare('SELECT COUNT(*) FROM account_events WHERE kind = ? AND ip = ? AND created_at >= ?');
        $st->execute([$kind, $ip, date('Y-m-d H:i:s', time() - $minutes * 60)]);
        return (int)$st->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

/* =====================================================================
   6. РЕГИСТРАЦИЯ И ВХОД
   ===================================================================== */

/**
 * @return array{ok:bool,errors:array<string,string>,user:?array}
 */
function acc_register(array $in): array
{
    $errors = [];
    $name   = trim(preg_replace('/\s+/u', ' ', (string)($in['name'] ?? '')) ?? '');
    $email  = mb_strtolower(trim((string)($in['email'] ?? '')), 'UTF-8');
    $pass   = (string)($in['password'] ?? '');
    $pass2  = (string)($in['password2'] ?? '');
    $agree  = !empty($in['agree']);

    if (mb_strlen($name, 'UTF-8') < 2) {
        $errors['name'] = 'Укажите имя — хотя бы 2 символа.';
    } elseif (mb_strlen($name, 'UTF-8') > 60) {
        $errors['name'] = 'Имя слишком длинное — до 60 символов.';
    }

    if ($email === '' || mb_strlen($email, 'UTF-8') > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Проверьте адрес почты — похоже, там опечатка.';
    } elseif (acc_user_by_email($email)) {
        $errors['email'] = 'Такой адрес уже зарегистрирован. Попробуйте войти.';
    }

    if (mb_strlen($pass, 'UTF-8') < 8) {
        $errors['password'] = 'Пароль — минимум 8 символов.';
    } elseif (mb_strlen($pass, 'UTF-8') > 72) {
        $errors['password'] = 'Пароль слишком длинный — максимум 72 символа.';
    }

    if ($pass !== $pass2) {
        $errors['password2'] = 'Пароли не совпадают.';
    }

    if (!$agree) {
        $errors['agree'] = 'Нужно согласие с политикой конфиденциальности.';
    }

    if ($errors) {
        return ['ok' => false, 'errors' => $errors, 'user' => null];
    }

    try {
        db()->prepare(
            'INSERT INTO account_users (email, name, pass_hash, status, role, created_at, email_verified) VALUES (?,?,?,?,?,?,?)'
        )->execute([$email, $name, password_hash($pass, PASSWORD_DEFAULT), 1, 'user', date('Y-m-d H:i:s'), acc_mail_verify_on() ? 0 : 1]);
    } catch (PDOException $e) {
        if ((string)$e->getCode() === '23000' || stripos($e->getMessage(), 'UNIQUE') !== false) {
            return ['ok' => false, 'errors' => ['email' => 'Такой адрес уже зарегистрирован. Попробуйте войти.'], 'user' => null];
        }
        throw $e;
    }

    $user = acc_user_by_id((int)db()->lastInsertId());
    acc_event('register', $user ? (int)$user['id'] : null, $email);

    return ['ok' => true, 'errors' => [], 'user' => $user];
}

/**
 * @return array{ok:bool,error:string,user:?array}
 */
function acc_attempt(string $email, string $password): array
{
    $email = mb_strtolower(trim($email), 'UTF-8');
    $ip    = acc_client_ip();

    $wait = acc_lock_seconds($email, $ip);
    if ($wait > 0) {
        return ['ok' => false, 'error' => 'Слишком много попыток. Попробуйте через ' . (int)ceil($wait / 60) . ' мин.', 'user' => null];
    }

    $user = acc_user_by_email($email);

    if (!$user || !password_verify($password, (string)$user['pass_hash'])) {
        acc_event('login_fail', $user ? (int)$user['id'] : null, $email);
        return ['ok' => false, 'error' => 'Неверная почта или пароль.', 'user' => null];
    }

    if ((int)$user['status'] !== 1) {
        acc_event('login_blocked', (int)$user['id'], $email);
        return ['ok' => false, 'error' => 'Аккаунт заблокирован. Напишите мне — разберёмся.', 'user' => null];
    }

    if ((int)($user['email_verified'] ?? 1) === 0) {
        return ['ok' => false, 'error' => 'Почта ещё не подтверждена.', 'user' => $user, 'unverified' => true];
    }

    if (password_needs_rehash((string)$user['pass_hash'], PASSWORD_DEFAULT)) {
        db()->prepare('UPDATE account_users SET pass_hash = ? WHERE id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), (int)$user['id']]);
    }

    return ['ok' => true, 'error' => '', 'user' => $user];
}

/* =====================================================================
   7. ПОКУПКИ
   ===================================================================== */

/** @return array<int,array> */
function acc_purchases_of(int $userId): array
{
    $st = db()->prepare('SELECT * FROM account_purchases WHERE user_id = ? ORDER BY purchased_at DESC, id DESC');
    $st->execute([$userId]);
    return $st->fetchAll();
}

/** @return array{count:int,total:float,last:string} */
function acc_purchase_stats(int $userId): array
{
    $st = db()->prepare(
        "SELECT COUNT(*) AS cnt,
                COALESCE(SUM(CASE WHEN status IN ('paid','bonus') THEN amount ELSE 0 END), 0) AS total,
                MAX(purchased_at) AS last_at
         FROM account_purchases WHERE user_id = ?"
    );
    $st->execute([$userId]);
    $row = $st->fetch() ?: ['cnt' => 0, 'total' => 0, 'last_at' => ''];
    return [
        'count' => (int)$row['cnt'],
        'total' => (float)$row['total'],
        'last'  => (string)($row['last_at'] ?? ''),
    ];
}

/**
 * Общая проверка полей покупки (добавление и редактирование).
 * @return array{0:array<string,mixed>,1:array<int,string>}
 */
function acc_purchase_fields(array $in): array
{
    $errors = [];

    $title = trim((string)($in['title'] ?? ''));
    if ($title === '') {
        $errors[] = 'Укажите название покупки.';
    } elseif (mb_strlen($title, 'UTF-8') > 190) {
        $errors[] = 'Название — до 190 символов.';
    }

    $amount = acc_money_parse((string)($in['amount'] ?? '0'));
    if ($amount === null) {
        $errors[] = 'Сумма должна быть числом, например 2990 или 2990,50.';
    }

    $status = (string)($in['status'] ?? 'paid');
    if (!isset(acc_statuses()[$status])) {
        $status = 'paid';
    }

    $date = trim((string)($in['purchased_at'] ?? ''));
    $dt   = DateTime::createFromFormat('Y-m-d', $date);
    if (!$dt || $dt->format('Y-m-d') !== $date) {
        $date = date('Y-m-d');
    }

    $order = trim((string)($in['order_no'] ?? ''));
    if (mb_strlen($order, 'UTF-8') > 64) {
        $errors[] = 'Номер заказа — до 64 символов.';
    }

    $access = acc_safe_link((string)($in['access_url'] ?? ''));
    if (trim((string)($in['access_url'] ?? '')) !== '' && $access === '') {
        $errors[] = 'Ссылка на материалы должна начинаться с https:// или /.';
    }

    $details = trim((string)($in['details'] ?? ''));
    if (mb_strlen($details, 'UTF-8') > 5000) {
        $errors[] = 'Комментарий — до 5000 символов.';
    }

    $install = trim((string)($in['install_note'] ?? ''));
    if (mb_strlen($install, 'UTF-8') > 5000) {
        $errors[] = 'Инструкция по установке — до 5000 символов.';
    }

    $contractId = (int)($in['contract_id'] ?? 0);
    if ($contractId < 0) {
        $contractId = 0;
    }
    if ($contractId > 0 && function_exists('ctr_find') && !ctr_find($contractId)) {
        $errors[] = 'Выбранный договор не найден — создайте его в разделе «Договора».';
    }

    return [[
        'title'        => $title,
        'details'      => $details === '' ? null : $details,
        'amount'       => $amount,
        'status'       => $status,
        'order_no'     => $order,
        'access_url'   => $access,
        'install_note' => $install === '' ? null : $install,
        'contract_id'  => $contractId > 0 ? $contractId : null,
        'purchased_at' => $date,
    ], $errors];
}

/** @return array{ok:bool,errors:array<int,string>,id:int,warning:string} */
function acc_purchase_add(array $in): array
{
    $userQuery = trim((string)($in['user'] ?? ''));
    $user      = acc_find_user($userQuery);

    $errors = [];
    if (!$user) {
        $errors[] = 'Пользователь не найден. Проверьте ID или email.';
    }

    [$data, $fieldErrors] = acc_purchase_fields($in);
    $errors = array_merge($errors, $fieldErrors);

    if ($errors || !$user) {
        return ['ok' => false, 'errors' => $errors, 'id' => 0, 'warning' => ''];
    }

    $core = [
        (int)$user['id'],
        $data['title'],
        $data['details'],
        $data['amount'],
        $data['status'],
        $data['order_no'],
        $data['access_url'],
    ];
    $tail = [$data['purchased_at'], date('Y-m-d H:i:s')];

    $exec = acc_purchase_exec(
        'INSERT INTO account_purchases (user_id, title, details, amount, status, order_no, access_url, install_note, contract_id, purchased_at, created_at)
         VALUES (?,?,?,?,?,?,?,?,?,?,?)',
        array_merge($core, [$data['install_note'], $data['contract_id']], $tail),
        'INSERT INTO account_purchases (user_id, title, details, amount, status, order_no, access_url, purchased_at, created_at)
         VALUES (?,?,?,?,?,?,?,?,?)',
        array_merge($core, $tail)
    );
    if (!$exec['ok']) {
        return ['ok' => false, 'errors' => [$exec['error']], 'id' => 0, 'warning' => ''];
    }

    $id = (int)db()->lastInsertId();
    acc_event('purchase_add', (int)$user['id'], (string)$user['email']);

    return ['ok' => true, 'errors' => [], 'id' => $id, 'warning' => $exec['warning']];
}

/** Покупка по ID — для редактирования в админке. */
function acc_purchase_find(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM account_purchases WHERE id = ? LIMIT 1');
    $st->execute([$id]);
    $p = $st->fetch();
    return $p ?: null;
}

/** @return array{ok:bool,errors:array<int,string>,warning:string} */
function acc_purchase_update(int $id, array $in): array
{
    $purchase = acc_purchase_find($id);
    if (!$purchase) {
        return ['ok' => false, 'errors' => ['Покупка не найдена.'], 'warning' => ''];
    }

    [$data, $errors] = acc_purchase_fields($in);
    if ($errors) {
        return ['ok' => false, 'errors' => $errors, 'warning' => ''];
    }

    $core = [
        $data['title'],
        $data['details'],
        $data['amount'],
        $data['status'],
        $data['order_no'],
        $data['access_url'],
    ];

    $exec = acc_purchase_exec(
        'UPDATE account_purchases
         SET title = ?, details = ?, amount = ?, status = ?, order_no = ?, access_url = ?, install_note = ?, contract_id = ?, purchased_at = ?
         WHERE id = ?',
        array_merge($core, [$data['install_note'], $data['contract_id'], $data['purchased_at'], $id]),
        'UPDATE account_purchases
         SET title = ?, details = ?, amount = ?, status = ?, order_no = ?, access_url = ?, purchased_at = ?
         WHERE id = ?',
        array_merge($core, [$data['purchased_at'], $id])
    );
    if (!$exec['ok']) {
        return ['ok' => false, 'errors' => [$exec['error']], 'warning' => ''];
    }

    return ['ok' => true, 'errors' => [], 'warning' => $exec['warning']];
}

function acc_purchase_delete(int $id): void
{
    db()->prepare('DELETE FROM account_purchases WHERE id = ?')->execute([$id]);
}

function acc_purchase_set_status(int $id, string $status): void
{
    if (!isset(acc_statuses()[$status])) {
        return;
    }
    db()->prepare('UPDATE account_purchases SET status = ? WHERE id = ?')->execute([$status, $id]);
}

/* =====================================================================
   8. АДМИН-ПАНЕЛЬ
   ===================================================================== */

function acc_find_user(string $query): ?array
{
    $query = trim($query);
    if ($query === '') {
        return null;
    }
    if (ctype_digit($query)) {
        return acc_user_by_id((int)$query);
    }
    return acc_user_by_email($query);
}

/** @return array<int,array> */
function acc_users(?string $q = null, int $limit = 300): array
{
    $limit = max(1, min(1000, $limit));
    $sql = "SELECT u.*,
                   (SELECT COUNT(*) FROM account_purchases p WHERE p.user_id = u.id) AS purchases_count,
                   (SELECT COALESCE(SUM(p.amount),0) FROM account_purchases p
                     WHERE p.user_id = u.id AND p.status IN ('paid','bonus')) AS purchases_total
            FROM account_users u";
    $q = trim((string)$q);
    if ($q === '') {
        return db()->query($sql . ' ORDER BY u.id DESC LIMIT ' . $limit)->fetchAll();
    }

    $like = '%' . $q . '%';
    if (ctype_digit($q)) {
        $st = db()->prepare($sql . ' WHERE u.id = ? OR u.email LIKE ? OR u.name LIKE ? ORDER BY u.id DESC LIMIT ' . $limit);
        $st->execute([(int)$q, $like, $like]);
    } else {
        $st = db()->prepare($sql . ' WHERE u.email LIKE ? OR u.name LIKE ? ORDER BY u.id DESC LIMIT ' . $limit);
        $st->execute([$like, $like]);
    }
    return $st->fetchAll();
}

function acc_users_count(): int
{
    return (int)db()->query('SELECT COUNT(*) FROM account_users')->fetchColumn();
}

function acc_purchases_count(): int
{
    return (int)db()->query('SELECT COUNT(*) FROM account_purchases')->fetchColumn();
}

function acc_revenue_total(): float
{
    return (float)db()->query(
        "SELECT COALESCE(SUM(amount),0) FROM account_purchases WHERE status IN ('paid','bonus')"
    )->fetchColumn();
}

function acc_dev_user(): ?array
{
    $st = db()->query("SELECT * FROM account_users WHERE role = 'dev' ORDER BY id ASC LIMIT 1");
    $user = $st->fetch();
    return $user ?: null;
}

/** Назначить профиль разработчика (он всегда один). */
function acc_set_dev(int $userId): bool
{
    $user = acc_user_by_id($userId);
    if (!$user) {
        return false;
    }
    db()->exec("UPDATE account_users SET role = 'user' WHERE role = 'dev'");
    db()->prepare("UPDATE account_users SET role = 'dev', status = 1, role_id = NULL WHERE id = ?")->execute([$userId]);
    return true;
}

function acc_clear_dev(): void
{
    db()->exec("UPDATE account_users SET role = 'user' WHERE role = 'dev'");
}

function acc_user_set_status(int $userId, int $status): void
{
    db()->prepare('UPDATE account_users SET status = ? WHERE id = ?')->execute([$status === 1 ? 1 : 0, $userId]);
}

function acc_user_delete(int $userId): void
{
    db()->prepare('DELETE FROM account_purchases WHERE user_id = ?')->execute([$userId]);
    db()->prepare('DELETE FROM account_events WHERE user_id = ?')->execute([$userId]);
    db()->prepare('DELETE FROM account_users WHERE id = ?')->execute([$userId]);
}

function acc_user_update(int $userId, string $name, string $email, string $bizType = '', string $inn = ''): array
{
    $errors = [];
    $name   = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
    $email  = mb_strtolower(trim($email), 'UTF-8');
    $bizType = trim($bizType);
    $inn     = preg_replace('/[\s\-]/', '', trim($inn)) ?? '';

    if ($bizType !== '' && !isset(acc_biz_labels()[$bizType])) {
        $errors[] = 'Неизвестный статус клиента.';
    }
    if ($inn !== '' && !preg_match('/^(\d{10}|\d{12})$/', $inn)) {
        $errors[] = 'ИНН — это 10 цифр (ООО) или 12 цифр (ИП и физлицо).';
    }

    if (mb_strlen($name, 'UTF-8') < 2 || mb_strlen($name, 'UTF-8') > 60) {
        $errors[] = 'Имя — от 2 до 60 символов.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email, 'UTF-8') > 190) {
        $errors[] = 'Проверьте адрес почты.';
    } else {
        $st = db()->prepare('SELECT id FROM account_users WHERE email = ? AND id <> ?');
        $st->execute([$email, $userId]);
        if ($st->fetchColumn()) {
            $errors[] = 'Этот email уже занят другим пользователем.';
        }
    }

    if ($errors) {
        return [false, $errors];
    }

    db()->prepare('UPDATE account_users SET name = ?, email = ?, biz_type = ?, inn = ? WHERE id = ?')
        ->execute([$name, $email, $bizType !== '' ? $bizType : null, $inn !== '' ? $inn : null, $userId]);
    return [true, []];
}

function acc_reset_password(int $userId): string
{
    $alphabet = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $max = strlen($alphabet) - 1;
    $plain = '';
    for ($i = 0; $i < 10; $i++) {
        $plain .= $alphabet[random_int(0, $max)];
    }
    db()->prepare('UPDATE account_users SET pass_hash = ? WHERE id = ?')
        ->execute([password_hash($plain, PASSWORD_DEFAULT), $userId]);
    return $plain;
}

function acc_change_password(int $userId, string $current, string $new, string $repeat): array
{
    $user = acc_user_by_id($userId);
    if (!$user || !password_verify($current, (string)$user['pass_hash'])) {
        return [false, 'Текущий пароль не подошёл.'];
    }
    if (mb_strlen($new, 'UTF-8') < 8) {
        return [false, 'Новый пароль — минимум 8 символов.'];
    }
    if (mb_strlen($new, 'UTF-8') > 72) {
        return [false, 'Новый пароль слишком длинный.'];
    }
    if ($new !== $repeat) {
        return [false, 'Новые пароли не совпадают.'];
    }
    db()->prepare('UPDATE account_users SET pass_hash = ? WHERE id = ?')
        ->execute([password_hash($new, PASSWORD_DEFAULT), $userId]);
    return [true, ''];
}

/* =====================================================================
   ПОДТВЕРЖДЕНИЕ ПОЧТЫ (SMTP-код / ссылка)
   ===================================================================== */

require_once __DIR__ . '/mailer.php';

function acc_verify_schema(): void
{
    if (acc_setting('accounts_verify_schema', '0') === '1') {
        return;
    }
    foreach ([
        'ALTER TABLE account_users ADD COLUMN email_verified INTEGER NOT NULL DEFAULT 1',
        'ALTER TABLE account_users ADD COLUMN verify_code TEXT NULL',
        'ALTER TABLE account_users ADD COLUMN verify_token TEXT NULL',
        'ALTER TABLE account_users ADD COLUMN verify_sent_at TEXT NULL',
    ] as $sql) {
        try { db()->exec($sql); } catch (PDOException $e) { /* колонка уже есть */ }
    }
    set_setting('accounts_verify_schema', '1');
}

function acc_mail_verify_on(): bool
{
    return mail_smtp_on();
}

/**
 * Новый код + ссылка, письмо пользователю. Возвращает [ok, error].
 * @return array{0:bool,1:string}
 */
function acc_send_verify(array $user): array
{
    $sent = strtotime((string)($user['verify_sent_at'] ?? '')) ?: 0;
    if ($sent > time() - 60) {
        return [false, 'Письмо уже отправлено — подождите минуту и попробуйте снова.'];
    }
    $code  = (string)random_int(100000, 999999);
    $token = bin2hex(random_bytes(24));
    db()->prepare('UPDATE account_users SET verify_code = ?, verify_token = ?, verify_sent_at = ? WHERE id = ?')
        ->execute([$code, $token, date('Y-m-d H:i:s'), (int)$user['id']]);
    $link = rtrim((string)cfg()['site_url'], '/') . '/verify.php?token=' . $token;
    [$ok, $err] = smtp_send(
        (string)$user['email'],
        'Код подтверждения — ' . (string)(cfg()['brand'] ?? 'aura•sites'),
        verify_mail_html((string)$user['name'], $code, $link)
    );
    if ($ok) {
        acc_event('verify_send', (int)$user['id'], (string)$user['email']);
    }
    return [$ok, $ok ? '' : 'Не удалось отправить письмо: ' . $err];
}

function acc_mark_verified(int $userId): void
{
    db()->prepare('UPDATE account_users SET email_verified = 1, verify_code = NULL, verify_token = NULL WHERE id = ?')
        ->execute([$userId]);
}


/* =====================================================================
   СБРОС ПАРОЛЯ ПО ССЫЛКЕ ИЗ ПИСЬМА
   ===================================================================== */

function acc_reset_schema(): void
{
    if (acc_setting('accounts_reset_schema', '0') === '1') {
        return;
    }
    foreach ([
        'ALTER TABLE account_users ADD COLUMN reset_token TEXT NULL',
        'ALTER TABLE account_users ADD COLUMN reset_sent_at TEXT NULL',
    ] as $sql) {
        try { db()->exec($sql); } catch (PDOException $e) { /* колонка уже есть */ }
    }
    set_setting('accounts_reset_schema', '1');
}

/** @return array{0:bool,1:string} */
function acc_send_reset(array $user): array
{
    $sent = strtotime((string)($user['reset_sent_at'] ?? '')) ?: 0;
    if ($sent > time() - 60) {
        return [false, 'Письмо уже отправлено — подождите минуту и попробуйте снова.'];
    }
    $token = bin2hex(random_bytes(24));
    db()->prepare('UPDATE account_users SET reset_token = ?, reset_sent_at = ? WHERE id = ?')
        ->execute([$token, date('Y-m-d H:i:s'), (int)$user['id']]);
    $link = rtrim((string)cfg()['site_url'], '/') . '/reset.php?token=' . $token;
    [$ok, $err] = smtp_send(
        (string)$user['email'],
        'Сброс пароля — ' . (string)(cfg()['brand'] ?? 'aura•sites'),
        reset_mail_html((string)$user['name'], $link)
    );
    if ($ok) {
        acc_event('reset_send', (int)$user['id'], (string)$user['email']);
    }
    return [$ok, $ok ? '' : 'Не удалось отправить письмо: ' . $err];
}

function acc_reset_by_token(string $token): ?array
{
    if ($token === '' || strlen($token) > 64) {
        return null;
    }
    $st = db()->prepare('SELECT * FROM account_users WHERE reset_token = ? LIMIT 1');
    $st->execute([$token]);
    $u = $st->fetch();
    if (!$u || strtotime((string)$u['reset_sent_at']) < time() - 1800) {
        return null;
    }
    return $u;
}

function acc_set_new_password(int $userId, string $pass): void
{
    db()->prepare('UPDATE account_users SET pass_hash = ?, reset_token = NULL, email_verified = 1 WHERE id = ?')
        ->execute([password_hash($pass, PASSWORD_DEFAULT), $userId]);
}

/* =====================================================================
   НАСТРОЙКИ ПРОФИЛЯ: АВАТАР, ИМЯ, СМЕНА ПОЧТЫ ПО КОДУ (settings_lk.php)
   ===================================================================== */

function acc_profile_schema(): void
{
    if (acc_setting('accounts_profile_schema', '0') === '1') {
        return;
    }
    foreach ([
        'ALTER TABLE account_users ADD COLUMN avatar TEXT NULL',
        'ALTER TABLE account_users ADD COLUMN email_new TEXT NULL',
        'ALTER TABLE account_users ADD COLUMN email_code TEXT NULL',
        'ALTER TABLE account_users ADD COLUMN email_sent_at TEXT NULL',
    ] as $sql) {
        try { db()->exec($sql); } catch (PDOException $e) { /* колонка уже есть */ }
    }
    acc_set('accounts_profile_schema', '1');
}

/** Адрес загруженного аватара (или '' — показываем инициалы). */
function acc_avatar_url(?array $user): string
{
    $path = trim((string)($user['avatar'] ?? ''));
    if ($path === '' || !preg_match('#^uploads/avatars/[a-f0-9]{16}\.jpg$#', $path)) {
        return '';
    }
    return is_file(dirname(__DIR__) . '/' . $path) ? '/' . $path : '';
}

/** Содержимое кружка-аватара: картинка или инициалы. */
function acc_avatar_inner(array $user): string
{
    $url = acc_avatar_url($user);
    return $url !== ''
        ? '<img src="' . acc_h($url) . '" alt="">'
        : acc_h(acc_initials((string)$user['name'], (string)$user['email']));
}

function acc_avatar_file_delete(string $path): void
{
    if (preg_match('#^uploads/avatars/[a-f0-9]{16}\.jpg$#', $path)) {
        @unlink(dirname(__DIR__) . '/' . $path);
    }
}

/**
 * Загрузка аватара: квадрат по центру, сжатие до 320×320 JPG (~20–40 КБ).
 * Перекодирование через GD заодно убирает любой посторонний код в файле.
 * @return array{0:bool,1:string}
 */
function acc_avatar_save(int $userId, array $f): array
{
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return [false, 'Выберите файл с фотографией.'];
    }
    if ((int)$f['error'] !== UPLOAD_ERR_OK) {
        return [false, 'Файл не загрузился (код ' . (int)$f['error'] . '). Попробуйте фото поменьше.'];
    }
    $maxMb = (int)(cfg()['upload_max_mb'] ?? 6);
    if ((int)$f['size'] > $maxMb * 1024 * 1024) {
        return [false, "Файл больше {$maxMb} МБ."];
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file((string)$f['tmp_name']);
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)
        || @getimagesize((string)$f['tmp_name']) === false) {
        return [false, 'Можно загружать JPG, PNG, WEBP или GIF.'];
    }
    if (!function_exists('imagecreatefromstring')) {
        return [false, 'На сервере нет библиотеки GD — не могу сжать фото.'];
    }
    $im = @imagecreatefromstring((string)file_get_contents((string)$f['tmp_name']));
    if ($im === false) {
        return [false, 'Не удалось прочитать изображение.'];
    }
    $w = imagesx($im);
    $h = imagesy($im);
    $side = min($w, $h);
    $sq = imagecrop($im, ['x' => (int)(($w - $side) / 2), 'y' => (int)(($h - $side) / 2), 'width' => $side, 'height' => $side]);
    imagedestroy($im);
    if ($sq === false) {
        return [false, 'Не удалось обработать изображение.'];
    }
    $out = imagecreatetruecolor(320, 320);
    $bg  = imagecolorallocate($out, 255, 255, 255);
    imagefill($out, 0, 0, $bg);
    imagecopyresampled($out, $sq, 0, 0, 0, 0, 320, 320, $side, $side);
    imagedestroy($sq);

    $dir = dirname(__DIR__) . '/uploads/avatars';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $name = bin2hex(random_bytes(8)) . '.jpg';
    $ok = imagejpeg($out, $dir . '/' . $name, 85);
    imagedestroy($out);
    if (!$ok) {
        return [false, 'Не удалось сохранить файл. Проверьте права на папку uploads.'];
    }

    $user = acc_user_by_id($userId);
    acc_avatar_file_delete((string)($user['avatar'] ?? ''));
    db()->prepare('UPDATE account_users SET avatar = ? WHERE id = ?')
        ->execute(['uploads/avatars/' . $name, $userId]);
    acc_event('avatar_update', $userId, (string)($user['email'] ?? ''));
    return [true, ''];
}

function acc_avatar_remove(int $userId): void
{
    $user = acc_user_by_id($userId);
    acc_avatar_file_delete((string)($user['avatar'] ?? ''));
    db()->prepare('UPDATE account_users SET avatar = NULL WHERE id = ?')->execute([$userId]);
}

/** @return array{0:bool,1:array<int,string>} */
function acc_name_update(int $userId, string $name): array
{
    $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
    if (mb_strlen($name, 'UTF-8') < 2 || mb_strlen($name, 'UTF-8') > 60) {
        return [false, ['Имя — от 2 до 60 символов.']];
    }
    db()->prepare('UPDATE account_users SET name = ? WHERE id = ?')->execute([$name, $userId]);
    return [true, []];
}

/**
 * Шаг 1 смены почты: проверка + код на НОВЫЙ адрес.
 * Возвращает [ok, error, applied] — applied=true, если почта уже изменена
 * (SMTP не настроен — как при регистрации, подтверждение не требуется).
 * @return array{0:bool,1:string,2:bool}
 */
function acc_email_change_start(array $user, string $newEmail): array
{
    $email = mb_strtolower(trim($newEmail), 'UTF-8');
    if ($email === '' || mb_strlen($email, 'UTF-8') > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return [false, 'Проверьте адрес почты — похоже, там опечатка.', false];
    }
    if ($email === mb_strtolower(trim((string)$user['email']), 'UTF-8')) {
        return [false, 'Это ваша текущая почта — менять нечего.', false];
    }
    $st = db()->prepare('SELECT id FROM account_users WHERE email = ? AND id <> ?');
    $st->execute([$email, (int)$user['id']]);
    if ($st->fetchColumn()) {
        return [false, 'Этот email уже занят другим пользователем.', false];
    }

    if (!acc_mail_verify_on()) {
        db()->prepare('UPDATE account_users SET email = ?, email_new = NULL, email_code = NULL, email_sent_at = NULL WHERE id = ?')
            ->execute([$email, (int)$user['id']]);
        acc_event('email_change', (int)$user['id'], $email);
        return [true, '', true];
    }

    $sent = strtotime((string)($user['email_sent_at'] ?? '')) ?: 0;
    if ($sent > time() - 60) {
        return [false, 'Письмо уже отправлено — подождите минуту и попробуйте снова.', false];
    }
    if (acc_count_events('email_change_send', acc_client_ip(), 60) >= 5) {
        return [false, 'Слишком много писем за час. Попробуйте позже.', false];
    }
    $code = (string)random_int(100000, 999999);
    [$ok, $err] = smtp_send(
        $email,
        'Код смены почты — ' . (string)(cfg()['brand'] ?? 'aura•sites'),
        email_change_mail_html((string)$user['name'], $code)
    );
    if (!$ok) {
        return [false, 'Не удалось отправить письмо: ' . $err, false];
    }
    db()->prepare('UPDATE account_users SET email_new = ?, email_code = ?, email_sent_at = ? WHERE id = ?')
        ->execute([$email, $code, date('Y-m-d H:i:s'), (int)$user['id']]);
    acc_event('email_change_send', (int)$user['id'], $email);
    return [true, '', false];
}

/**
 * Шаг 2: проверка кода и применение новой почты.
 * @return array{0:bool,1:string}
 */
function acc_email_change_confirm(array $user, string $code): array
{
    $pending = mb_strtolower(trim((string)($user['email_new'] ?? '')), 'UTF-8');
    $code    = preg_replace('/\D/', '', $code) ?? '';
    if ($pending === '') {
        return [false, 'Смена почты не начиналась — укажите новый адрес заново.'];
    }
    if (strlen($code) !== 6) {
        return [false, 'Введите 6 цифр из письма.'];
    }
    $sent = strtotime((string)($user['email_sent_at'] ?? '')) ?: 0;
    if ($sent < time() - 1800) {
        return [false, 'Код устарел — запросите новый.'];
    }
    if (!hash_equals((string)($user['email_code'] ?? ''), $code)) {
        return [false, 'Код не совпадает. Проверьте письмо ещё раз.'];
    }
    $st = db()->prepare('SELECT id FROM account_users WHERE email = ? AND id <> ?');
    $st->execute([$pending, (int)$user['id']]);
    if ($st->fetchColumn()) {
        return [false, 'Этот email уже занят другим пользователем.'];
    }
    db()->prepare('UPDATE account_users SET email = ?, email_new = NULL, email_code = NULL, email_sent_at = NULL, email_verified = 1 WHERE id = ?')
        ->execute([$pending, (int)$user['id']]);
    acc_event('email_change', (int)$user['id'], $pending);
    return [true, ''];
}

function acc_email_change_cancel(int $userId): void
{
    db()->prepare('UPDATE account_users SET email_new = NULL, email_code = NULL, email_sent_at = NULL WHERE id = ?')
        ->execute([$userId]);
}

/* =====================================================================
   БЕЙДЖИ КЛИЕНТА: СТАТУС (ИП / ООО / ФИЗЛИЦО) И ИНН
   ===================================================================== */

function acc_badges_schema(): void
{
    if (acc_setting('accounts_badges_schema', '0') === '1') {
        return;
    }
    foreach ([
        'ALTER TABLE account_users ADD COLUMN biz_type TEXT NULL',
        'ALTER TABLE account_users ADD COLUMN inn TEXT NULL',
    ] as $sql) {
        try { db()->exec($sql); } catch (PDOException $e) { /* колонка уже есть */ }
    }
    acc_set('accounts_badges_schema', '1');
}

/* =====================================================================
   МАТЕРИАЛЫ ПОКУПКИ: ИНСТРУКЦИЯ ПО УСТАНОВКЕ И ДОГОВОР
   ===================================================================== */

/**
 * Список отсутствующих колонок материалов в account_purchases.
 * @return array<int,string>
 */
function acc_purchases_missing_columns(): array
{
    $have = [];
    if (db_driver() === 'sqlite') {
        foreach (db()->query('PRAGMA table_info(account_purchases)')->fetchAll() as $c) {
            $have[] = (string)$c['name'];
        }
    } else {
        foreach (db()->query('SHOW COLUMNS FROM account_purchases')->fetchAll() as $c) {
            $have[] = (string)$c['Field'];
        }
    }
    return array_values(array_diff(['install_note', 'contract_id'], $have));
}

function acc_materials_schema(bool $force = false): void
{
    // Флаг v2: старый accounts_materials_schema мог отметиться «выполнено»,
    // даже когда ALTER не сработал (ошибка глоталась) — из-за этого покупки
    // не сохранялись. Теперь отмечаемся только после реальной проверки колонок.
    if (!$force && acc_setting('accounts_materials_schema_v2', '0') === '1') {
        return;
    }
    $alter = [
        'install_note' => 'ALTER TABLE account_purchases ADD COLUMN install_note TEXT NULL',
        'contract_id'  => 'ALTER TABLE account_purchases ADD COLUMN contract_id INTEGER NULL',
    ];
    foreach (acc_purchases_missing_columns() as $col) {
        try { db()->exec($alter[$col]); } catch (PDOException $e) { /* нет права ALTER — попробуем в следующий раз */ }
    }
    if (!acc_purchases_missing_columns()) {
        acc_set('accounts_materials_schema_v2', '1');
    }
}

/**
 * Выполняет INSERT/UPDATE покупки с самопочинкой схемы.
 * Если колонок install_note/contract_id ещё нет — пробует их добавить
 * и повторяет запрос; в крайнем случае сохраняет покупку без них,
 * чтобы сохранение не «срывалось» молча белой страницей.
 * @param array<int,mixed> $params
 * @param array<int,mixed> $legacyParams
 * @return array{ok:bool,error:string,warning:string}
 */
function acc_purchase_exec(string $sql, array $params, string $legacySql, array $legacyParams): array
{
    try {
        db()->prepare($sql)->execute($params);
        return ['ok' => true, 'error' => '', 'warning' => ''];
    } catch (PDOException $e) {
        acc_materials_schema(true);
        try {
            db()->prepare($sql)->execute($params);
            return ['ok' => true, 'error' => '', 'warning' => ''];
        } catch (PDOException $e2) {
            try {
                db()->prepare($legacySql)->execute($legacyParams);
                return ['ok' => true, 'error' => '', 'warning' => 'Покупка сохранена, но «Инструкция» и «Договор» не записаны: в таблице account_purchases не хватает колонок install_note и contract_id. Добавьте их через phpMyAdmin: ALTER TABLE account_purchases ADD COLUMN install_note TEXT NULL, ADD COLUMN contract_id INT NULL — после этого поля заработают.'];
            } catch (PDOException $e3) {
                return ['ok' => false, 'error' => 'Не удалось сохранить покупку в базе: ' . $e3->getMessage(), 'warning' => ''];
            }
        }
    }
}

/** @return array<string,string> */
function acc_biz_labels(): array
{
    return ['ip' => 'ИП', 'ooo' => 'ООО', 'person' => 'Физическое лицо'];
}

/** Бейджи статуса клиента и ИНН для личного кабинета (рядом с ролью). */
function acc_biz_chips(array $user): string
{
    $type = (string)($user['biz_type'] ?? '');
    $inn  = preg_replace('/\D/', '', (string)($user['inn'] ?? '')) ?? '';
    $out  = '';
    if (isset(acc_biz_labels()[$type])) {
        $out .= '<span class="acc-chip acc-chip--biz">' . acc_icon($type === 'person' ? 'user' : 'bag', 14)
            . ' ' . acc_h(acc_biz_labels()[$type]) . '</span>';
    }
    if ($inn !== '') {
        $out .= '<span class="acc-chip acc-chip--inn" title="ИНН">ИНН ' . acc_h($inn)
            . '<button type="button" class="acc-copy" data-copy="' . acc_h($inn) . '" title="Скопировать ИНН" aria-label="Скопировать ИНН">'
            . acc_icon('copy', 13) . '</button></span>';
    }
    return $out;
}

/* Роли команды и доступ к разделам админ-панели. */
require_once __DIR__ . '/roles.php';
