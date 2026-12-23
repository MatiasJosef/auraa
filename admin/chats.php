<?php
declare(strict_types=1);
/**
 * Админка → Чаты. Список переписок по заказам и глобальные настройки чатов.
 */
require_once __DIR__ . '/partials.php';
require_admin();
biz_schema();
ctr_schema();
chat_schema();
chat_sync_purchases();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if ((string)($_POST['action'] ?? '') === 'chat_settings') {
        set_setting('chat_enabled', isset($_POST['chat_enabled']) ? '1' : '0');
        set_setting('chat_client_write', isset($_POST['chat_client_write']) ? '1' : '0');
        flash('Настройки чатов сохранены ✦');
        redirect('/admin/chats.php');
    }
    redirect('/admin/chats.php');
}

$show = (string)($_GET['show'] ?? 'active');
if (!in_array($show, ['active', 'archive', 'all'], true)) {
    $show = 'active';
}
if ($show === 'archive') {
    $rows = chat_threads_all(true);
} elseif ($show === 'all') {
    $rows = array_merge(chat_threads_all(false), chat_threads_all(true));
} else {
    $rows = chat_threads_all(false);
}

$activeCount  = chat_thread_count(false);
$archiveCount = chat_thread_count(true);
$unreadTotal  = chat_unread_staff_total();

admin_header('Чаты с клиентами', 'chats');
?>

<div class="ch-topbar">
    <div class="ch-topbar-left">
        <span class="ch-topbar-note">Переписка по заказам: статусы, материалы, договоры и задачи — всё в одном окне.</span>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
        <span class="sales-pill <?= $unreadTotal ? 'on' : 'off' ?>"><span class="dot"></span>Непрочитанных: <?= (int)$unreadTotal ?></span>
    </div>
</div>

<details class="panel ch-settings">
    <summary>Настройки доступа к чатам</summary>
    <p class="hint" style="margin:10px 0 0">Кто видит чаты в админке, настраивается ролями: «Аккаунты» → «Роли» → отметьте раздел «Чаты». Разработчик всегда имеет полный доступ. Здесь — общие переключатели для клиентов.</p>
    <form method="post" style="margin-top:12px">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="chat_settings">
        <div class="ch-settings-grid">
            <label class="ch-check">
                <input type="checkbox" name="chat_enabled" value="1" <?= chat_enabled() ? 'checked' : '' ?>>
                <span><b>Чаты в личном кабинете включены</b><br>Клиенты видят раздел «Чаты» и переписку по своим заказам.</span>
            </label>
            <label class="ch-check">
                <input type="checkbox" name="chat_client_write" value="1" <?= chat_client_write() ? 'checked' : '' ?>>
                <span><b>Клиенты могут писать</b><br>Снимите галочку, чтобы временно запретить новые сообщения всем клиентам.</span>
            </label>
        </div>
        <button type="submit" class="btn btn-primary btn-sm" style="margin-top:14px">Сохранить</button>
    </form>
</details>

<div class="panel" style="margin-top:18px">
    <div class="panel-head">
        <h3>Чаты <span class="muted">(<?= count($rows) ?>)</span></h3>
        <span class="hint">Активных: <?= (int)$activeCount ?> · в архиве: <?= (int)$archiveCount ?></span>
    </div>

    <div class="fchips">
        <a class="fchip <?= $show === 'active' ? 'active' : '' ?>" href="/admin/chats.php">Активные <b><?= (int)$activeCount ?></b></a>
        <a class="fchip <?= $show === 'archive' ? 'active' : '' ?>" href="/admin/chats.php?show=archive">Архив <b><?= (int)$archiveCount ?></b></a>
        <a class="fchip <?= $show === 'all' ? 'active' : '' ?>" href="/admin/chats.php?show=all">Все <b><?= (int)$activeCount + (int)$archiveCount ?></b></a>
    </div>

    <?php if (!$rows): ?>
        <div class="empty-adm">
            <span>✦</span>
            <p>Чатов пока нет. Они создаются автоматически для каждой покупки клиента — добавьте покупку в разделе «Аккаунты», и чат появится здесь.</p>
            <a class="btn btn-primary" href="/admin/users.php?tab=purchases">К покупкам</a>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="tbl">
                <thead><tr>
                    <th>Заказ</th><th>Клиент</th><th>Статус</th><th>Дедлайн</th><th>Последнее сообщение</th><th style="text-align:center">Не прочитано</th><th style="text-align:right"></th>
                </tr></thead>
                <tbody>
                <?php foreach ($rows as $t):
                    $late   = chat_is_late($t);
                    $unread = chat_unread_staff((int)$t['id']);
                    $last   = chat_last_message((int)$t['id']);
                    ?>
                    <tr class="<?= (int)$t['archived'] === 1 ? 'row-off' : '' ?>">
                        <td>
                            <a class="td-title" href="/admin/chat.php?id=<?= (int)$t['id'] ?>"><?= e((string)$t['title']) ?></a>
                            <div class="td-sub">
                                № <?= e((string)$t['order_no'] !== '' ? (string)$t['order_no'] : '#' . (int)$t['id']) ?>
                                · <?= money((int)$t['price']) ?>
                                <?php if ((int)$t['archived'] === 1): ?><span class="muted">· архив</span><?php endif; ?>
                            </div>
                        </td>
                        <td>
                            <?= e((string)$t['client_name'] !== '' ? (string)$t['client_name'] : '—') ?>
                            <?php if ((string)$t['contact'] !== ''): ?><div class="td-sub"><?= e((string)$t['contact']) ?></div><?php endif; ?>
                        </td>
                        <td><span class="ch-pill st-<?= e((string)$t['status']) ?>"><?= e(order_status_label((string)$t['status'])) ?></span></td>
                        <td>
                            <?php if ((string)$t['deadline'] !== ''): ?>
                                <span class="<?= $late ? 'deadline-late' : '' ?>"><?= e(ru_date((string)$t['deadline'])) ?></span>
                                <?php if ($late): ?><div class="td-sub deadline-late">просрочен</div><?php endif; ?>
                            <?php else: ?><span class="muted">—</span><?php endif; ?>
                        </td>
                        <td class="td-item">
                            <?php if ($last): ?>
                                <span class="muted"><?= e((string)$last['sender'] === 'client' ? 'клиент' : 'команда') ?>:</span>
                                <?= e(chat_preview((int)$t['id'])) ?>
                                <div class="td-sub"><?= e(ru_date((string)$last['created_at'], true)) ?></div>
                            <?php else: ?><span class="muted">пусто</span><?php endif; ?>
                        </td>
                        <td style="text-align:center">
                            <?php if ($unread): ?><span class="ch-unread"><?= (int)$unread ?></span><?php else: ?><span class="muted">—</span><?php endif; ?>
                        </td>
                        <td class="td-actions" style="text-align:right">
                            <a class="btn btn-ghost btn-sm" href="/admin/chat.php?id=<?= (int)$t['id'] ?>">Открыть</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="panel">
    <div class="panel-head"><h3>Как устроен чат</h3></div>
    <ul class="tips">
        <li><b>Чат = покупка.</b> Для каждой покупки клиента автоматически создаётся отдельный чат с полной карточкой заказа: статус, дедлайн, сумма, ТЗ.</li>
        <li><b>Реальное время.</b> Новые сообщения, смена статуса, материалы, договор и задачи появляются у клиента без перезагрузки страницы.</li>
        <li><b>Внутренние заметки.</b> Переключите вкладку «Заметка» — сообщение увидит только команда, клиент его не получит.</li>
        <li><b>Таскбар.</b> Задачи ведутся как в трекере. Кнопка «Показать задачи клиенту» раскрывает список покупателю — без возможности менять.</li>
        <li><b>Доступ по ролям.</b> Роль «Менеджер» можно допустить к чатам в разделе «Аккаунты» → «Роли», отметив раздел «Чаты». Менеджер пишет клиенту со своим именем и баннером роли.</li>
    </ul>
</div>

<?php admin_footer(); ?>
