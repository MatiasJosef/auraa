<?php
declare(strict_types=1);

require_once __DIR__ . '/partials.php';
require_admin();
acc_boot();

$isFull = admin_is_full();

$tab = (string)($_GET['tab'] ?? 'users');
if (!in_array($tab, ['users', 'purchases', 'access', 'user', 'roles', 'purchase_edit'], true)) {
    $tab = 'users';
}
// «Роли» и «Доступ и тексты» — разделы только для разработчика.
if (in_array($tab, ['access', 'roles'], true) && !$isFull) {
    flash('Управление ролями и доступом доступно только разработчику.', 'warn');
    redirect('/admin/users');
}

$purchaseErrors = [];
$purchaseOld    = [];
$editPurchase   = null;

function acc_admin_back(string $tab, array $extra = []): void
{
    redirect('/admin/users?' . http_build_query(array_merge(['tab' => $tab], $extra)));
}

/* =====================================================================
   ДЕЙСТВИЯ
   ===================================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');
    $userId = (int)($_POST['user_id'] ?? 0);
    $target = $userId > 0 ? acc_user_by_id($userId) : null;

    // Управление ролями и доступом кабинетов — только разработчик.
    $fullOnly = ['toggle_reg', 'toggle_login', 'save_notes', 'set_dev', 'clear_dev',
                 'role_save', 'role_delete', 'role_assign', 'role_unassign'];
    if (in_array($action, $fullOnly, true) && !$isFull) {
        flash('Это действие доступно только разработчику.', 'err');
        acc_admin_back('users');
    }

    if ($action === 'toggle_reg') {
        $now = acc_reg_open();
        acc_set('accounts_reg_open', $now ? '0' : '1');
        flash($now ? 'Регистрация новых пользователей отключена.' : 'Регистрация снова открыта.', $now ? 'warn' : 'ok');
        acc_admin_back('access');
    }

    if ($action === 'toggle_login') {
        $now = acc_login_open();
        acc_set('accounts_login_open', $now ? '0' : '1');
        flash($now ? 'Вход для пользователей отключён. Профиль разработчика может войти.' : 'Вход снова открыт.', $now ? 'warn' : 'ok');
        acc_admin_back('access');
    }

    if ($action === 'save_notes') {
        $reg = trim((string)($_POST['reg_note'] ?? ''));
        $log = trim((string)($_POST['login_note'] ?? ''));
        $cab = trim((string)($_POST['cabinet_notice'] ?? ''));
        if (mb_strlen($reg) > 300 || mb_strlen($log) > 300 || mb_strlen($cab) > 600) {
            flash('Слишком длинный текст: заметки — до 300 символов, объявление — до 600.', 'err');
        } else {
            acc_set('accounts_reg_note', $reg);
            acc_set('accounts_login_note', $log);
            acc_set('accounts_notice', $cab);
            flash('Тексты сохранены ✦');
        }
        acc_admin_back('access');
    }

    if ($action === 'set_dev') {
        $query = trim((string)($_POST['user'] ?? ''));
        $candidate = $query !== '' ? acc_find_user($query) : null;
        if (!$candidate) {
            flash('Пользователь не найден. Проверьте ID или email.', 'err');
            acc_admin_back('access');
        }
        acc_set_dev((int)$candidate['id']);
        flash('Профиль разработчика назначен: ' . $candidate['email'] . '. Теперь вход по этой почте открывает админ-панель.', 'ok');
        acc_admin_back('user', ['id' => (int)$candidate['id']]);
    }

    if ($action === 'clear_dev') {
        acc_clear_dev();
        flash('Роль разработчика снята. Старый пароль админки продолжает работать.', 'warn');
        acc_admin_back('access');
    }

    if ($action === 'role_save') {
        $rid = (int)($_POST['role_id'] ?? 0);
        [$ok, $errs, $savedId] = role_save($rid, (string)($_POST['name'] ?? ''), (array)($_POST['sections'] ?? []));
        if ($ok) {
            flash($rid > 0
                ? 'Роль обновлена ✦ Доступ участников изменился сразу.'
                : 'Роль создана ✦ Теперь назначьте её пользователю по ID или email.', 'ok');
            acc_admin_back('roles');
        }
        flash('Проверьте форму: ' . implode(' ', $errs), 'err');
        acc_admin_back('roles', $rid > 0 ? ['edit' => $rid] : []);
    }

    if ($action === 'role_delete') {
        $rid  = (int)($_POST['role_id'] ?? 0);
        $role = role_by_id($rid);
        if ($role) {
            role_delete($rid);
            flash('Роль «' . $role['name'] . '» удалена — её участники потеряли доступ к админке.', 'warn');
        }
        acc_admin_back('roles');
    }

    if ($action === 'role_assign') {
        $query     = trim((string)($_POST['user'] ?? ''));
        $candidate = $query !== '' ? acc_find_user($query) : null;
        $rid       = (int)($_POST['role_id'] ?? 0);
        if (!$candidate) {
            flash('Пользователь не найден. Проверьте ID или email.', 'err');
            acc_admin_back('roles');
        }
        [$ok, $err] = role_assign((int)$candidate['id'], $rid);
        if (!$ok) {
            flash($err, 'err');
            acc_admin_back('roles');
        }
        $role = role_by_id($rid);
        flash('Роль «' . ($role['name'] ?? '') . '» назначена пользователю ' . $candidate['email'] . '. Админ-панель доступна ему сразу — повторный вход не нужен.', 'ok');
        acc_admin_back('user', ['id' => (int)$candidate['id']]);
    }

    if ($action === 'role_unassign') {
        $roleUser = acc_user_by_id((int)($_POST['user_id'] ?? 0));
        if ($roleUser) {
            role_assign((int)$roleUser['id'], 0);
            flash('Роль снята с пользователя ' . $roleUser['email'] . ' — доступ к админке закрыт.', 'warn');
            acc_admin_back('user', ['id' => (int)$roleUser['id']]);
        }
        acc_admin_back('roles');
    }

    if ($action === 'block' && $target) {
        if (acc_is_dev($target)) {
            flash('Нельзя заблокировать профиль разработчика. Сначала снимите роль.', 'err');
        } else {
            acc_user_set_status((int)$target['id'], 0);
            flash('Пользователь ' . $target['email'] . ' заблокирован.', 'warn');
        }
        acc_admin_back('user', ['id' => (int)$target['id']]);
    }

    if ($action === 'unblock' && $target) {
        acc_user_set_status((int)$target['id'], 1);
        flash('Пользователь ' . $target['email'] . ' разблокирован.', 'ok');
        acc_admin_back('user', ['id' => (int)$target['id']]);
    }

    if ($action === 'reset_pass' && $target) {
        $plain = acc_reset_password((int)$target['id']);
        flash('Новый пароль для ' . $target['email'] . ': ' . $plain . ' — передайте его пользователю и попросите сменить.', 'ok');
        acc_admin_back('user', ['id' => (int)$target['id']]);
    }

    if ($action === 'update_user' && $target) {
        [$ok, $errs] = acc_user_update((int)$target['id'], (string)($_POST['name'] ?? ''), (string)($_POST['email'] ?? ''), (string)($_POST['biz_type'] ?? ''), (string)($_POST['inn'] ?? ''));
        if ($ok) {
            flash('Данные пользователя обновлены ✦');
        } else {
            flash('Проверьте поля: ' . implode(' ', $errs), 'err');
        }
        acc_admin_back('user', ['id' => (int)$target['id']]);
    }

    if ($action === 'delete_user' && $target) {
        if (acc_is_dev($target)) {
            flash('Профиль разработчика удалить нельзя. Сначала снимите роль.', 'err');
            acc_admin_back('user', ['id' => (int)$target['id']]);
        }
        acc_user_delete((int)$target['id']);
        flash('Пользователь ' . $target['email'] . ' и его покупки удалены.', 'warn');
        acc_admin_back('users');
    }

    if ($action === 'add_purchase') {
        $result = acc_purchase_add($_POST);
        if ($result['ok']) {
            $createdFor = acc_find_user((string)($_POST['user'] ?? ''));

            // Материал из /dist: выпускаем одноразовый ключ и кладём ссылку в покупку
            $distNote = '';
            $distSlug = trim((string)($_POST['dist_slug'] ?? ''));
            if ($distSlug !== '') {
                $purchase = acc_purchase_find((int)$result['id']);
                $issue = dist_issue([
                    'slug'        => $distSlug,
                    'user_id'     => $createdFor ? (int)$createdFor['id'] : 0,
                    'purchase_id' => (int)$result['id'],
                    'days'        => (int)($_POST['dist_days'] ?? 30),
                    'max_uses'    => 1,
                    'note'        => 'Покупка #' . (int)$result['id'],
                    'created_by'  => chat_staff_identity()['name'],
                ]);
                if ($issue['ok'] && $purchase) {
                    $access  = trim((string)$purchase['access_url']) !== '' ? (string)$purchase['access_url'] : $issue['link'];
                    $install = trim((string)($purchase['install_note'] ?? ''));
                    if ($install === '') {
                        $install = dist_default_install_note();
                    }
                    db()->prepare('UPDATE account_purchases SET access_url = ?, install_note = ? WHERE id = ?')
                        ->execute([$access, $install, (int)$result['id']]);
                    $distNote = ' Ключ выдачи: ' . $issue['link'];
                } elseif (!$issue['ok']) {
                    $distNote = ' Сайт не выдан: ' . $issue['error'];
                }
            }

            if (!empty($result['warning'])) {
                flash($result['warning'] . $distNote, 'warn');
            } else {
                flash('Покупка добавлена в личный кабинет' . ($createdFor ? ' пользователя ' . $createdFor['email'] : '') . ' ✦' . $distNote);
            }
            if (($_POST['return_tab'] ?? '') === 'user' && $createdFor) {
                acc_admin_back('user', ['id' => (int)$createdFor['id']]);
            }
            acc_admin_back('purchases');
        }
        $purchaseErrors = $result['errors'];
        $purchaseOld    = $_POST;
        $tab = (string)($_POST['return_tab'] ?? 'purchases');
        if (!in_array($tab, ['users', 'purchases', 'access', 'user'], true)) {
            $tab = 'purchases';
        }
    }

    if ($action === 'update_purchase') {
        $pid    = (int)($_POST['purchase_id'] ?? 0);
        $result = acc_purchase_update($pid, $_POST);
        if ($result['ok']) {
            flash(!empty($result['warning']) ? $result['warning'] : 'Покупка обновлена ✦', !empty($result['warning']) ? 'warn' : 'ok');
            $back   = (string)($_POST['return_tab'] ?? 'purchases');
            $backId = (int)($_POST['return_id'] ?? 0);
            if ($back === 'user' && $backId > 0) {
                acc_admin_back('user', ['id' => $backId]);
            }
            acc_admin_back('purchases');
        }
        $purchaseErrors = $result['errors'];
        $purchaseOld    = $_POST;
        $editPurchase   = acc_purchase_find($pid);
        if (!$editPurchase) {
            flash('Покупка не найдена.', 'err');
            acc_admin_back('purchases');
        }
        $tab = 'purchase_edit';
    }

    if ($action === 'delete_purchase') {
        acc_purchase_delete((int)($_POST['purchase_id'] ?? 0));
        flash('Покупка удалена.', 'warn');
        $back = (string)($_POST['return_tab'] ?? 'purchases');
        $backId = (int)($_POST['return_id'] ?? 0);
        if ($back === 'user' && $backId > 0) {
            acc_admin_back('user', ['id' => $backId]);
        }
        acc_admin_back('purchases');
    }

    if ($action === 'purchase_status') {
        acc_purchase_set_status((int)($_POST['purchase_id'] ?? 0), (string)($_POST['status'] ?? ''));
        flash('Статус покупки обновлён.');
        $back = (string)($_POST['return_tab'] ?? 'purchases');
        $backId = (int)($_POST['return_id'] ?? 0);
        if ($back === 'user' && $backId > 0) {
            acc_admin_back('user', ['id' => $backId]);
        }
        acc_admin_back('purchases');
    }
}

/* =====================================================================
   ДАННЫЕ ДЛЯ ЭКРАНОВ
   ===================================================================== */

$q          = trim((string)($_GET['q'] ?? ''));
$users      = $tab === 'users' ? acc_users($q) : [];
$usersCount = acc_users_count();
$purchCount = acc_purchases_count();
$revenue    = acc_revenue_total();
$devUser    = acc_dev_user();
$roles      = roles_all();
$rolesById  = [];
foreach ($roles as $r) {
    $rolesById[(int)$r['id']] = $r;
}
$editRole    = $tab === 'roles' ? role_by_id((int)($_GET['edit'] ?? 0)) : null;
$roleMembers = $tab === 'roles'
    ? db()->query('SELECT id, name, email, role_id FROM account_users WHERE role_id IS NOT NULL ORDER BY id DESC LIMIT 200')->fetchAll()
    : [];
$target     = null;

if ($tab === 'user') {
    $target = acc_user_by_id((int)($_GET['id'] ?? 0));
    if (!$target) {
        flash('Пользователь не найден.', 'err');
        redirect('/admin/users');
    }
}

if ($tab === 'purchases') {
    $recent = db()->query(
        'SELECT p.*, u.name AS user_name, u.email AS user_email
         FROM account_purchases p
         LEFT JOIN account_users u ON u.id = p.user_id
         ORDER BY p.id DESC LIMIT 200'
    )->fetchAll();
}

if ($tab === 'user' && $target) {
    $userPurchases = acc_purchases_of((int)$target['id']);
    $userStats     = acc_purchase_stats((int)$target['id']);
}

if ($tab === 'purchase_edit') {
    $editPurchase = $editPurchase ?: acc_purchase_find((int)($_GET['id'] ?? 0));
    if (!$editPurchase) {
        flash('Покупка не найдена.', 'err');
        redirect('/admin/users?tab=purchases');
    }
    $editUser = acc_user_by_id((int)$editPurchase['user_id']);
}

$pageTitle = $tab === 'purchases' ? 'Покупки' : ($tab === 'purchase_edit' ? 'Редактирование покупки' : ($tab === 'access' ? 'Доступ к кабинетам' : ($tab === 'roles' ? 'Роли команды' : ($tab === 'user' && $target ? 'Пользователь #' . (int)$target['id'] : 'Пользователи'))));
$activeNav = in_array($tab, ['purchases', 'purchase_edit'], true) ? 'purchases' : 'users';

/**
 * Форма добавления покупки.
 * @param array<string,mixed> $old
 * @param array<int,string> $errors
 */
function acc_admin_purchase_form(?array $presetUser = null, array $old = [], array $errors = [], string $returnTab = 'purchases', ?array $edit = null): void
{
    $products  = all_products();
    $contracts = function_exists('ctr_all') ? ctr_all() : [];

    $src = $old ?: ($edit ? [
        'user'         => (string)$edit['user_id'],
        'title'        => (string)$edit['title'],
        'amount'       => (string)$edit['amount'],
        'status'       => (string)$edit['status'],
        'purchased_at' => (string)$edit['purchased_at'],
        'order_no'     => (string)$edit['order_no'],
        'access_url'   => (string)$edit['access_url'],
        'details'      => (string)($edit['details'] ?? ''),
        'install_note' => (string)($edit['install_note'] ?? ''),
        'contract_id'  => (string)($edit['contract_id'] ?? ''),
    ] : []);

    $userValue = $presetUser ? (string)$presetUser['id'] : (string)($src['user'] ?? '');
    $title     = (string)($src['title'] ?? '');
    $amount    = (string)($src['amount'] ?? '');
    $status    = (string)($src['status'] ?? 'paid');
    $date      = (string)($src['purchased_at'] ?? date('Y-m-d'));
    $order     = (string)($src['order_no'] ?? '');
    $access    = (string)($src['access_url'] ?? '');
    $details   = (string)($src['details'] ?? '');
    $install   = (string)($src['install_note'] ?? '');
    $ctrId     = (string)($src['contract_id'] ?? '');
    ?>
    <?php if ($errors): ?>
        <div class="flash err" style="margin:0 0 16px"><b>Проверьте покупку:</b><br><?= implode('<br>', array_map('e', $errors)) ?></div>
    <?php endif; ?>

    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= $edit ? 'update_purchase' : 'add_purchase' ?>">
        <input type="hidden" name="return_tab" value="<?= e($returnTab) ?>">
        <?php if ($edit): ?>
            <input type="hidden" name="purchase_id" value="<?= (int)$edit['id'] ?>">
            <input type="hidden" name="return_id" value="<?= (int)$edit['user_id'] ?>">
        <?php elseif ($presetUser): ?>
            <input type="hidden" name="return_id" value="<?= (int)$presetUser['id'] ?>">
        <?php endif; ?>

        <div class="fld-row">
            <label class="fld">
                <span>ID или email пользователя</span>
                <?php if ($presetUser || $edit): ?>
                    <input type="text" name="user" value="<?= e($userValue) ?>" readonly>
                <?php else: ?>
                    <input type="text" name="user" value="<?= e($userValue) ?>" placeholder="Например, 12 или client@mail.ru" required>
                <?php endif; ?>
                <small class="hint" style="display:block;margin-top:6px">ID показан в личном кабинете рядом с именем.</small>
            </label>
            <?php if (!$edit): ?>
            <label class="fld">
                <span>Готовый сайт (необязательно)</span>
                <select name="product_id" class="acc-adm-select" data-fill-product>
                    <option value="">— заполнить вручную —</option>
                    <?php foreach ($products as $product): ?>
                        <option value="<?= (int)$product['id'] ?>"
                                data-title="<?= e((string)$product['title']) ?>"
                                data-price="<?= (int)$product['price'] ?>">
                            <?= e((string)$product['title']) ?> — <?= money((int)$product['price']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <?php endif; ?>
        </div>

        <?php if (!$edit): $distPkgs = dist_packages(); ?>
        <div class="fld-row">
            <label class="fld">
                <span>Исходники сайта из /dist (необязательно)</span>
                <select name="dist_slug" class="acc-adm-select">
                    <option value="">— не выдавать —</option>
                    <?php foreach ($distPkgs as $dp): ?>
                        <option value="<?= e((string)$dp['slug']) ?>"><?= e((string)$dp['title']) ?> · <?= (int)$dp['files'] ?> файлов</option>
                    <?php endforeach; ?>
                </select>
                <small class="hint" style="display:block;margin-top:6px">При сохранении покупки выпустится одноразовый ключ и подставится в «Ссылку на материалы». Управление ключами — раздел <a href="/admin/downloads" target="_blank">«Выдача сайтов»</a>.</small>
            </label>
            <label class="fld">
                <span>Срок действия ключа</span>
                <select name="dist_days" class="acc-adm-select">
                    <option value="7">7 дней</option>
                    <option value="30" selected>30 дней</option>
                    <option value="90">90 дней</option>
                    <option value="0">бессрочно</option>
                </select>
            </label>
        </div>
        <?php endif; ?>

        <div class="fld-row">
            <label class="fld">
                <span>Название покупки</span>
                <input type="text" name="title" value="<?= e($title) ?>" placeholder="Например, сайт «COFFEE LAB»" required maxlength="190">
            </label>
            <label class="fld">
                <span>Сумма, ₽</span>
                <input type="text" name="amount" value="<?= e($amount) ?>" placeholder="2990" inputmode="decimal">
            </label>
        </div>

        <div class="fld-row">
            <label class="fld">
                <span>Статус</span>
                <select name="status" class="acc-adm-select">
                    <?php foreach (acc_statuses() as $key => $meta): ?>
                        <option value="<?= e($key) ?>" <?= $status === $key ? 'selected' : '' ?>><?= e($meta['label']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="fld">
                <span>Дата покупки</span>
                <input type="date" name="purchased_at" value="<?= e($date) ?>">
            </label>
        </div>

        <div class="fld-row">
            <label class="fld">
                <span>Номер заказа (необязательно)</span>
                <input type="text" name="order_no" value="<?= e($order) ?>" placeholder="A-1042" maxlength="64">
            </label>
            <label class="fld">
                <span>Ссылка на материалы (необязательно)</span>
                <input type="text" name="access_url" value="<?= e($access) ?>" placeholder="https://disk.yandex.ru/… или /uploads/files.zip">
            </label>
        </div>

        <label class="fld">
            <span>Комментарий для клиента (необязательно)</span>
            <textarea name="details" rows="3" maxlength="5000" placeholder="Например: архив с сайтом и инструкция по установке."><?= e($details) ?></textarea>
        </label>

        <label class="fld">
            <span>Инструкция по установке (необязательно)</span>
            <textarea name="install_note" rows="4" maxlength="5000" placeholder="1. Распакуйте архив.&#10;2. Загрузите файлы в корневую папку сайта на хостинге.&#10;3. Проверьте контакты и тексты."><?= e($install) ?></textarea>
            <small class="hint" style="display:block;margin-top:6px">Покажется в попапе покупки отдельным блоком. Переносы строк сохраняются.</small>
        </label>

        <label class="fld">
            <span>Договор (необязательно)</span>
            <select name="contract_id" class="acc-adm-select">
                <option value="">— без договора —</option>
                <?php foreach ($contracts as $c): ?>
                    <option value="<?= (int)$c['id'] ?>" <?= $ctrId !== '' && (int)$ctrId === (int)$c['id'] ? 'selected' : '' ?>>№ <?= e((string)$c['num']) ?> — <?= e(mb_strimwidth((string)$c['client_name'], 0, 40, '…')) ?> от <?= e(ru_date((string)$c['doc_date'])) ?></option>
                <?php endforeach; ?>
            </select>
            <small class="hint" style="display:block;margin-top:6px">Договоры создаются в разделе «Договора». Клиент увидит ссылки на PDF и Word в попапе покупки — скачивание доступно только ему.</small>
        </label>

        <p class="hint">Покупка сразу появится в кабинете пользователя. Клик по блоку покупки открывает попап: ссылка на файлы, инструкция по установке и договор.</p>
        <button class="btn btn-primary" type="submit"><?= $edit ? 'Сохранить изменения' : ($presetUser ? 'Добавить покупку пользователю' : 'Добавить покупку') ?></button>
    </form>
    <?php
}

admin_header($pageTitle, $activeNav);
?>

<style>
.acc-adm-tabs{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:20px}
.acc-adm-tab{display:inline-flex;align-items:center;gap:8px;padding:9px 14px;border-radius:11px;border:1px solid var(--line);background:var(--panel);font-size:13px;font-weight:700;color:var(--mut);transition:all .2s var(--ease)}
.acc-adm-tab:hover{color:var(--tx);border-color:var(--line2);transform:translateY(-1px)}
.acc-adm-tab.active{color:#fff;background:var(--grad);border-color:transparent;box-shadow:0 10px 24px -12px rgba(139,92,246,.7)}
.acc-adm-tab b{font-size:11px;padding:2px 8px;border-radius:999px;background:rgba(255,255,255,.14)}
.acc-adm-tab:not(.active) b{background:rgba(255,255,255,.06);color:var(--mut)}
.acc-adm-kpis{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;margin-bottom:20px}
.acc-adm-kpi{padding:17px 20px;border-radius:16px;border:1px solid var(--line);background:var(--panel)}
.acc-adm-kpi span{display:block;color:var(--mut);font-size:12px;margin-bottom:5px}
.acc-adm-kpi b{font-family:Unbounded,Manrope,sans-serif;font-size:21px;font-weight:600}
.acc-adm-user{display:flex;align-items:center;gap:10px;min-width:190px}
.acc-adm-ava{width:34px;height:34px;flex:none;border-radius:10px;display:grid;place-items:center;background:var(--grad);color:#fff;font-size:11px;font-weight:800}
.acc-adm-pill{display:inline-flex;align-items:center;gap:5px;padding:4px 9px;border-radius:999px;font-size:10.5px;font-weight:800;letter-spacing:.04em;text-transform:uppercase;border:1px solid var(--line);color:var(--mut)}
.acc-adm-pill.ok{color:#6ee7b7;border-color:rgba(52,211,153,.35);background:rgba(52,211,153,.08)}
.acc-adm-pill.off{color:#fda4af;border-color:rgba(251,113,133,.35);background:rgba(251,113,133,.08)}
.acc-adm-pill.dev{color:#c4b5fd;border-color:rgba(167,139,250,.4);background:rgba(167,139,250,.1)}
.acc-adm-pill.role{color:#67e8f9;border-color:rgba(34,211,238,.35);background:rgba(34,211,238,.08)}
.acc-adm-pill.biz{color:#fcd34d;border-color:rgba(251,191,36,.4);background:rgba(251,191,36,.08)}
.role-secs{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin:0 0 16px}
.role-sec{display:flex;gap:10px;align-items:flex-start;padding:10px 12px;border:1px solid var(--line);border-radius:12px;cursor:pointer;transition:border-color .2s,background .2s}
.role-sec:hover{border-color:var(--line2)}
.role-sec input{margin-top:3px;accent-color:#8b5cf6;flex:none}
.role-sec b{display:block;font-size:13px}
.role-sec small{color:var(--mut);font-size:11.5px;line-height:1.45;display:block}
.role-sec:has(input:checked){border-color:rgba(139,92,246,.5);background:rgba(139,92,246,.07)}
@media (max-width:700px){.role-secs{grid-template-columns:1fr}}
.acc-adm-switch{width:54px;height:30px;border-radius:999px;border:1px solid var(--line2);background:rgba(255,255,255,.06);position:relative;transition:background .25s,border-color .25s;flex:none}
.acc-adm-switch i{position:absolute;top:3px;left:3px;width:22px;height:22px;border-radius:50%;background:var(--mut);transition:transform .25s var(--ease),background .25s}
.acc-adm-switch.on{background:linear-gradient(92deg,rgba(139,92,246,.85),rgba(34,211,238,.85));border-color:transparent}
.acc-adm-switch.on i{transform:translateX(24px);background:#fff}
.acc-adm-switch.off{background:rgba(251,191,36,.12);border-color:rgba(251,191,36,.35)}
.acc-adm-switch.off i{background:#fbbf24}
.acc-adm-toggle{display:flex;align-items:flex-start;justify-content:space-between;gap:24px;padding:18px 0;border-bottom:1px dashed var(--line)}
.acc-adm-toggle:first-child{padding-top:0}
.acc-adm-toggle:last-child{border-bottom:0;padding-bottom:0}
.acc-adm-toggle b{display:block;font-size:14px;margin-bottom:4px}
.acc-adm-toggle p{color:var(--mut);font-size:12.5px;line-height:1.55;margin:0;max-width:620px}
.acc-adm-select{width:100%;background:#0c0c15;border:1px solid var(--line);border-radius:12px;color:var(--tx);padding:11px 14px;font:inherit;font-size:14px}
.acc-adm-select:focus{outline:2px solid rgba(139,92,246,.45);border-color:transparent}
.acc-adm-select--sm{width:auto;padding:6px 10px;font-size:12px;border-radius:9px}
.acc-adm-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}
.acc-adm-profile{display:flex;align-items:center;gap:16px;flex-wrap:wrap}
.acc-adm-profile .acc-adm-ava{width:52px;height:52px;border-radius:15px;font-size:15px}
.acc-adm-note{padding:14px 16px;border-radius:12px;border:1px solid rgba(34,211,238,.25);background:rgba(34,211,238,.06);color:var(--mut);font-size:12.8px;line-height:1.55;margin-bottom:18px}
.acc-adm-note b{color:var(--tx)}
.acc-adm-danger{border-color:rgba(251,113,133,.3)!important}
@media (max-width:900px){.acc-adm-kpis{grid-template-columns:repeat(2,1fr)}.acc-adm-grid{grid-template-columns:1fr}}
@media (max-width:560px){.acc-adm-kpis{grid-template-columns:1fr}.acc-adm-toggle{flex-direction:column;gap:12px}}
</style>

<div class="acc-adm-tabs">
    <a class="acc-adm-tab <?= !in_array($tab, ['purchases', 'purchase_edit', 'access', 'roles'], true) ? 'active' : '' ?>" href="/admin/users">Пользователи <b><?= $usersCount ?></b></a>
    <a class="acc-adm-tab <?= in_array($tab, ['purchases', 'purchase_edit'], true) ? 'active' : '' ?>" href="/admin/users?tab=purchases">Покупки <b><?= $purchCount ?></b></a>
    <?php if ($isFull): ?>
    <a class="acc-adm-tab <?= $tab === 'roles' ? 'active' : '' ?>" href="/admin/users?tab=roles">Роли <b><?= count($roles) ?></b></a>
    <a class="acc-adm-tab <?= $tab === 'access' ? 'active' : '' ?>" href="/admin/users?tab=access">Доступ и тексты</a>
    <?php endif; ?>
</div>

<div class="acc-adm-kpis">
    <div class="acc-adm-kpi"><span>пользователей</span><b><?= $usersCount ?></b></div>
    <div class="acc-adm-kpi"><span>покупок</span><b><?= $purchCount ?></b></div>
    <div class="acc-adm-kpi"><span>выручка по кабинетам</span><b><?= money((int)round($revenue)) ?></b></div>
    <div class="acc-adm-kpi"><span>регистрация / вход</span><b style="font-size:15px"><?= acc_reg_open() ? 'открыта' : 'закрыта' ?> / <?= acc_login_open() ? 'открыт' : 'закрыт' ?></b></div>
</div>

<?php if ($tab === 'users'): ?>
    <div class="panel">
        <div class="panel-head">
            <h3>Пользователи <span class="muted">(<?= count($users) ?>)</span></h3>
            <form method="get" action="/admin/users" style="display:flex;gap:8px;align-items:center">
                <input type="hidden" name="tab" value="users">
                <input class="acc-adm-select acc-adm-select--sm" type="search" name="q" value="<?= e($q) ?>" placeholder="ID, имя или email" style="width:220px;padding:8px 12px">
                <button class="btn btn-ghost btn-sm" type="submit">Найти</button>
            </form>
        </div>
        <p class="hint" style="margin:-6px 0 16px">Здесь же назначается профиль разработчика: откройте пользователя и нажмите «Сделать разработчиком».</p>

        <?php if (!$users): ?>
            <div class="empty-adm">
                <span>✦</span>
                <p><?= $q !== '' ? 'Ничего не нашлось. Попробуйте другой запрос.' : 'Пользователей пока нет. Откройте страницу регистрации на сайте или создайте аккаунт вручную.' ?></p>
                <?php if ($q !== ''): ?><a class="btn btn-ghost" href="/admin/users">Сбросить поиск</a><?php endif; ?>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="tbl">
                    <thead><tr>
                        <th>ID</th><th>Пользователь</th><th>Статус</th><th>Покупки</th><th>Регистрация</th><th style="text-align:right">Действия</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($users as $u):
                        $isDev = (string)$u['role'] === 'dev';
                        $isOn  = (int)$u['status'] === 1;
                        $uRole = $rolesById[(int)($u['role_id'] ?? 0)] ?? null;
                        ?>
                        <tr class="<?= $isOn ? '' : 'row-off' ?>">
                            <td><b>#<?= (int)$u['id'] ?></b></td>
                            <td>
                                <div class="acc-adm-user">
                                    <span class="acc-adm-ava"><?= e(acc_initials((string)$u['name'], (string)$u['email'])) ?></span>
                                    <span>
                                        <a class="td-title" href="/admin/users?tab=user&id=<?= (int)$u['id'] ?>"><?= e((string)$u['name'] ?: 'Без имени') ?></a>
                                        <span class="td-sub"><?= e((string)$u['email']) ?></span>
                                    </span>
                                </div>
                            </td>
                            <td>
                                <span class="acc-adm-pill <?= $isOn ? 'ok' : 'off' ?>"><?= $isOn ? 'активен' : 'заблокирован' ?></span>
                                <?php if ($isDev): ?><div style="margin-top:4px"><span class="acc-adm-pill dev">разработчик</span></div>
                                <?php elseif ($uRole): ?><div style="margin-top:4px"><span class="acc-adm-pill role"><?= e((string)$uRole['name']) ?></span></div><?php endif; ?>
                            </td>
                            <td>
                                <b><?= (int)$u['purchases_count'] ?></b>
                                <?php if ((float)$u['purchases_total'] > 0): ?><div class="td-sub"><?= money((int)round((float)$u['purchases_total'])) ?></div><?php endif; ?>
                            </td>
                            <td>
                                <span><?= e(ru_date((string)$u['created_at'])) ?></span>
                                <?php if (!empty($u['last_login_at'])): ?><div class="td-sub">вход <?= e(ru_date((string)$u['last_login_at'], true)) ?></div><?php endif; ?>
                            </td>
                            <td class="td-actions">
                                <a class="btn btn-ghost btn-sm" href="/admin/users?tab=user&id=<?= (int)$u['id'] ?>">Открыть</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

<?php elseif ($tab === 'purchases'): ?>
    <div class="panel">
        <div class="panel-head"><h3>Добавить покупку</h3><span class="muted">по ID или email пользователя</span></div>
        <?php acc_admin_purchase_form(null, $purchaseOld, $purchaseErrors, 'purchases'); ?>
    </div>

    <div class="panel">
        <div class="panel-head"><h3>Последние покупки <span class="muted">(<?= count($recent) ?>)</span></h3></div>
        <?php if (!$recent): ?>
            <div class="empty-adm"><span>✦</span><p>Покупок пока нет. Добавьте первую — она сразу появится в кабинете клиента.</p></div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="tbl">
                    <thead><tr><th>Дата</th><th>Пользователь</th><th>Покупка</th><th>Сумма</th><th>Статус</th><th style="text-align:right">Действия</th></tr></thead>
                    <tbody>
                    <?php foreach ($recent as $p): ?>
                        <tr>
                            <td><?= e(ru_date((string)$p['purchased_at'])) ?></td>
                            <td>
                                <?php if (!empty($p['user_id']) && !empty($p['user_email'])): ?>
                                    <a class="td-title" href="/admin/users?tab=user&id=<?= (int)$p['user_id'] ?>"><?= e((string)($p['user_name'] ?: $p['user_email'])) ?></a>
                                    <div class="td-sub">ID <?= (int)$p['user_id'] ?></div>
                                <?php else: ?>
                                    <span class="muted">удалённый пользователь</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <b><?= e((string)$p['title']) ?></b>
                                <?php if (trim((string)$p['order_no']) !== ''): ?><div class="td-sub">№ <?= e((string)$p['order_no']) ?></div><?php endif; ?>
                                <?php $mat = [];
                                if (trim((string)$p['access_url']) !== '') $mat[] = 'материалы';
                                if (trim((string)($p['install_note'] ?? '')) !== '') $mat[] = 'инструкция';
                                if ((int)($p['contract_id'] ?? 0) > 0) $mat[] = 'договор';
                                if ($mat): ?><div class="td-sub">📦 <?= e(implode(' · ', $mat)) ?></div><?php endif; ?>
                            </td>
                            <td><b><?= money((int)round((float)$p['amount'])) ?></b></td>
                            <td>
                                <form method="post" style="display:inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="purchase_status">
                                    <input type="hidden" name="purchase_id" value="<?= (int)$p['id'] ?>">
                                    <input type="hidden" name="return_tab" value="purchases">
                                    <select class="acc-adm-select acc-adm-select--sm" name="status" onchange="this.form.submit()">
                                        <?php foreach (acc_statuses() as $key => $meta): ?>
                                            <option value="<?= e($key) ?>" <?= (string)$p['status'] === $key ? 'selected' : '' ?>><?= e($meta['label']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </form>
                            </td>
                            <td class="td-actions">
                                <a class="btn btn-ghost btn-sm" href="/admin/users?tab=purchase_edit&amp;id=<?= (int)$p['id'] ?>" title="Редактировать покупку">✎</a>
                                <form method="post" style="display:inline" data-confirm="Удалить покупку «<?= e((string)$p['title']) ?>»?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_purchase">
                                    <input type="hidden" name="purchase_id" value="<?= (int)$p['id'] ?>">
                                    <input type="hidden" name="return_tab" value="purchases">
                                    <button class="btn btn-danger btn-sm" type="submit">Удалить</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

<?php elseif ($tab === 'user' && $target): $isDev = (string)$target['role'] === 'dev'; $isOn = (int)$target['status'] === 1; $targetRole = acc_user_role($target); ?>
    <p style="margin:-6px 0 14px"><a class="btn btn-ghost btn-sm" href="/admin/users">← Все пользователи</a></p>

    <div class="panel">
        <div class="acc-adm-profile">
            <span class="acc-adm-ava"><?= e(acc_initials((string)$target['name'], (string)$target['email'])) ?></span>
            <div style="flex:1;min-width:220px">
                <h3 style="font-family:Unbounded,Manrope,sans-serif;font-size:19px;margin:0 0 2px"><?= e((string)$target['name'] ?: 'Без имени') ?></h3>
                <div class="muted" style="font-size:13px"><?= e((string)$target['email']) ?></div>
                <div style="margin-top:8px;display:flex;gap:6px;flex-wrap:wrap">
                    <span class="acc-adm-pill <?= $isOn ? 'ok' : 'off' ?>"><?= $isOn ? 'активен' : 'заблокирован' ?></span>
                    <?php if ($isDev): ?><span class="acc-adm-pill dev">профиль разработчика</span>
                    <?php elseif ($targetRole): ?><span class="acc-adm-pill role"><?= e((string)$targetRole['name']) ?></span><?php endif; ?>
                    <?php if (isset(acc_biz_labels()[(string)($target['biz_type'] ?? '')])): ?><span class="acc-adm-pill biz"><?= e(acc_biz_labels()[(string)$target['biz_type']]) ?></span><?php endif; ?>
                    <?php if (trim((string)($target['inn'] ?? '')) !== ''): ?><span class="acc-adm-pill">ИНН <?= e((string)$target['inn']) ?></span><?php endif; ?>
                    <span class="acc-adm-pill">ID <?= (int)$target['id'] ?></span>
                </div>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap">
                <?php if ($isOn): ?>
                    <form method="post" data-confirm="Заблокировать пользователя? Он не сможет войти.">
                        <?= csrf_field() ?><input type="hidden" name="action" value="block"><input type="hidden" name="user_id" value="<?= (int)$target['id'] ?>">
                        <button class="btn btn-ghost btn-sm" type="submit">Заблокировать</button>
                    </form>
                <?php else: ?>
                    <form method="post">
                        <?= csrf_field() ?><input type="hidden" name="action" value="unblock"><input type="hidden" name="user_id" value="<?= (int)$target['id'] ?>">
                        <button class="btn btn-primary btn-sm" type="submit">Разблокировать</button>
                    </form>
                <?php endif; ?>
                <form method="post" data-confirm="Сгенерировать новый пароль? Старый перестанет работать.">
                    <?= csrf_field() ?><input type="hidden" name="action" value="reset_pass"><input type="hidden" name="user_id" value="<?= (int)$target['id'] ?>">
                    <button class="btn btn-ghost btn-sm" type="submit">Сбросить пароль</button>
                </form>
            </div>
        </div>

        <div class="stat-grid" style="margin:20px 0 0;grid-template-columns:repeat(2,1fr)">
            <div class="stat-card"><b><?= (int)$userStats['count'] ?></b><span>покупок</span></div>
            <div class="stat-card"><b><?= money((int)round($userStats['total'])) ?></b><span>общая сумма</span></div>
        </div>
    </div>

    <div class="acc-adm-grid">
        <div class="panel">
            <div class="panel-head"><h3>Профиль</h3></div>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_user">
                <input type="hidden" name="user_id" value="<?= (int)$target['id'] ?>">
                <label class="fld"><span>Имя</span><input type="text" name="name" value="<?= e((string)$target['name']) ?>" maxlength="60" required></label>
                <label class="fld"><span>Email (логин)</span><input type="email" name="email" value="<?= e((string)$target['email']) ?>" maxlength="190" required></label>
                <div class="fld-row">
                    <label class="fld">
                        <span>Статус клиента (бейдж в кабинете)</span>
                        <select name="biz_type" class="acc-adm-select">
                            <option value="">— не указан —</option>
                            <?php foreach (acc_biz_labels() as $key => $label): ?>
                            <option value="<?= e($key) ?>" <?= (string)($target['biz_type'] ?? '') === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="fld">
                        <span>ИНН (необязательно)</span>
                        <input type="text" name="inn" value="<?= e((string)($target['inn'] ?? '')) ?>" placeholder="10 или 12 цифр" inputmode="numeric" maxlength="12" pattern="\d{10}|\d{12}">
                    </label>
                </div>
                <p class="hint" style="margin-top:-4px">Статус и ИНН показываются красивыми бейджами в личном кабинете пользователя рядом с ID.</p>
                <button class="btn btn-primary" type="submit">Сохранить</button>
            </form>
        </div>

        <div class="panel">
            <div class="panel-head"><h3>Роль и доступ</h3></div>
            <?php if ($isDev): ?>
                <p class="hint" style="margin-top:0">Это профиль разработчика — полный доступ ко всем разделам. Вход по этой почте и паролю открывает личный кабинет и админ-панель.</p>
                <?php if ($isFull): ?>
                <form method="post" data-confirm="Снять роль разработчика? Админка останется доступна по старому паролю.">
                    <?= csrf_field() ?><input type="hidden" name="action" value="clear_dev">
                    <button class="btn btn-ghost" type="submit">Снять роль разработчика</button>
                </form>
                <?php endif; ?>
            <?php else: ?>
                <?php if ($targetRole): ?>
                    <p class="hint" style="margin-top:0">Роль: <b><?= e((string)$targetRole['name']) ?></b>. Разделы админки:
                        <?= e(implode(', ', array_map(fn($s) => admin_sections()[$s]['label'] ?? $s, role_sections($targetRole)))) ?>.</p>
                    <?php if ($isFull): ?>
                    <form method="post" data-confirm="Снять роль? Пользователь сразу потеряет доступ к админ-панели.">
                        <?= csrf_field() ?><input type="hidden" name="action" value="role_unassign"><input type="hidden" name="user_id" value="<?= (int)$target['id'] ?>">
                        <button class="btn btn-ghost btn-sm" type="submit">Снять роль</button>
                    </form>
                    <?php endif; ?>
                <?php else: ?>
                    <p class="hint" style="margin-top:0">Роль не назначена — пользователю доступен только личный кабинет.</p>
                <?php endif; ?>

                <?php if ($isFull): ?>
                    <?php if ($roles): ?>
                    <form method="post" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;margin-top:14px">
                        <?= csrf_field() ?><input type="hidden" name="action" value="role_assign"><input type="hidden" name="user" value="<?= (int)$target['id'] ?>">
                        <label class="fld" style="flex:1;min-width:180px;margin-bottom:0">
                            <span>Роль команды</span>
                            <select name="role_id" class="acc-adm-select" required>
                                <option value="">— выберите роль —</option>
                                <?php foreach ($roles as $r): ?>
                                <option value="<?= (int)$r['id'] ?>" <?= $targetRole && (int)$targetRole['id'] === (int)$r['id'] ? 'selected' : '' ?>><?= e((string)$r['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <button class="btn btn-primary" type="submit"><?= $targetRole ? 'Сменить роль' : 'Назначить роль' ?></button>
                    </form>
                    <?php else: ?>
                    <p class="hint">Ролей пока нет — создайте первую на вкладке <a href="/admin/users?tab=roles">«Роли»</a>, например «Менеджер».</p>
                    <?php endif; ?>

                    <div class="acc-sep" style="height:1px;background:var(--line);margin:18px 0"></div>

                    <p class="hint" style="margin-top:0">Или сделайте пользователя профилем разработчика — полный доступ ко всей админке. Профиль разработчика всегда один.</p>
                    <form method="post" data-confirm="Назначить этого пользователя профилем разработчика?">
                        <?= csrf_field() ?><input type="hidden" name="action" value="set_dev"><input type="hidden" name="user" value="<?= (int)$target['id'] ?>">
                        <button class="btn btn-ghost" type="submit">Сделать разработчиком</button>
                    </form>
                <?php endif; ?>
            <?php endif; ?>

            <div class="acc-sep" style="height:1px;background:var(--line);margin:18px 0"></div>

            <form method="post" data-confirm="Удалить пользователя и все его покупки? Действие необратимо.">
                <?= csrf_field() ?><input type="hidden" name="action" value="delete_user"><input type="hidden" name="user_id" value="<?= (int)$target['id'] ?>">
                <button class="btn btn-danger" type="submit" <?= $isDev ? 'disabled title="Сначала снимите роль разработчика"' : '' ?>>Удалить пользователя</button>
            </form>
        </div>
    </div>

    <div class="panel">
        <div class="panel-head"><h3>Добавить покупку</h3><span class="muted">для <?= e((string)$target['email']) ?></span></div>
        <?php acc_admin_purchase_form($target, $purchaseOld, $purchaseErrors, 'user'); ?>
    </div>

    <div class="panel">
        <div class="panel-head"><h3>Покупки пользователя <span class="muted">(<?= count($userPurchases) ?>)</span></h3></div>
        <?php if (!$userPurchases): ?>
            <div class="empty-adm"><span>✦</span><p>У пользователя пока нет покупок. Добавьте первую формой выше.</p></div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="tbl">
                    <thead><tr><th>Дата</th><th>Покупка</th><th>Сумма</th><th>Статус</th><th style="text-align:right">Действия</th></tr></thead>
                    <tbody>
                    <?php foreach ($userPurchases as $p): ?>
                        <tr>
                            <td><?= e(ru_date((string)$p['purchased_at'])) ?></td>
                            <td>
                                <b><?= e((string)$p['title']) ?></b>
                                <?php if (trim((string)$p['order_no']) !== ''): ?><div class="td-sub">№ <?= e((string)$p['order_no']) ?></div><?php endif; ?>
                                <?php if (trim((string)$p['details']) !== ''): ?><div class="td-sub" style="max-width:340px"><?= e(mb_substr((string)$p['details'], 0, 90, 'UTF-8')) ?></div><?php endif; ?>
                                <?php $mat = [];
                                if (trim((string)$p['access_url']) !== '') $mat[] = 'материалы';
                                if (trim((string)($p['install_note'] ?? '')) !== '') $mat[] = 'инструкция';
                                if ((int)($p['contract_id'] ?? 0) > 0) $mat[] = 'договор';
                                if ($mat): ?><div class="td-sub">📦 <?= e(implode(' · ', $mat)) ?></div><?php endif; ?>
                            </td>
                            <td><b><?= money((int)round((float)$p['amount'])) ?></b></td>
                            <td><span class="acc-adm-pill <?= (string)$p['status'] === 'paid' || (string)$p['status'] === 'bonus' ? 'ok' : '' ?>"><?= e(acc_status_label((string)$p['status'])) ?></span></td>
                            <td class="td-actions">
                                <a class="btn btn-ghost btn-sm" href="/admin/users?tab=purchase_edit&amp;id=<?= (int)$p['id'] ?>&amp;back=user" title="Редактировать покупку">✎</a>
                                <form method="post" style="display:inline" data-confirm="Удалить покупку?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_purchase">
                                    <input type="hidden" name="purchase_id" value="<?= (int)$p['id'] ?>">
                                    <input type="hidden" name="return_tab" value="user">
                                    <input type="hidden" name="return_id" value="<?= (int)$target['id'] ?>">
                                    <button class="btn btn-danger btn-sm" type="submit">Удалить</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

<?php elseif ($tab === 'purchase_edit' && $editPurchase):
    $editReturn = (string)($_POST['return_tab'] ?? ($_GET['back'] ?? 'purchases'));
    if (!in_array($editReturn, ['purchases', 'user'], true)) { $editReturn = 'purchases'; }
    $editBackUrl = $editReturn === 'user'
        ? '/admin/users?tab=user&id=' . (int)$editPurchase['user_id']
        : '/admin/users?tab=purchases';
    ?>
    <p style="margin:-6px 0 14px"><a class="btn btn-ghost btn-sm" href="<?= e($editBackUrl) ?>">← Назад к покупкам</a></p>
    <div class="panel">
        <div class="panel-head">
            <h3>Покупка #<?= (int)$editPurchase['id'] ?> <span class="muted">· <?= e((string)$editPurchase['title']) ?></span></h3>
            <span class="muted"><?= e((string)($editUser['email'] ?? 'пользователь удалён')) ?></span>
        </div>
        <?php acc_admin_purchase_form(null, $purchaseOld, $purchaseErrors, $editReturn, $editPurchase); ?>
    </div>

<?php elseif ($tab === 'roles'): ?>
    <div class="panel">
        <div class="panel-head"><h3>Роли команды <span class="muted">(<?= count($roles) ?>)</span></h3></div>
        <div class="acc-adm-note">
            <b>Как это работает.</b> Разработчик всегда имеет полный доступ. Роль (например, «Менеджер») открывает сотруднику только отмеченные разделы админки: он входит в личный кабинет по своей почте и паролю, видит там бейдж роли и кнопку «Админ-панель». Изменение разделов и снятие роли применяются мгновенно. Управлять ролями может только разработчик.
        </div>
        <?php if (!$roles): ?>
            <div class="empty-adm"><span>✦</span><p>Ролей пока нет. Создайте первую формой ниже — например, «Менеджер» с разделами «Обзор», «Заказы» и «Статистика».</p></div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="tbl">
                    <thead><tr><th>Роль</th><th>Разделы админ-панели</th><th>Участники</th><th style="text-align:right">Действия</th></tr></thead>
                    <tbody>
                    <?php foreach ($roles as $r): $rSecs = role_sections($r); ?>
                        <tr>
                            <td>
                                <b><?= e((string)$r['name']) ?></b>
                                <div class="td-sub">создана <?= e(ru_date((string)$r['created_at'])) ?></div>
                            </td>
                            <td>
                                <div style="display:flex;gap:5px;flex-wrap:wrap;max-width:420px">
                                    <?php foreach ($rSecs as $s): ?>
                                        <span class="acc-adm-pill"><?= e(admin_sections()[$s]['icon'] . ' ' . admin_sections()[$s]['label']) ?></span>
                                    <?php endforeach; ?>
                                </div>
                            </td>
                            <td><b><?= role_users_count((int)$r['id']) ?></b></td>
                            <td class="td-actions">
                                <a class="btn btn-ghost btn-sm" href="/admin/users?tab=roles&edit=<?= (int)$r['id'] ?>">Изменить</a>
                                <form method="post" style="display:inline" data-confirm="Удалить роль «<?= e((string)$r['name']) ?>»? Участники сразу потеряют доступ к админке.">
                                    <?= csrf_field() ?><input type="hidden" name="action" value="role_delete"><input type="hidden" name="role_id" value="<?= (int)$r['id'] ?>">
                                    <button class="btn btn-danger btn-sm" type="submit">Удалить</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="acc-adm-grid">
        <div class="panel">
            <div class="panel-head">
                <h3><?= $editRole ? 'Изменить роль: ' . e((string)$editRole['name']) : 'Новая роль' ?></h3>
                <?php if ($editRole): ?><a class="btn btn-ghost btn-sm" href="/admin/users?tab=roles">Отменить</a><?php endif; ?>
            </div>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="role_save">
                <input type="hidden" name="role_id" value="<?= $editRole ? (int)$editRole['id'] : 0 ?>">
                <label class="fld">
                    <span>Название роли</span>
                    <input type="text" name="name" value="<?= e((string)($editRole['name'] ?? '')) ?>" placeholder="Например, Менеджер" required minlength="2" maxlength="40">
                </label>
                <span style="display:block;font-size:13px;font-weight:700;margin:4px 0 8px">Разделы админ-панели</span>
                <div class="role-secs">
                    <?php $editSecs = $editRole ? role_sections($editRole) : []; foreach (admin_sections() as $key => $meta): ?>
                    <label class="role-sec">
                        <input type="checkbox" name="sections[]" value="<?= e($key) ?>" <?= in_array($key, $editSecs, true) ? 'checked' : '' ?>>
                        <span><b><?= e($meta['icon'] . ' ' . $meta['label']) ?></b><small><?= e($meta['hint']) ?></small></span>
                    </label>
                    <?php endforeach; ?>
                </div>
                <button class="btn btn-primary" type="submit"><?= $editRole ? 'Сохранить роль' : 'Создать роль' ?></button>
                <p class="hint">Отмеченные разделы появятся у сотрудника в админ-панели, остальные будут скрыты и закрыты.</p>
            </form>
        </div>

        <div class="panel">
            <div class="panel-head"><h3>Назначить роль</h3><span class="muted">по ID или email</span></div>
            <?php if ($roles): ?>
            <form method="post">
                <?= csrf_field() ?><input type="hidden" name="action" value="role_assign">
                <label class="fld">
                    <span>ID или email пользователя</span>
                    <input type="text" name="user" placeholder="12 или manager@mail.ru" required>
                </label>
                <label class="fld">
                    <span>Роль</span>
                    <select name="role_id" class="acc-adm-select" required>
                        <option value="">— выберите роль —</option>
                        <?php foreach ($roles as $r): ?>
                        <option value="<?= (int)$r['id'] ?>"><?= e((string)$r['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button class="btn btn-primary" type="submit">Назначить роль</button>
                <p class="hint">ID показан в личном кабинете рядом с именем. Сотрудник увидит бейдж роли и кнопку «Админ-панель» — доступ открывается сразу, повторный вход не нужен.</p>
            </form>
            <?php else: ?>
            <p class="hint" style="margin-top:0">Сначала создайте роль формой слева.</p>
            <?php endif; ?>

            <div class="acc-sep" style="height:1px;background:var(--line);margin:18px 0"></div>
            <div class="panel-head" style="padding:0 0 10px"><h3>Участники с ролями <span class="muted">(<?= count($roleMembers) ?>)</span></h3></div>
            <?php if (!$roleMembers): ?>
                <p class="hint" style="margin:0">Пока никому не назначена роль.</p>
            <?php else: ?>
                <?php foreach ($roleMembers as $m): $mRole = $rolesById[(int)$m['role_id']] ?? null; ?>
                <div class="acc-adm-profile" style="padding:8px 0;border-bottom:1px dashed var(--line)">
                    <span class="acc-adm-ava"><?= e(acc_initials((string)$m['name'], (string)$m['email'])) ?></span>
                    <div style="flex:1;min-width:160px">
                        <a class="td-title" href="/admin/users?tab=user&id=<?= (int)$m['id'] ?>"><?= e((string)$m['name'] ?: 'Без имени') ?></a>
                        <div class="td-sub"><?= e((string)$m['email']) ?> · ID <?= (int)$m['id'] ?></div>
                    </div>
                    <span class="acc-adm-pill role"><?= e((string)($mRole['name'] ?? '—')) ?></span>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

<?php elseif ($tab === 'access'): ?>
    <div class="panel">
        <div class="panel-head"><h3>Доступ к личным кабинетам</h3><span class="muted">можно менять в любой момент</span></div>
        <div class="acc-adm-note">
            <b>Как это работает.</b> Регистрация и вход отключаются независимо. При закрытом входе обычные пользователи видят экран технических работ, а профиль разработчика может войти через ссылку «Вход для разработчика» на этой странице. Уже открытые сессии остаются активными.
        </div>

        <div class="acc-adm-toggle">
            <div>
                <b>Регистрация новых пользователей</b>
                <p>Когда выключено — страница регистрации показывает текст ниже, новые аккаунты не создаются.</p>
            </div>
            <form method="post">
                <?= csrf_field() ?><input type="hidden" name="action" value="toggle_reg">
                <button class="acc-adm-switch <?= acc_reg_open() ? 'on' : 'off' ?>" type="submit" role="switch" aria-checked="<?= acc_reg_open() ? 'true' : 'false' ?>" title="<?= acc_reg_open() ? 'Отключить регистрацию' : 'Включить регистрацию' ?>"><i></i></button>
            </form>
        </div>

        <div class="acc-adm-toggle">
            <div>
                <b>Вход в личные кабинеты</b>
                <p>Когда выключено — пользователи не могут войти, но профиль разработчика имеет доступ всегда. Пароль админки в «Настройках» тоже продолжает работать.</p>
            </div>
            <form method="post">
                <?= csrf_field() ?><input type="hidden" name="action" value="toggle_login">
                <button class="acc-adm-switch <?= acc_login_open() ? 'on' : 'off' ?>" type="submit" role="switch" aria-checked="<?= acc_login_open() ? 'true' : 'false' ?>" title="<?= acc_login_open() ? 'Отключить вход' : 'Включить вход' ?>"><i></i></button>
            </form>
        </div>
    </div>

    <div class="panel">
        <div class="panel-head"><h3>Тексты и объявление</h3><span class="muted">показываются пользователям</span></div>
        <form method="post">
            <?= csrf_field() ?><input type="hidden" name="action" value="save_notes">
            <div class="fld-row">
                <label class="fld">
                    <span>Текст при закрытой регистрации</span>
                    <textarea name="reg_note" rows="3" maxlength="300"><?= e(acc_setting('accounts_reg_note', '')) ?></textarea>
                </label>
                <label class="fld">
                    <span>Текст при закрытом входе</span>
                    <textarea name="login_note" rows="3" maxlength="300"><?= e(acc_setting('accounts_login_note', '')) ?></textarea>
                </label>
            </div>
            <label class="fld">
                <span>Объявление в личном кабинете (необязательно)</span>
                <textarea name="cabinet_notice" rows="2" maxlength="600" placeholder="Например: с 20 по 25 декабря отвечаю медленнее — праздники ✦"><?= e(acc_setting('accounts_notice', '')) ?></textarea>
            </label>
            <button class="btn btn-primary" type="submit">Сохранить тексты</button>
        </form>
    </div>

    <div class="panel">
        <div class="panel-head"><h3>Профиль разработчика</h3><span class="muted">один аккаунт с доступом к админке</span></div>
        <?php if ($devUser): ?>
            <div class="acc-adm-profile" style="margin-bottom:18px">
                <span class="acc-adm-ava"><?= e(acc_initials((string)$devUser['name'], (string)$devUser['email'])) ?></span>
                <div style="flex:1">
                    <b><?= e((string)$devUser['name'] ?: 'Без имени') ?></b>
                    <div class="muted" style="font-size:12.5px"><?= e((string)$devUser['email']) ?> · ID <?= (int)$devUser['id'] ?></div>
                </div>
                <a class="btn btn-ghost btn-sm" href="/admin/users?tab=user&id=<?= (int)$devUser['id'] ?>">Открыть профиль</a>
            </div>
            <p class="hint" style="margin-top:0">Вход на сайте по этой почте и паролю открывает личный кабинет и админ-панель. Пароль админки из «Настроек» остаётся резервным.</p>
            <form method="post" data-confirm="Снять роль разработчика?">
                <?= csrf_field() ?><input type="hidden" name="action" value="clear_dev">
                <button class="btn btn-ghost btn-sm" type="submit">Снять роль</button>
            </form>
        <?php else: ?>
            <p class="hint" style="margin-top:0">Профиль разработчика пока не выбран. Найдите себя в списке пользователей и нажмите «Сделать разработчиком» — или назначьте по ID/email здесь.</p>
            <form method="post" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end">
                <?= csrf_field() ?><input type="hidden" name="action" value="set_dev">
                <label class="fld" style="flex:1;min-width:220px;margin-bottom:0">
                    <span>ID или email пользователя</span>
                    <input type="text" name="user" placeholder="12 или you@example.ru" required>
                </label>
                <button class="btn btn-primary" type="submit">Назначить разработчиком</button>
            </form>
        <?php endif; ?>
    </div>

    <div class="panel">
        <div class="panel-head"><h3>Как добавить покупку</h3></div>
        <ol style="margin:0;padding-left:20px;color:var(--mut);font-size:13.5px;line-height:1.8">
            <li>Клиент регистрируется на сайте и присылает вам свой ID из кабинета.</li>
            <li>Откройте «Покупки» → «Добавить покупку» или карточку пользователя.</li>
            <li>Укажите название, сумму, дату и при необходимости ссылку на материалы.</li>
            <li>Покупка сразу появится в личном кабинете клиента.</li>
        </ol>
    </div>
<?php endif; ?>

<script>
(function(){
    var select = document.querySelector('[data-fill-product]');
    if (!select) return;
    select.addEventListener('change', function(){
        var opt = select.options[select.selectedIndex];
        if (!opt || !opt.value) return;
        var form = select.closest('form');
        if (!form) return;
        var title = form.querySelector('[name="title"]');
        var amount = form.querySelector('[name="amount"]');
        if (title) title.value = opt.getAttribute('data-title') || '';
        if (amount) amount.value = opt.getAttribute('data-price') || '';
    });
})();
</script>

<?php admin_footer(); ?>