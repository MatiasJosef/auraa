<?php
declare(strict_types=1);
require_once __DIR__ . '/partials.php';
require_admin();

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'save_texts') {
        $defaults = texts_defaults();
        $post = is_array($_POST['txt'] ?? null) ? $_POST['txt'] : [];
        $save = [];
        foreach ($defaults as $k => $def) {
            $v = trim((string)($post[$k] ?? $def));
            if (mb_strlen($v) > 4000) { $errors[] = 'Поле «' . $k . '» слишком длинное (до 4000 символов).'; continue; }
            $save[$k] = $v;
        }
        if (!$errors) {
            set_setting('site_texts', json_encode($save, JSON_UNESCAPED_UNICODE));
            flash('Тексты сайта сохранены ✦');
            redirect('/admin/texts.php');
        }
    } elseif ($action === 'reset_texts') {
        set_setting('site_texts', '');
        flash('Все тексты возвращены к исходным.', 'warn');
        redirect('/admin/texts.php');
    }
}

$current = texts();
admin_header('Тексты сайта', 'texts');
?>

<?php if ($errors): ?>
<div class="flash err"><b>Проверьте поля:</b><br><?= implode('<br>', array_map('e', $errors)) ?></div>
<?php endif; ?>

<form method="post" id="textsForm">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save_texts">

    <div class="texts-bar">
        <div class="texts-bar-info">
            <b>Весь текст витрины — здесь.</b>
            <span>Меняйте любые надписи: заголовки, кнопки, шаги, FAQ, сообщения ВКонтакте. Исходный текст виден серой подсказкой, кнопка ↺ возвращает его в поле.</span>
        </div>
        <input type="search" class="texts-search" id="textsSearch" placeholder="Поиск по надписям… например «кнопка»" autocomplete="off">
        <button type="submit" class="btn btn-primary">Сохранить тексты</button>
    </div>

    <p class="hint rich-hint">В многострочных полях с пометкой <b>формат</b> доступна мини-разметка:
        <code>[b]жирный[/b]</code> <code>[i]курсив[/i]</code> <code>[br]</code> перенос строки <code>[grad]градиент[/grad]</code>. Остальное выводится как обычный текст.</p>

    <?php foreach (texts_groups() as $gi => $g):
        $hasRich = false;
        foreach ($g['fields'] as $f) if ($f[2] === 'rich') $hasRich = true;
    ?>
    <details class="txt-group" <?= $gi === 'hero' ? 'open' : '' ?> data-group="<?= e($gi) ?>">
        <summary>
            <i><?= e($g['icon']) ?></i>
            <b><?= e($g['title']) ?></b>
            <?php if ($hasRich): ?><span class="txt-badge">формат</span><?php endif; ?>
            <span class="txt-count"><?= count($g['fields']) ?></span>
            <span class="txt-chev"></span>
        </summary>
        <div class="txt-fields">
            <?php foreach ($g['fields'] as $key => $f): [$label, $def, $type] = $f; $val = $current[$key]; ?>
            <div class="txt-field" data-search="<?= e(mb_strtolower($label . ' ' . $key . ' ' . $val)) ?>">
                <label class="fld">
                    <span><?= e($label) ?><?php if ($type === 'rich'): ?> <em class="txt-fmt" title="[b]жирный[/b] [i]курсив[/i] [br] перенос [grad]градиент[/grad]">формат</em><?php endif; ?></span>
                    <?php if ($type === 'line'): ?>
                    <input type="text" name="txt[<?= e($key) ?>]" value="<?= e($val) ?>" placeholder="<?= e($def) ?>" maxlength="500">
                    <?php else: ?>
                    <textarea name="txt[<?= e($key) ?>]" rows="<?= $type === 'rich' ? 3 : (mb_strlen($def) > 120 ? 4 : 2) ?>" placeholder="<?= e($def) ?>"><?= e($val) ?></textarea>
                    <?php endif; ?>
                </label>
                <button type="button" class="txt-reset" title="Вернуть исходный текст" data-default="<?= e($def) ?>">↺</button>
            </div>
            <?php endforeach; ?>
        </div>
    </details>
    <?php endforeach; ?>

    <div class="texts-foot">
        <button type="submit" class="btn btn-primary btn-lg">Сохранить тексты</button>
        <a class="btn btn-ghost" href="/" target="_blank" rel="noopener">Посмотреть сайт ↗</a>
    </div>
</form>

<form method="post" class="texts-reset-all" data-confirm="Вернуть ВСЕ тексты сайта к исходным? Ваши изменения будут удалены.">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="reset_texts">
    <button type="submit" class="btn btn-ghost btn-sm">↺ Сбросить все тексты к исходным</button>
</form>

<?php admin_footer(); ?>
