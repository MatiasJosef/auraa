<?php
declare(strict_types=1);

/**
 * Личный кабинет → чат по заказу.
 * Клиент видит ход работы: сообщения команды, статусы, материалы,
 * договор и задачи (если разработчик раскрыл таскбар).
 */

require_once __DIR__ . '/lib/account.php';
require_once __DIR__ . '/lib/account_ui.php';
require_once __DIR__ . '/lib/contracts.php';
require_once __DIR__ . '/lib/chat.php';

acc_boot();
chat_schema();
ctr_schema();

$user     = acc_require_user();

if (!chat_enabled()) {
    acc_page_start(['title' => 'Чаты', 'active' => 'chats', 'desc' => 'Чаты по заказам в личном кабинете.']);
    ?>
    <div class="acc-wrap acc-wrap--narrow" style="margin-top:20px">
        <div class="acc-card acc-card--center">
            <div class="acc-maint-ico"><?= acc_icon('chat', 26) ?></div>
            <h1 class="acc-h1">Чаты временно отключены</h1>
            <p class="acc-lead">Разработчик приостановил чаты. Материалы и информация по заказу по-прежнему доступны в разделе «Мои покупки».</p>
            <div class="acc-actions acc-actions--center">
                <a class="btn btn-primary" href="/account">В личный кабинет</a>
            </div>
        </div>
    </div>
    <?php
    acc_page_end();
    exit;
}

chat_sync_purchases((int)$user['id']);
$threadId = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$thread   = chat_find_thread($threadId);
$owned    = $thread !== null && (int)$thread['user_id'] === (int)$user['id'];

/* ---------- подписание договора ---------- */
if ($owned && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!acc_csrf_ok()) {
        http_response_code(403);
        exit('Сессия устарела. Обновите страницу и попробуйте ещё раз.');
    }
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'sign_contract' && (int)$thread['contract_id'] > 0) {
        $ctr = ctr_find((int)$thread['contract_id']);
        if ($ctr) {
            db()->prepare("UPDATE chat_threads SET contract_status = 'signed', updated_at = ? WHERE id = ?")
                ->execute([date('Y-m-d H:i:s'), (int)$thread['id']]);
            chat_system((int)$thread['id'], 'Договор № ' . (string)$ctr['num'] . ' подписан клиентом ✓');
            acc_flash('ok', 'Договор подписан — спасибо! Команда получила уведомление.');
        }
        redirect('/chat?id=' . (int)$thread['id']);
    }
    redirect('/chat?id=' . (int)$thread['id']);
}

/* ---------- чат не найден ---------- */
if (!$owned) {
    acc_page_start(['title' => 'Чат не найден', 'active' => 'chats', 'desc' => 'Чат по заказу в личном кабинете.']);
    ?>
    <div class="acc-wrap acc-wrap--narrow" style="margin-top:20px">
        <div class="acc-card acc-card--center">
            <div class="acc-maint-ico"><?= acc_icon('lock', 26) ?></div>
            <h1 class="acc-h1">Такого чата нет</h1>
            <p class="acc-lead">Возможно, ссылка устарела или чат относится к другому аккаунту.</p>
            <div class="acc-actions acc-actions--center">
                <a class="btn btn-primary" href="/account#chats">Мои чаты</a>
                <a class="btn btn-ghost" href="/account">В личный кабинет</a>
            </div>
        </div>
    </div>
    <?php
    acc_page_end();
    exit;
}

chat_touch((int)$thread['id'], 'client');

$threads      = chat_threads_of_user((int)$user['id']);
$activeChats  = array_values(array_filter($threads, static fn(array $t): bool => (int)$t['archived'] === 0));
$archivedChats = array_values(array_filter($threads, static fn(array $t): bool => (int)$t['archived'] === 1));
$messages     = chat_messages_all((int)$thread['id'], 'client');
$lastId       = chat_last_message_id((int)$thread['id']);
$canWrite     = chat_enabled() && chat_client_write() && (int)$thread['chat_open'] === 1 && (int)$thread['archived'] !== 1;
$isArchived   = (int)$thread['archived'] === 1;
$initial      = acc_initials((string)$thread['title'], '');

$messagesHtml = '';
foreach ($messages as $m) {
    $messagesHtml .= chat_render_message($m, 'client');
}

acc_page_start([
    'title'  => 'Чат: ' . (string)$thread['title'],
    'active' => 'chats',
    'desc'   => 'Переписка с командой aura•sites по заказу.',
]);
?>
<div class="acc-wrap" style="margin-bottom:24px">
    <div class="ch-topbar">
        <div class="ch-topbar-left">
            <a class="ch-back" href="/account"><?= acc_icon('arrow-left', 14) ?> Личный кабинет</a>
            <h1>Чат по заказу</h1>
        </div>
        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
            <?php if ((int)$thread['task_public'] === 1): ?>
                <a class="tq-viewbtn" href="/tasks?id=<?= (int)$thread['id'] ?>">Таскбар ↗</a>
            <?php endif; ?>
            <span class="ch-topbar-note">Обновляется автоматически · <?= count($activeChats) ?> <?= count($activeChats) === 1 ? 'активный чат' : 'активных чатов' ?></span>
        </div>
    </div>
</div>

<div class="acc-wrap" style="margin-bottom:44px"
     id="chApp"
     data-thread="<?= (int)$thread['id'] ?>"
     data-role="client"
     data-since="<?= (int)$lastId ?>"
     data-csrf="<?= e(csrf_token()) ?>"
     data-poll="4000">

    <div class="ch-shell">
        <!-- Список чатов -->
        <aside class="ch-side" aria-label="Мои чаты">
            <div class="ch-side-head">
                <a class="ch-side-back" href="/account">← в личный кабинет</a>
                <h3>Мои чаты</h3>
                <div class="ch-side-sub"><?= count($activeChats) ?> активных · <?= count($archivedChats) ?> в архиве</div>
            </div>
            <div class="ch-side-list">
                <?php foreach ($activeChats as $t):
                    $u = chat_unread_client((int)$t['id']);
                    $isCur = (int)$t['id'] === (int)$thread['id'];
                    ?>
                    <a class="ch-side-row <?= $isCur ? 'is-active' : '' ?>" href="/chat?id=<?= (int)$t['id'] ?>">
                        <span class="ch-side-ava"><?= e(acc_initials((string)$t['title'], '')) ?></span>
                        <span class="ch-side-main">
                            <span class="ch-side-title"><?= e((string)$t['title']) ?></span>
                            <span class="ch-side-meta">
                                <span class="ch-pill st-<?= e((string)$t['status']) ?>"><?= e(order_status_label((string)$t['status'])) ?></span>
                                <span><?= e(chat_preview((int)$t['id'], 'client')) ?></span>
                            </span>
                        </span>
                        <?php if ($u > 0 && !$isCur): ?><span class="ch-unread"><?= (int)$u ?></span><?php endif; ?>
                    </a>
                <?php endforeach; ?>
                <?php if (!$activeChats): ?>
                    <p class="ch-empty" style="padding:10px">Активных чатов пока нет.</p>
                <?php endif; ?>
            </div>
            <div class="ch-side-foot">
                <a href="/account#chats"><?= acc_icon('calendar', 13) ?> Прошлые чаты (<?= count($archivedChats) ?>)</a>
            </div>
        </aside>

        <!-- Переписка -->
        <section class="ch-main">
            <header class="ch-head">
                <div class="ch-head-main">
                    <div class="ch-head-title"><?= e((string)$thread['title']) ?></div>
                    <div class="ch-head-meta" id="chHeadMeta"><?= chat_render_head_meta($thread) ?></div>
                </div>
                <span class="ch-head-live"><i></i> в реальном времени</span>
            </header>

            <div class="ch-msgs" id="chMsgs" aria-live="polite">
                <?= $messagesHtml !== '' ? $messagesHtml : '<div class="ch-sys"><span>Чат только открыт — напишите первым.</span></div>' ?>
            </div>

            <?php if ($isArchived): ?>
                <div class="ch-composer">
                    <div class="ch-closed" id="chClosed">
                        <?= acc_icon('check', 17) ?>
                        <span>Этот чат закрыт — заказ завершён. Вся переписка и материалы сохранены, вы можете вернуться к ним в любой момент.</span>
                    </div>
                </div>
            <?php else: ?>
                <div class="ch-composer">
                    <form id="chForm" method="post" action="/chat-api.php" <?= $canWrite ? '' : 'hidden' ?>>
                        <div class="ch-composer-box">
                            <textarea id="chInput" name="body" rows="1" maxlength="4000"
                                      placeholder="Ваше сообщение разработчику…" aria-label="Сообщение"></textarea>
                            <button class="ch-send" id="chSend" type="submit" title="Отправить" aria-label="Отправить сообщение">
                                <svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M22 2 11 13"/><path d="M22 2 15 22l-4-9-9-4Z"/>
                                </svg>
                            </button>
                        </div>
                        <div class="ch-composer-hint">
                            <span>Enter — отправить · Shift+Enter — перенос строки</span>
                            <span>Сообщения видит только команда проекта</span>
                        </div>
                    </form>
                    <div class="ch-locked" id="chLocked" <?= $canWrite ? 'hidden' : '' ?>>
                        <?= acc_icon('lock', 16) ?>
                        <span>Разработчик временно закрыл возможность писать в этот чат. Вы по-прежнему видите статус заказа, материалы и задачи.</span>
                    </div>
                </div>
            <?php endif; ?>
        </section>

        <!-- Информация по заказу -->
        <aside class="ch-info" aria-label="Информация по заказу">
            <div class="ch-panel">
                <div class="ch-panel-label"><?= acc_icon('bag', 13) ?> Заказ</div>
                <div id="chInfoCards"><?= chat_render_info_cards($thread, false) ?></div>
            </div>

            <div class="ch-panel">
                <div class="ch-panel-label"><?= acc_icon('download', 13) ?> Материалы</div>
                <div id="chMaterials"><?= chat_render_materials($thread, false) ?></div>
            </div>

            <div class="ch-panel">
                <div class="ch-panel-label"><?= acc_icon('shield', 13) ?> Договор</div>
                <div id="chContract"><?= chat_render_contract($thread, false) ?></div>
            </div>

            <div class="ch-panel" id="chTasksPanel" <?= (int)$thread['task_public'] === 1 ? '' : 'hidden' ?>>
                <div class="ch-panel-label"><?= acc_icon('spark', 13) ?> Задачи по проекту</div>
                <div id="chTasks"><?= chat_render_tasks($thread, false) ?></div>
                <p class="ch-empty" style="margin-top:8px">Задачи ведёт разработчик — вы видите их ход без возможности менять.</p>
            </div>
        </aside>
    </div>
</div>

<script src="/assets/js/chat.min.js?v=<?= @filemtime(__DIR__ . '/assets/js/chat.min.js') ?: 1 ?>" defer></script>
<?php acc_page_end(); ?>
