<?php
declare(strict_types=1);

/**
 * Личный кабинет → Таскбар по заказу (только чтение).
 * Клиент видит задачи, статусы, дедлайны, описания и чек-листы —
 * но ничего не создаёт и не меняет. Видимость включает разработчик
 * одной кнопкой в админке.
 */

require_once __DIR__ . '/lib/account.php';
require_once __DIR__ . '/lib/account_ui.php';
require_once __DIR__ . '/lib/chat.php';
require_once __DIR__ . '/lib/tasks.php';

acc_boot();
chat_schema();
tasks_schema();

$user     = acc_require_user();
$threadId = (int)($_GET['id'] ?? 0);
$thread   = chat_find_thread($threadId);
$owned    = $thread !== null && (int)$thread['user_id'] === (int)$user['id'];

/* ---------- чата нет / чужой ---------- */
if (!$owned) {
    acc_page_start(['title' => 'Задачи не найдены', 'active' => 'chats', 'desc' => 'Задачи по заказу в личном кабинете.']);
    ?>
    <div class="acc-wrap acc-wrap--narrow" style="margin-top:20px">
        <div class="acc-card acc-card--center">
            <div class="acc-maint-ico"><?= acc_icon('lock', 26) ?></div>
            <h1 class="acc-h1">Здесь нет задач</h1>
            <p class="acc-lead">Возможно, ссылка устарела или заказ относится к другому аккаунту.</p>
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

/* ---------- таскбар скрыт разработчиком ---------- */
if ((int)$thread['task_public'] !== 1) {
    acc_page_start(['title' => 'Задачи по заказу', 'active' => 'chats', 'desc' => 'Задачи по заказу в личном кабинете.']);
    ?>
    <div class="acc-wrap acc-wrap--narrow" style="margin-top:20px">
        <div class="acc-card acc-card--center">
            <div class="acc-maint-ico"><?= acc_icon('spark', 26) ?></div>
            <h1 class="acc-h1">Таскбар пока скрыт</h1>
            <p class="acc-lead">Разработчик ещё не открыл доску задач по этому заказу. Как только она будет доступна — она появится здесь и в чате.</p>
            <div class="acc-actions acc-actions--center">
                <a class="btn btn-primary" href="/chat?id=<?= (int)$thread['id'] ?>">Открыть чат</a>
                <a class="btn btn-ghost" href="/account">В личный кабинет</a>
            </div>
        </div>
    </div>
    <?php
    acc_page_end();
    exit;
}

$view = (string)($_GET['view'] ?? 'list');
$view = $view === 'board' ? 'board' : 'list';
$filter = (string)($_GET['st'] ?? '');
if (!isset(task_statuses()[$filter])) {
    $filter = '';
}
$openId = (int)($_GET['task'] ?? 0);
$stats  = task_stats((int)$thread['id'], true);

$qs = static function (array $extra = []) use ($thread, $view, $filter): string {
    $p = array_merge(['id' => (int)$thread['id'], 'view' => $view, 'st' => $filter], $extra);
    $p = array_filter($p, static fn($v): bool => $v !== '' && $v !== 0);
    return '/tasks?' . http_build_query($p);
};

acc_page_start([
    'title'  => 'Задачи: ' . (string)$thread['title'],
    'active' => 'chats',
    'desc'   => 'Ход работы по заказу: задачи, статусы, дедлайны.',
]);
?>

<div class="acc-wrap" style="margin-bottom:24px">
    <div class="ch-topbar">
        <div class="ch-topbar-left">
            <a class="ch-back" href="/chat?id=<?= (int)$thread['id'] ?>"><?= acc_icon('arrow-left', 14) ?> Чат по заказу</a>
            <h1>Задачи по проекту</h1>
        </div>
        <span class="ch-topbar-note">Доска ведётся разработчиком · обновляется автоматически</span>
    </div>
</div>

<div class="acc-wrap" style="margin-bottom:44px">
    <div class="tq-page" data-tq-thread="<?= (int)$thread['id'] ?>">
        <div class="tq-sum">
            <div class="tq-sum-prog"><i style="width:<?= (int)$stats['pct'] ?>%"></i></div>
            <div class="tq-sum-text"><b><?= (int)$stats['pct'] ?>%</b> готово · <?= (int)$stats['done'] ?> из <?= (int)$stats['total'] ?> задач закрыто<?php if ($stats['overdue'] > 0): ?> · <span class="tq-over">просрочено <?= (int)$stats['overdue'] ?></span><?php endif; ?></div>
        </div>

        <div class="tq-filters">
            <a class="tq-viewbtn<?= $view === 'list' ? ' is-on' : '' ?>" href="<?= e($qs(['view' => 'list', 'st' => $filter])) ?>">Список</a>
            <a class="tq-viewbtn<?= $view === 'board' ? ' is-on' : '' ?>" href="<?= e($qs(['view' => 'board', 'st' => ''])) ?>">Доска</a>
            <span class="tq-filters-sep"></span>
            <a class="tq-chip<?= $filter === '' ? ' is-on' : '' ?>" href="<?= e($qs(['st' => ''])) ?>">Все <b><?= (int)$stats['total'] ?></b></a>
            <?php foreach (task_statuses() as $k => $label): ?>
                <a class="tq-chip tq-chip--<?= e($k) ?><?= $filter === $k ? ' is-on' : '' ?>" href="<?= e($qs(['st' => $k])) ?>"><?= e($label) ?> <b><?= (int)($stats['by'][$k] ?? 0) ?></b></a>
            <?php endforeach; ?>
        </div>

        <?php if ($view === 'board'): ?>
            <?= tasks_render_board($thread, false) ?>
        <?php else: ?>
            <?= tasks_render_list($thread, false, ['status' => $filter, 'open' => $openId]) ?>
        <?php endif; ?>

        <p class="tq-hint tq-hint--foot">
            Задачи ведёт разработчик — здесь всё доступно только для просмотра.
            Вопросы и правки пишите в <a href="/chat?id=<?= (int)$thread['id'] ?>">чат по заказу</a>.
        </p>
    </div>
</div>

<script src="/assets/js/tasks.min.js?v=<?= @filemtime(__DIR__ . '/assets/js/tasks.min.js') ?: 1 ?>" defer></script>
<?php acc_page_end(); ?>
