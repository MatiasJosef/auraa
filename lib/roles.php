<?php
declare(strict_types=1);

/**
 * ============================================================
 *  aura•sites — роли команды и доступ к админ-панели
 * ============================================================
 *  Разработчик (role = 'dev') всегда имеет полный доступ.
 *  Произвольные роли («Менеджер», «Контент-менеджер»…) открывают
 *  только те разделы админки, которые отметил разработчик:
 *  админ-панель → «Аккаунты» → вкладка «Роли».
 *
 *  Таблица account_roles и колонка account_users.role_id
 *  создаются автоматически при первом обращении (acc_boot()).
 *  Изменение разделов роли применяется мгновенно — права
 *  проверяются на каждом запросе, а не хранятся в сессии.
 * ============================================================
 */

require_once __DIR__ . '/helpers.php';

/* =====================================================================
   1. СХЕМА
   ===================================================================== */

function acc_roles_schema(): void
{
    if (acc_setting('accounts_roles_schema', '0') === '1') {
        return;
    }

    if (db_driver() === 'sqlite') {
        db()->exec("CREATE TABLE IF NOT EXISTS account_roles (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            sections TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL
        )");
    } else {
        db()->exec("CREATE TABLE IF NOT EXISTS account_roles (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(60) NOT NULL,
            sections TEXT NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    try {
        db()->exec('ALTER TABLE account_users ADD COLUMN role_id INTEGER NULL DEFAULT NULL');
    } catch (PDOException $e) { /* колонка уже есть */ }

    acc_set('accounts_roles_schema', '1');
}

/* =====================================================================
   2. РАЗДЕЛЫ АДМИН-ПАНЕЛИ
   ===================================================================== */

/**
 * Разделы админки, которые можно открыть роли.
 * icon/label — как в боковом меню, file — адрес раздела,
 * hint — пояснение для формы роли.
 * @return array<string,array{icon:string,label:string,hint:string,file:string}>
 */
function admin_sections(): array
{
    return [
        'dash'     => ['icon' => '◧', 'label' => 'Обзор',       'hint' => 'Сводка и переключатель продаж',        'file' => '/admin/'],
        'products' => ['icon' => '▤', 'label' => 'Товары',      'hint' => 'Каталог готовых сайтов',               'file' => '/admin/products.php'],
        'downloads'=> ['icon' => '⤓', 'label' => 'Выдача сайтов','hint' => 'Одноразовые ключи и архивы из /dist',   'file' => '/admin/downloads.php'],
        'orders'   => ['icon' => '✉', 'label' => 'Заказы',      'hint' => 'Заявки и заказы клиентов',             'file' => '/admin/orders.php'],
        'chats'    => ['icon' => '◍', 'label' => 'Чаты',        'hint' => 'Переписка с клиентами по заказам',       'file' => '/admin/chats.php'],
        'livechat' => ['icon' => '✆', 'label' => 'Онлайн-чат', 'hint' => 'Гостевой чат на сайте: диалоги и ответы клиентам', 'file' => '/admin/livechat.php'],
        'contracts'=> ['icon' => '§', 'label' => 'Договора',    'hint' => 'Конструктор договоров продажи/разработки сайтов', 'file' => '/admin/contracts.php'],
        'users'    => ['icon' => '◉', 'label' => 'Аккаунты',    'hint' => 'Пользователи и покупки · без управления ролями', 'file' => '/admin/users.php'],
        'reviews'  => ['icon' => '★', 'label' => 'Отзывы',      'hint' => 'Модерация отзывов',                    'file' => '/admin/reviews.php'],
        'works'    => ['icon' => '▣', 'label' => 'Наши работы', 'hint' => 'Портфолио выполненных работ',          'file' => '/admin/works.php'],
        'stats'    => ['icon' => '◔', 'label' => 'Статистика',  'hint' => 'Посещаемость и события',               'file' => '/admin/stats.php'],
        'guard'    => ['icon' => '⛨', 'label' => 'Защита демо',  'hint' => 'Ключи и шифрование демо-сайтов',       'file' => '/admin/guard.php'],
        'texts'    => ['icon' => '✎', 'label' => 'Тексты сайта','hint' => 'Редактирование текстов витрины',       'file' => '/admin/texts.php'],
        'push'     => ['icon' => '✦', 'label' => 'Уведомления', 'hint' => 'Push на телефон: заявки, чат, готовность купить', 'file' => '/admin/push.php'],
        'vkbot'    => ['icon' => '✆', 'label' => 'VK-бот',      'hint' => 'ИИ-бот в сообщениях сообщества ВКонтакте', 'file' => '/admin/vkbot.php'],
        'settings' => ['icon' => '⚙', 'label' => 'Настройки',   'hint' => 'Параметры сайта · пароль админки — только у разработчика', 'file' => '/admin/settings.php'],
    ];
}

/** Какой раздел за каким файлом админки закреплён (для проверки доступа). */
function admin_section_scripts(): array
{
    return [
        'index.php'    => 'dash',
        'products.php' => 'products',
        'product.php'  => 'products',
        'downloads.php' => 'downloads',
        'orders.php'   => 'orders',
        'order.php'    => 'orders',
        'chats.php'    => 'chats',
        'chat.php'     => 'chats',
        'livechat.php' => 'livechat',
        'livechat-api.php' => 'livechat',
        'contracts.php' => 'contracts',
        'contract.php'  => 'contracts',
        'contract-file.php' => 'contracts',
        'users.php'    => 'users',
        'reviews.php'  => 'reviews',
        'review.php'   => 'reviews',
        'works.php'    => 'works',
        'work.php'     => 'works',
        'stats.php'    => 'stats',
        'guard.php'    => 'guard',
        'guard-demo.php' => 'guard',
        'guard-file.php' => 'guard',
        'texts.php'    => 'texts',
        'push.php'     => 'push',
        'push-api.php' => 'push',
        'vkbot.php'    => 'vkbot',
        'settings.php' => 'settings',
    ];
}

/* =====================================================================
   3. CRUD РОЛЕЙ
   ===================================================================== */

/** @return array<int,array> */
function roles_all(): array
{
    return db()->query('SELECT * FROM account_roles ORDER BY id ASC')->fetchAll();
}

function role_by_id(int $id): ?array
{
    if ($id <= 0) {
        return null;
    }
    $st = db()->prepare('SELECT * FROM account_roles WHERE id = ? LIMIT 1');
    $st->execute([$id]);
    $role = $st->fetch();
    return $role ?: null;
}

/** Разделы роли — только известные ключи, в порядке меню. @return array<int,string> */
function role_sections(array $role): array
{
    $saved = json_decode((string)($role['sections'] ?? ''), true);
    if (!is_array($saved)) {
        return [];
    }
    $out = [];
    foreach (array_keys(admin_sections()) as $key) {
        if (in_array($key, $saved, true)) {
            $out[] = $key;
        }
    }
    return $out;
}

/**
 * Создание (id = 0) или обновление роли.
 * @return array{0:bool,1:array<int,string>,2:int} [ok, errors, id]
 */
function role_save(int $id, string $name, array $sections): array
{
    $errors = [];
    $name   = trim(preg_replace('/\s+/u', ' ', $name) ?? '');

    if (mb_strlen($name, 'UTF-8') < 2 || mb_strlen($name, 'UTF-8') > 40) {
        $errors[] = 'Название роли — от 2 до 40 символов.';
    }

    $clean = [];
    foreach (array_keys(admin_sections()) as $key) {
        if (in_array($key, $sections, true)) {
            $clean[] = $key;
        }
    }
    if (!$clean) {
        $errors[] = 'Отметьте хотя бы один раздел админ-панели.';
    }

    if ($id > 0 && !role_by_id($id)) {
        $errors[] = 'Роль не найдена — возможно, её уже удалили.';
    }

    if ($errors) {
        return [false, $errors, $id];
    }

    $json = json_encode($clean, JSON_UNESCAPED_UNICODE);
    if ($id > 0) {
        db()->prepare('UPDATE account_roles SET name = ?, sections = ? WHERE id = ?')
            ->execute([$name, $json, $id]);
    } else {
        db()->prepare('INSERT INTO account_roles (name, sections, created_at) VALUES (?,?,?)')
            ->execute([$name, $json, date('Y-m-d H:i:s')]);
        $id = (int)db()->lastInsertId();
    }
    return [true, [], $id];
}

/** Удаление роли: участники сразу теряют доступ к админке. */
function role_delete(int $id): void
{
    db()->prepare('UPDATE account_users SET role_id = NULL WHERE role_id = ?')->execute([$id]);
    db()->prepare('DELETE FROM account_roles WHERE id = ?')->execute([$id]);
}

/**
 * Назначить роль пользователю (roleId = 0 — снять).
 * @return array{0:bool,1:string} [ok, error]
 */
function role_assign(int $userId, int $roleId): array
{
    $user = acc_user_by_id($userId);
    if (!$user) {
        return [false, 'Пользователь не найден. Проверьте ID.'];
    }
    if ((string)$user['role'] === 'dev') {
        return [false, 'У разработчика и так полный доступ — роль ему не нужна.'];
    }
    if ($roleId > 0 && !role_by_id($roleId)) {
        return [false, 'Роль не найдена — возможно, её уже удалили.'];
    }
    db()->prepare('UPDATE account_users SET role_id = ? WHERE id = ?')
        ->execute([$roleId > 0 ? $roleId : null, $userId]);
    acc_event($roleId > 0 ? 'role_assign' : 'role_unassign', $userId, (string)$user['email']);
    return [true, ''];
}

function role_users_count(int $roleId): int
{
    $st = db()->prepare('SELECT COUNT(*) FROM account_users WHERE role_id = ?');
    $st->execute([$roleId]);
    return (int)$st->fetchColumn();
}

/** Роль пользователя (null — разработчик или обычный пользователь без роли). */
function acc_user_role(?array $user): ?array
{
    if ($user === null || (string)($user['role'] ?? '') === 'dev') {
        return null;
    }
    return role_by_id((int)($user['role_id'] ?? 0));
}

/* =====================================================================
   4. ПРОВЕРКА ДОСТУПА
   ===================================================================== */

/**
 * Разделы админки для пользователя.
 * null — полный доступ (разработчик), [] — доступа нет,
 * массив — разрешённые разделы роли.
 * @return array<int,string>|null
 */
function acc_user_admin_sections(?array $user): ?array
{
    if ($user === null || (int)($user['status'] ?? 0) !== 1) {
        return [];
    }
    if ((string)($user['role'] ?? '') === 'dev') {
        return null;
    }
    acc_roles_schema(); // на случай первого запроса после обновления файлов
    $role = acc_user_role($user);
    return $role ? role_sections($role) : [];
}

/** Есть ли у пользователя вход в админ-панель (разработчик или роль с разделами). */
function acc_has_admin_access(?array $user): bool
{
    $sections = acc_user_admin_sections($user);
    return $sections === null || $sections !== [];
}

/** Полный доступ: разработчик или резервный пароль админки. */
function admin_is_full(): bool
{
    if (!is_admin()) {
        return false;
    }
    if (empty($_SESSION['admin_via_acc'])) {
        return true; // вход по резервному паролю
    }
    return acc_is_dev(acc_user());
}

/** Разделы текущей админ-сессии: null — все. @return array<int,string>|null */
function admin_allowed_sections(): ?array
{
    if (!is_admin()) {
        return [];
    }
    if (empty($_SESSION['admin_via_acc'])) {
        return null;
    }
    return acc_user_admin_sections(acc_user());
}

function admin_can(string $section): bool
{
    $allowed = admin_allowed_sections();
    return $allowed === null || in_array($section, $allowed, true);
}

/** Название роли текущей админ-сессии (null — полный доступ). */
function admin_role_name(): ?string
{
    if (!is_admin() || empty($_SESSION['admin_via_acc'])) {
        return null;
    }
    $role = acc_user_role(acc_user());
    return $role ? (string)$role['name'] : null;
}

/** Первый доступный раздел — куда вести сотрудника вместо «Обзора». */
function admin_landing_url(): string
{
    $allowed = admin_allowed_sections();
    if ($allowed === null || in_array('dash', $allowed, true)) {
        return '/admin/';
    }
    foreach (admin_sections() as $key => $meta) {
        if (in_array($key, $allowed, true)) {
            return $meta['file'];
        }
    }
    return '/account.php';
}

/**
 * Вызывается из require_admin(): закрывает разделы, не входящие в роль.
 * Права читаются из БД на каждом запросе — изменения применяются сразу.
 */
function admin_enforce_section(): void
{
    if (empty($_SESSION['admin']) || empty($_SESSION['admin_via_acc'])) {
        return; // резервный пароль — полный доступ
    }
    $script = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
    $map    = admin_section_scripts();
    if (!isset($map[$script])) {
        return; // login.php / logout.php — общие
    }
    $section = $map[$script];
    if (admin_can($section)) {
        return;
    }
    $allowed = admin_allowed_sections();
    if (!$allowed) {
        // разделы отобрали полностью — выходим из админки, кабинет остаётся
        unset($_SESSION['admin'], $_SESSION['admin_via_acc']);
        acc_flash('info', 'Доступ к админ-панели для вашей роли закрыт.');
        redirect('/account');
    }
    $label = admin_sections()[$section]['label'] ?? $section;
    flash('Раздел «' . $label . '» недоступен для вашей роли.', 'warn');
    redirect(admin_landing_url());
}
