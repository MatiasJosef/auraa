<?php
declare(strict_types=1);
/**
 * Админка → Таскбар по заказу (в духе Яндекс Трекера).
 * Полное управление: статусы, приоритеты, типы, дедлайны, исполнители,
 * теги, описания с форматированием и чек-листы.
 * Здесь же — переключатель «показать / скрыть таскбар у клиента» в один клик.
 */
require_once __DIR__ . '/partials.php';
require_admin();
biz_schema();
ctr_schema();
chat_schema();
tasks_schema();

if (!admin_can('chats')) {
    flash('Раздел «Чаты» недоступен для вашей роли.', 'err');
    redirect('/admin/');
}

$id     = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$thread = chat_find_thread($id);
if (!$thread) {
    flash('Чат не найден.', 'err');
    redirect('/admin/chats');
}

$back  = '/admin/tasks?id=' . $id;
$view  = (string)($_GET['view'] ?? 'list');
$view  = $view === 'board' ? 'board' : 'list';

/* =====================================================================
   ДЕЙСТВИЯ
   ===================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'create') {
        $title = trim((string)($_POST['title'] ?? ''));
        if ($title === '' || mb_strlen($title, 'UTF-8') > 255) {
            flash('Название задачи — от 1 до 255 символов.', 'err');
            redirect($back);
        }
        $newId = task_create($id, [
            'title'       => $title,
            'type'        => (string)($_POST['type'] ?? 'task'),
            'status'      => (string)($_POST['status'] ?? 'open'),
            'priority'    => (string)($_POST['priority'] ?? 'normal'),
            'due'         => (string)($_POST['due'] ?? ''),
            'description' => '',
            'assignee'    => '',
            'tags'        => '',
        ]);
        flash('Задача создана ✦ Нажмите на неё, чтобы заполнить описание и чек-лист.');
        redirect($back . '&task=' . $newId . '#task-' . $newId);
    }

    if ($action === 'save') {
        $taskId = (int)($_POST['task_id'] ?? 0);
        $ok = task_update($taskId, $id, [
            'title'       => (string)($_POST['title'] ?? ''),
            'type'        => (string)($_POST['type'] ?? 'task'),
            'status'      => (string)($_POST['status'] ?? 'open'),
            'priority'    => (string)($_POST['priority'] ?? 'normal'),
            'due'         => (string)($_POST['due'] ?? ''),
            'assignee'    => (string)($_POST['assignee'] ?? ''),
            'description' => (string)($_POST['description'] ?? ''),
            'tags'        => (string)($_POST['tags'] ?? ''),
            'is_public'   => isset($_POST['is_public']) ? 1 : 0,
        ]);
        if (!$ok) {
            flash('Задача не найдена.', 'err');
            redirect($back);
        }
        $lines = trim((string)($_POST['checks_add'] ?? ''));
        if ($lines !== '') {
            task_checks_add_lines($taskId, $id, $lines);
        }
        flash('Задача сохранена ✦');
        redirect($back . '&view=' . $view . '&task=' . $taskId . '#task-' . $taskId);
    }

    if ($action === 'delete') {
        $taskId = (int)($_POST['task_id'] ?? 0);
        task_delete($taskId, $id);
        flash('Задача удалена.');
        redirect($back . '&view=' . $view);
    }

    if ($action === 'check_toggle') {
        $taskId = (int)($_POST['task_id'] ?? 0);
        task_check_toggle((int)($_POST['check_id'] ?? 0), $id);
        redirect($back . '&view=' . $view . '&task=' . $taskId . '#task-' . $taskId);
    }

    if ($action === 'check_del') {
        $taskId = (int)($_POST['task_id'] ?? 0);
        task_check_delete((int)($_POST['check_id'] ?? 0), $id);
        redirect($back . '&view=' . $view . '&task=' . $taskId . '#task-' . $taskId);
    }

    if ($action === 'toggle_public') {
        $pub = (int)$thread['task_public'] === 1 ? 0 : 1;
        db()->prepare('UPDATE chat_threads SET task_public = ?, updated_at = ? WHERE id = ?')
            ->execute([$pub, date('Y-m-d H:i:s'), $id]);
        flash($pub ? 'Таскбар раскрыт клиенту ✦ Он видит задачи, но не может их менять.' : 'Таскбар скрыт от клиента ✦');
        redirect($back . '&view=' . $view);
    }

    redirect($back);
}

/* =====================================================================
   ДАННЫЕ ДЛЯ ЭКРАНА
   ===================================================================== */
$filter  = (string)($_GET['st'] ?? '');
if (!isset(task_statuses()[$filter])) {
    $filter = '';
}
$openId  = (int)($_GET['task'] ?? 0);
$stats   = task_stats($id, false);
$isPub   = (int)$thread['task_public'] === 1;

$qs = static function (array $extra = []) use ($id, $view, $filter): string {
    $p = array_merge(['id' => $id, 'view' => $view, 'st' => $filter], $extra);
    $p = array_filter($p, static fn($v): bool => $v !== '' && $v !== 0);
    return '/admin/tasks?' . http_build_query($p);
};

admin_header('Таскбар: ' . (string)$thread['title'], 'chats');
?>

<div class="ch-topbar">
    <div class="ch-topbar-left">
        <a class="ch-back" href="/admin/chat?id=<?= (int)$thread['id'] ?>">← Чат с клиентом</a>
        <h1>Таскбар · <?= e((string)$thread['title']) ?></h1>
    </div>
    <div class="tq-top-actions">
        <a class="tq-viewbtn<?= $view === 'list' ? ' is-on' : '' ?>" href="<?= e($qs(['view' => 'list', 'st' => $filter])) ?>">Список</a>
        <a class="tq-viewbtn<?= $view === 'board' ? ' is-on' : '' ?>" href="<?= e($qs(['view' => 'board', 'st' => ''])) ?>">Доска</a>
        <form method="post" class="tq-pub-form" data-tq-pub>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="toggle_public">
            <input type="hidden" name="id" value="<?= (int)$thread['id'] ?>">
            <button type="submit" class="tq-pub<?= $isPub ? ' is-on' : '' ?>" aria-pressed="<?= $isPub ? 'true' : 'false' ?>">
                <i></i><span><?= $isPub ? 'Таскбар виден клиенту' : 'Таскбар скрыт от клиента' ?></span>
            </button>
        </form>
    </div>
</div>

<p class="tq-hint">
    Одной кнопкой выше таскбар показывается или прячется у клиента в чате и в разделе
    <a href="/tasks?id=<?= (int)$thread['id'] ?>" target="_blank" rel="noopener">/tasks</a>.
    Клиент видит задачи только для чтения — создавать и менять он ничего не может.
</p>

<div class="tq-sum">
    <div class="tq-sum-prog"><i style="width:<?= (int)$stats['pct'] ?>%"></i></div>
    <div class="tq-sum-text"><b><?= (int)$stats['pct'] ?>%</b> готово · <?= (int)$stats['done'] ?> из <?= (int)$stats['total'] ?> задач закрыто<?php if ($stats['overdue'] > 0): ?> · <span class="tq-over">просрочено <?= (int)$stats['overdue'] ?></span><?php endif; ?></div>
</div>

<div class="tq-filters">
    <a class="tq-chip<?= $filter === '' ? ' is-on' : '' ?>" href="<?= e($qs(['st' => ''])) ?>">Все <b><?= (int)$stats['total'] ?></b></a>
    <?php foreach (task_statuses() as $k => $label): ?>
        <a class="tq-chip tq-chip--<?= e($k) ?><?= $filter === $k ? ' is-on' : '' ?>" href="<?= e($qs(['st' => $k])) ?>"><?= e($label) ?> <b><?= (int)($stats['by'][$k] ?? 0) ?></b></a>
    <?php endforeach; ?>
    <div class="tq-search"><input type="search" placeholder="Поиск по задачам…" data-tq-search aria-label="Поиск по задачам"></div>
</div>

<details class="tq-newbox">
    <summary>+ Новая задача</summary>
    <form method="post" class="tq-new">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create">
        <input type="hidden" name="id" value="<?= (int)$thread['id'] ?>">
        <input class="tq-new-title" type="text" name="title" maxlength="255" required placeholder="Что нужно сделать? Например: «Собрать главную страницу»">
        <select name="type" aria-label="Тип">
            <?php foreach (task_types() as $k => $label): ?><option value="<?= e($k) ?>"><?= e($label) ?></option><?php endforeach; ?>
        </select>
        <select name="status" aria-label="Статус">
            <?php foreach (task_statuses() as $k => $label): ?><option value="<?= e($k) ?>"><?= e($label) ?></option><?php endforeach; ?>
        </select>
        <select name="priority" aria-label="Приоритет">
            <?php foreach (task_priorities() as $k => $label): ?><option value="<?= e($k) ?>"<?= $k === 'normal' ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
        </select>
        <input type="date" name="due" aria-label="Дедлайн">
        <button type="submit" class="btn btn-primary btn-sm">Создать</button>
    </form>
</details>

<div class="tq-stage" data-tq-thread="<?= (int)$thread['id'] ?>" data-tq-csrf="<?= e(csrf_token()) ?>">
    <?php if ($view === 'board'): ?>
        <?= tasks_render_board($thread, true) ?>
    <?php else: ?>
        <?= tasks_render_list($thread, true, ['status' => $filter, 'open' => $openId]) ?>
    <?php endif; ?>
</div>

<p class="tq-hint tq-hint--foot">
    Форматирование описания: <code>**жирный**</code>, <code>*курсив*</code>, <code>`код`</code>,
    список — каждая строка с «- ». Дедлайн подсвечивается красным, если просрочен.
    На доске карточки можно перетаскивать между статусами.
</p>

<script src="/assets/js/tasks.min.js?v=<?= @filemtime(dirname(__DIR__) . '/assets/js/tasks.min.js') ?: 1 ?>" defer></script>
<?php admin_footer(); ?>
