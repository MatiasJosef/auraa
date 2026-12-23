<?php
declare(strict_types=1);
/**
 * Админка → Чат по заказу. Рабочее место команды: сообщения клиенту,
 * внутренние заметки, карточка заказа, материалы, договор и таскбар.
 */
require_once __DIR__ . '/partials.php';
require_admin();
biz_schema();
ctr_schema();
chat_schema();

$id     = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$thread = chat_find_thread($id);
if (!$thread) {
    flash('Чат не найден.', 'err');
    redirect('/admin/chats');
}

$back = '/admin/chat?id=' . $id;

/* =====================================================================
   ДЕЙСТВИЯ
   ===================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'save_order') {
        $item     = trim((string)($_POST['item'] ?? ''));
        $priceRaw = trim((string)($_POST['price'] ?? ''));
        $prepayRaw = trim((string)($_POST['prepay'] ?? ''));
        $status   = (string)($_POST['status'] ?? (string)$thread['status']);
        $deadline = trim((string)($_POST['deadline'] ?? ''));
        $client   = trim((string)($_POST['client_name'] ?? ''));
        $contact  = trim((string)($_POST['contact'] ?? ''));
        $tz       = trim((string)($_POST['tz'] ?? ''));

        $errors = [];
        if (mb_strlen($item, 'UTF-8') > 255) $errors[] = 'Описание заказа — до 255 символов.';
        if ($priceRaw !== '' && !ctype_digit($priceRaw)) $errors[] = 'Сумма — целое число, например 2990.';
        if ($prepayRaw !== '' && !ctype_digit($prepayRaw)) $errors[] = 'Аванс — целое число.';
        if (!isset(order_statuses()[$status])) $status = (string)$thread['status'];
        if ($deadline !== '') {
            $d = DateTime::createFromFormat('Y-m-d', $deadline);
            if (!$d || $d->format('Y-m-d') !== $deadline) $errors[] = 'Дедлайн — корректная дата или пусто.';
        }
        $price  = (int)($priceRaw !== '' ? $priceRaw : $thread['price']);
        $prepay = (int)($prepayRaw !== '' ? $prepayRaw : $thread['prepay']);
        if ($prepay > $price && $price > 0) $errors[] = 'Аванс не может быть больше суммы заказа.';

        if ($errors) {
            flash(implode(' ', $errors), 'err');
        } else {
            db()->prepare('UPDATE chat_threads SET item=?, price=?, prepay=?, status=?, deadline=?, client_name=?, contact=?, tz=?, updated_at=? WHERE id=?')
                ->execute([$item, $price, $prepay, $status, $deadline, $client, $contact, $tz !== '' ? $tz : null, date('Y-m-d H:i:s'), $id]);

            if ($status !== (string)$thread['status']) {
                chat_system($id, 'Статус заказа: «' . order_status_label((string)$thread['status']) . '» → «' . order_status_label($status) . '»');
            }
            if ($deadline !== (string)$thread['deadline']) {
                chat_system($id, $deadline === '' ? 'Дедлайн снят' : 'Дедлайн: ' . ru_date($deadline));
            }
            if ($price !== (int)$thread['price']) {
                chat_system($id, 'Сумма заказа: ' . money((int)$thread['price']) . ' → ' . money($price));
            }
            if ($prepay !== (int)$thread['prepay']) {
                chat_system($id, 'Аванс: ' . money((int)$thread['prepay']) . ' → ' . money($prepay));
            }
            flash('Карточка заказа обновлена ✦');
        }
        redirect($back);
    }

    if ($action === 'toggle_lock') {
        $open = (int)$thread['chat_open'] === 1 ? 0 : 1;
        db()->prepare('UPDATE chat_threads SET chat_open = ?, updated_at = ? WHERE id = ?')
            ->execute([$open, date('Y-m-d H:i:s'), $id]);
        chat_system($id, $open ? 'Разработчик снова открыл чат для сообщений' : 'Разработчик временно закрыл чат для новых сообщений');
        flash($open ? 'Клиент снова может писать в чат ✦' : 'Возможность писать в чат приостановлена ✦');
        redirect($back);
    }

    if ($action === 'toggle_tasks') {
        $pub = (int)$thread['task_public'] === 1 ? 0 : 1;
        db()->prepare('UPDATE chat_threads SET task_public = ?, updated_at = ? WHERE id = ?')
            ->execute([$pub, date('Y-m-d H:i:s'), $id]);
        flash($pub ? 'Таскбар раскрыт клиенту ✦' : 'Таскбар скрыт от клиента ✦');
        redirect($back);
    }

    if ($action === 'close_thread') {
        $status = in_array((string)$thread['status'], ['done', 'cancel'], true) ? (string)$thread['status'] : 'done';
        db()->prepare('UPDATE chat_threads SET archived = 1, chat_open = 0, status = ?, updated_at = ? WHERE id = ?')
            ->execute([$status, date('Y-m-d H:i:s'), $id]);
        chat_system($id, 'Заказ завершён — чат закрыт. Переписка и материалы сохранены в архиве.');
        flash('Чат закрыт и перенесён в архив ✦');
        redirect($back);
    }

    if ($action === 'reopen_thread') {
        db()->prepare('UPDATE chat_threads SET archived = 0, chat_open = 1, updated_at = ? WHERE id = ?')
            ->execute([date('Y-m-d H:i:s'), $id]);
        chat_system($id, 'Чат снова открыт — можно продолжить переписку.');
        flash('Чат возвращён из архива ✦');
        redirect($back);
    }

    if ($action === 'add_material') {
        $title    = trim((string)($_POST['material_title'] ?? ''));
        $url      = acc_safe_link((string)($_POST['material_url'] ?? ''));
        $note     = trim((string)($_POST['material_note'] ?? ''));
        $distSlug = trim((string)($_POST['dist_slug'] ?? ''));

        if ($distSlug !== '') {
            // Выдача готового сайта из /dist: ключ создаётся сам и привязывается к чату
            $pkg = dist_package($distSlug);
            if (!$pkg) {
                flash('Сайт не найден в /dist. Обновите список и попробуйте снова.', 'err');
                redirect($back . '#materials');
            }
            $issue = dist_issue([
                'slug'      => $distSlug,
                'user_id'   => (int)$thread['user_id'],
                'purchase_id' => (int)$thread['purchase_id'],
                'thread_id' => $id,
                'days'      => (int)($_POST['dist_days'] ?? 30),
                'max_uses'  => 1,
                'note'      => 'Выдано в чате #' . $id,
                'created_by'=> chat_staff_identity()['name'],
            ]);
            if (!$issue['ok']) {
                flash($issue['error'], 'err');
                redirect($back . '#materials');
            }
            $autoTitle = 'Исходники сайта «' . (string)$pkg['title'] . '»';
            $autoNote  = $note !== ''
                ? $note
                : 'Одноразовая ссылка на архив. Внутри — HTML, CSS, JS, картинки и шрифты. Установка: 1) распакуйте архив; 2) загрузите файлы в public_html; 3) откройте домен.';
            chat_material_add($id, $autoTitle, $issue['link'], $autoNote);
            flash('✦ Сайт «' . (string)$pkg['title'] . '» выдан: ключ создан, материал появился у клиента.', 'ok');
            redirect($back . '#materials');
        }

        if ($title === '' || mb_strlen($title, 'UTF-8') > 190) {
            flash('Название материала — от 1 до 190 символов.', 'err');
        } elseif ($url === '') {
            flash('Ссылка на материал должна начинаться с https:// или /.', 'err');
        } elseif (mb_strlen($note, 'UTF-8') > 2000) {
            flash('Комментарий к материалу — до 2000 символов.', 'err');
        } else {
            chat_material_add($id, $title, $url, $note);
            flash('Материал добавлен — клиент увидит его сразу ✦');
        }
        redirect($back . '#materials');
    }

    if ($action === 'del_material') {
        chat_material_delete($id, (int)($_POST['material_id'] ?? 0));
        flash('Материал удалён.');
        redirect($back . '#materials');
    }

    if ($action === 'attach_contract') {
        $cid = (int)($_POST['contract_id'] ?? 0);
        $ctr = $cid > 0 ? ctr_find($cid) : null;
        if (!$ctr) {
            flash('Выберите договор из списка — или создайте новый в разделе «Договора».', 'err');
        } else {
            $alreadySigned = ctr_signature_row($cid) !== null;
            $status = $alreadySigned ? 'signed' : 'pending';
            db()->prepare('UPDATE chat_threads SET contract_id = ?, contract_status = ?, updated_at = ? WHERE id = ?')
                ->execute([$cid, $status, date('Y-m-d H:i:s'), $id]);
            chat_add_message($id, 'staff', 'contract', 'Договор № ' . (string)$ctr['num'], [
                'contract_id' => $cid,
                'num'         => (string)$ctr['num'],
                'doc_date'    => (string)$ctr['doc_date'],
                'status'      => $status,
            ]);
            flash($alreadySigned ? 'Договор прикреплён — он уже подписан клиентом ✦' : 'Договор отправлен клиенту на подпись ✦');
        }
        redirect($back . '#contract');
    }

    if ($action === 'add_task') {
        $title = trim((string)($_POST['task_title'] ?? ''));
        if ($title === '' || mb_strlen($title, 'UTF-8') > 255) {
            flash('Задача — от 1 до 255 символов.', 'err');
        } else {
            chat_task_add($id, $title, 1);
            flash('Задача добавлена ✦');
        }
        redirect($back . '#tasks');
    }

    if ($action === 'task_toggle') {
        chat_task_toggle((int)($_POST['task_id'] ?? 0), $id);
        redirect($back . '#tasks');
    }

    if ($action === 'task_public') {
        $tid = (int)($_POST['task_id'] ?? 0);
        $st = db()->prepare('SELECT is_public FROM chat_tasks WHERE id = ? AND thread_id = ?');
        $st->execute([$tid, $id]);
        $cur = $st->fetchColumn();
        if ($cur !== false) {
            db()->prepare('UPDATE chat_tasks SET is_public = ? WHERE id = ?')->execute([(int)$cur === 1 ? 0 : 1, $tid]);
        }
        redirect($back . '#tasks');
    }

    if ($action === 'del_task') {
        db()->prepare('DELETE FROM chat_tasks WHERE id = ? AND thread_id = ?')->execute([(int)($_POST['task_id'] ?? 0), $id]);
        flash('Задача удалена.');
        redirect($back . '#tasks');
    }

    redirect($back);
}

/* =====================================================================
   РЕНДЕР
   ===================================================================== */
$thread    = chat_find_thread($id) ?: $thread;
$messages  = chat_messages_all($id, 'staff');
$lastId    = chat_last_message_id($id);
$contracts = ctr_all();
$staffWho  = chat_staff_identity();
chat_touch($id, 'staff');

$messagesHtml = '';
foreach ($messages as $m) {
    $messagesHtml .= chat_render_message($m, 'staff');
}

admin_header('Чат: ' . (string)$thread['title'], 'chats');
?>

<div class="ch-topbar">
    <div class="ch-topbar-left">
        <a class="ch-back" href="/admin/chats">← Все чаты</a>
        <h1><?= e((string)$thread['title']) ?></h1>
    </div>
    <span class="ch-topbar-note">
        Клиент: <b><?= e((string)$thread['client_name'] !== '' ? (string)$thread['client_name'] : '—') ?></b>
        <?php if ((string)$thread['contact'] !== ''): ?> · <?= e((string)$thread['contact']) ?><?php endif; ?>
        · вы: <?= e((string)$staffWho['name']) ?> (<?= e((string)$staffWho['role']) ?>)
    </span>
    <div class="tq-top-actions">
        <a class="tq-viewbtn" href="/admin/tasks?id=<?= (int)$thread['id'] ?>">Таскбар ↗</a>
    </div>
</div>

<div class="ch-shell ch-shell--admin"
     id="chApp"
     data-thread="<?= (int)$thread['id'] ?>"
     data-role="staff"
     data-since="<?= (int)$lastId ?>"
     data-csrf="<?= e(csrf_token()) ?>"
     data-poll="4000">

    <section class="ch-main">
        <header class="ch-head">
            <div class="ch-head-main">
                <div class="ch-head-title"><?= e((string)$thread['item'] !== '' ? (string)$thread['item'] : (string)$thread['title']) ?></div>
                <div class="ch-head-meta" id="chHeadMeta"><?= chat_render_head_meta($thread) ?></div>
            </div>
            <span class="ch-head-live"><i></i> в реальном времени</span>
        </header>

        <div class="ch-msgs" id="chMsgs" aria-live="polite">
            <?= $messagesHtml !== '' ? $messagesHtml : '<div class="ch-sys"><span>Чат пуст — напишите клиенту.</span></div>' ?>
        </div>

        <div class="ch-composer">
            <div class="ch-tabs" role="tablist" aria-label="Кому адресовано сообщение">
                <button type="button" class="ch-tab is-active" data-ch-tab="client" role="tab">Сообщение клиенту</button>
                <button type="button" class="ch-tab" data-ch-tab="internal" role="tab">Внутренняя заметка</button>
            </div>
            <form id="chForm" method="post" action="/chat-api.php">
                <input type="hidden" name="internal" id="chInternal" value="0">
                <div class="ch-composer-box">
                    <textarea id="chInput" name="body" rows="1" maxlength="4000"
                              placeholder="Сообщение клиенту…" aria-label="Сообщение"></textarea>
                    <button class="ch-send" id="chSend" type="submit" title="Отправить" aria-label="Отправить сообщение">
                        <svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M22 2 11 13"/><path d="M22 2 15 22l-4-9-9-4Z"/>
                        </svg>
                    </button>
                </div>
                <div class="ch-composer-hint">
                    <span>Enter — отправить · Shift+Enter — перенос строки</span>
                    <span>Заметка видна только команде</span>
                </div>
            </form>
        </div>
    </section>

    <aside class="ch-info" aria-label="Панель заказа">
        <!-- Карточка заказа -->
        <div class="ch-panel" id="order">
            <div class="ch-panel-label"><?= acc_icon('bag', 13) ?> Карточка заказа</div>
            <form method="post" class="ch-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_order">
                <input type="hidden" name="id" value="<?= (int)$thread['id'] ?>">
                <label>Что заказано
                    <input type="text" name="item" maxlength="255" value="<?= e((string)$thread['item']) ?>" placeholder="Например: сайт-визитка под ключ">
                </label>
                <div class="ch-grid2">
                    <label>Сумма, ₽
                        <input type="number" name="price" min="0" step="1" value="<?= (int)$thread['price'] ?>">
                    </label>
                    <label>Аванс, ₽
                        <input type="number" name="prepay" min="0" step="1" value="<?= (int)$thread['prepay'] ?>">
                    </label>
                </div>
                <div class="ch-grid2">
                    <label>Статус
                        <select name="status">
                            <?php foreach (order_statuses() as $k => $label): ?>
                                <option value="<?= e($k) ?>" <?= (string)$thread['status'] === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Дедлайн
                        <input type="date" name="deadline" value="<?= e((string)$thread['deadline']) ?>">
                    </label>
                </div>
                <label>Имя клиента
                    <input type="text" name="client_name" maxlength="160" value="<?= e((string)$thread['client_name']) ?>">
                </label>
                <label>Контакт
                    <input type="text" name="contact" maxlength="255" value="<?= e((string)$thread['contact']) ?>">
                </label>
                <label>ТЗ / описание
                    <textarea name="tz" rows="3" maxlength="5000" placeholder="Пожелания, структура, тексты…"><?= e((string)$thread['tz']) ?></textarea>
                </label>
                <button type="submit" class="btn btn-primary btn-sm">Сохранить карточку</button>
            </form>
        </div>

        <!-- Настройки чата -->
        <div class="ch-panel">
            <div class="ch-panel-label"><?= acc_icon('settings', 13) ?> Настройки чата</div>
            <div class="ch-toggle-row" style="margin-bottom:10px">
                <span>Клиент может писать</span>
                <form method="post" class="inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="toggle_lock">
                    <input type="hidden" name="id" value="<?= (int)$thread['id'] ?>">
                    <button type="submit" class="ch-switch <?= (int)$thread['chat_open'] === 1 ? 'is-on' : '' ?>"
                            title="<?= (int)$thread['chat_open'] === 1 ? 'Закрыть возможность писать' : 'Разрешить писать' ?>"
                            aria-label="Переключить возможность писать клиенту"></button>
                </form>
            </div>
            <div class="ch-toggle-row" style="margin-bottom:10px">
                <span>Показать задачи клиенту</span>
                <form method="post" class="inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="toggle_tasks">
                    <input type="hidden" name="id" value="<?= (int)$thread['id'] ?>">
                    <button type="submit" class="ch-switch <?= (int)$thread['task_public'] === 1 ? 'is-on' : '' ?>"
                            title="<?= (int)$thread['task_public'] === 1 ? 'Скрыть таскбар' : 'Раскрыть таскбар клиенту' ?>"
                            aria-label="Переключить видимость задач"></button>
                </form>
            </div>
            <?php if ((int)$thread['archived'] === 1): ?>
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="reopen_thread">
                    <input type="hidden" name="id" value="<?= (int)$thread['id'] ?>">
                    <button type="submit" class="btn btn-ghost btn-sm">Вернуть чат из архива</button>
                </form>
            <?php else: ?>
                <form method="post" data-confirm="Закрыть чат и завершить заказ? Клиент больше не сможет писать, но вся переписка сохранится в архиве.">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="close_thread">
                    <input type="hidden" name="id" value="<?= (int)$thread['id'] ?>">
                    <button type="submit" class="btn btn-danger btn-sm">Закрыть чат и завершить заказ</button>
                </form>
            <?php endif; ?>
        </div>

        <!-- Материалы -->
        <div class="ch-panel" id="materials">
            <div class="ch-panel-label"><?= acc_icon('download', 13) ?> Материалы</div>
            <form method="post" class="ch-form" id="chMaterialForm">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="add_material">
                <input type="hidden" name="id" value="<?= (int)$thread['id'] ?>">
                <select name="dist_slug" class="acc-adm-select" style="width:100%">
                    <option value="">— выдать сайт из /dist (ключ создастся сам) —</option>
                    <?php foreach (dist_packages() as $dp): ?>
                        <option value="<?= e((string)$dp['slug']) ?>"><?= e((string)$dp['title']) ?> · <?= (int)$dp['files'] ?> файлов · <?= e(dist_format_size((int)$dp['zip_size'])) ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="dist_days" class="acc-adm-select" style="width:100%;margin-top:6px">
                    <option value="7">ключ на 7 дней</option>
                    <option value="30" selected>ключ на 30 дней</option>
                    <option value="90">ключ на 90 дней</option>
                    <option value="0">ключ бессрочный</option>
                </select>
                <input type="text" name="material_title" maxlength="190" placeholder="Название (только для ручной ссылки)">
                <input type="text" name="material_url" maxlength="500" placeholder="Ссылка (только для ручной ссылки)">
                <textarea name="material_note" rows="2" maxlength="2000" placeholder="Комментарий (необязательно)"></textarea>
                <button type="submit" class="btn btn-ghost btn-sm">+ Добавить материал / выдать сайт</button>
                <small class="hint" style="display:block;margin-top:6px">Выберите сайт — ключ выпустится автоматически, материал сразу появится у клиента. Ссылку также можно скопировать в разделе «Выдача сайтов».</small>
            </form>
            <div id="chMaterials" style="margin-top:10px"><?= chat_render_materials($thread, true) ?></div>
            <?php $threadDistKeys = dist_keys_for_thread((int)$thread['id']); if ($threadDistKeys): ?>
            <div class="ch-panel-label" style="margin-top:14px"><?= acc_icon('download', 13) ?> Ключи выдачи</div>
            <div class="ch-panel-list">
                <?php foreach ($threadDistKeys as $dk): $dv = dist_status_view($dk); ?>
                <div class="ch-file">
                    <span class="ch-file-ico">⤓</span>
                    <div class="ch-file-main">
                        <b><?= e((string)$dk['title']) ?></b>
                        <span><code><?= e((string)$dk['key_code']) ?></code> · <?= (int)$dk['uses'] ?>/<?= (int)$dk['max_uses'] ?> · <?= e($dv['label']) ?><?= (string)$dk['expires_at'] !== '' ? ' до ' . e(ru_date(substr((string)$dk['expires_at'], 0, 10))) : '' ?></span>
                    </div>
                    <a class="ch-file-link" href="<?= e(dist_key_link($dk)) ?>" target="_blank" rel="noopener" title="Открыть страницу скачивания">↗</a>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>

        <!-- Договор -->
        <div class="ch-panel" id="contract">
            <div class="ch-panel-label"><?= acc_icon('shield', 13) ?> Договор</div>
            <div id="chContract"><?= chat_render_contract($thread, true) ?></div>
            <form method="post" class="ch-form" style="margin-top:10px">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="attach_contract">
                <input type="hidden" name="id" value="<?= (int)$thread['id'] ?>">
                <select name="contract_id" required>
                    <option value="0">— выбрать договор —</option>
                    <?php foreach ($contracts as $c): ?>
                        <option value="<?= (int)$c['id'] ?>">№ <?= e((string)$c['num']) ?> от <?= e(ru_date((string)$c['doc_date'])) ?> · <?= e((string)$c['client_name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-ghost btn-sm" <?= $contracts ? '' : 'disabled' ?>>Отправить на подпись</button>
            </form>
            <?php if (!$contracts): ?>
                <p class="ch-empty" style="margin-top:8px">Договоров пока нет — <a href="/admin/contracts" style="color:var(--c)">создать в разделе «Договора»</a>.</p>
            <?php endif; ?>
        </div>

        <!-- Таскбар -->
        <div class="ch-panel" id="tasks">
            <div class="ch-panel-label"><?= acc_icon('spark', 13) ?> Таскбар</div>
            <form method="post" class="inline" style="margin-bottom:10px">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="toggle_tasks">
                <input type="hidden" name="id" value="<?= (int)$thread['id'] ?>">
                <button type="submit" class="tq-pub<?= (int)$thread['task_public'] === 1 ? ' is-on' : '' ?>"
                        aria-pressed="<?= (int)$thread['task_public'] === 1 ? 'true' : 'false' ?>">
                    <i></i><span><?= (int)$thread['task_public'] === 1 ? 'Таскбар виден клиенту' : 'Таскбар скрыт от клиента' ?></span>
                </button>
            </form>
            <div id="chTasks"><?= chat_render_tasks($thread, true) ?></div>
            <a class="tq-mini-link" style="margin-top:10px" href="/admin/tasks?id=<?= (int)$thread['id'] ?>">Открыть таскбар целиком ↗</a>
        </div>
    </aside>
</div>

<script src="/assets/js/chat.min.js?v=<?= @filemtime(dirname(__DIR__) . '/assets/js/chat.min.js') ?: 1 ?>" defer></script>
<?php admin_footer(); ?>
