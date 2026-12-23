<?php
declare(strict_types=1);
require_once __DIR__ . '/partials.php';
require_once dirname(__DIR__) . '/lib/guard.php';
require_admin();

/**
 * «Исходник демо» — редактирование исходного HTML защищённого демо.
 * После сохранения страница заново шифруется тем же ключом.
 */

$folder = guard_clean_folder((string)($_GET['folder'] ?? $_POST['folder'] ?? ''));
$fs = guard_demo_folders();

if ($folder === '*' || !isset($fs[$folder])) {
    flash('Демо «' . $folder . '» не найдено в папке /demo/.', 'err');
    redirect('/admin/guard.php');
}

$file  = $fs[$folder]['file'];
$row   = guard_demo_row($folder);
$raw   = (string)@file_get_contents($file);
$shell = guard_is_shell($raw);

// исходник: из базы (если защищено) или прямо из файла
$source = '';
if ($shell) {
    $source = (string)($row['source'] ?? '');
    if ($source === '') $source = (string)(guard_extract_plain($raw) ?? '');
} else {
    $source = $raw;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $new = (string)($_POST['source'] ?? '');
    if (trim($new) === '') {
        flash('Пустой исходник сохранять нельзя.', 'err');
        redirect('/admin/guard-demo.php?folder=' . rawurlencode($folder));
    }
    guard_demo_save($folder, ['source' => $new, 'title' => guard_extract_title($new) ?: $folder]);
    $r = guard_protect($folder);
    flash(($r[0] ? '✦ Исходник сохранён. ' : 'Исходник сохранён, но защитить не удалось: ') . $r[1], $r[0] ? 'ok' : 'err');
    redirect('/admin/guard.php');
}

$key = ($shell && $row && (string)$row['key_id'] !== '') ? guard_key_by_public_id((string)$row['key_id']) : null;
$title = $row && (string)$row['title'] !== '' ? (string)$row['title'] : guard_extract_title($source);

admin_header('Исходник демо', 'guard');
?>

<div class="panel">
    <div class="panel-head">
        <h3><?= e($title !== '' ? $title : $folder) ?> <span class="muted">· /demo/<?= e($folder) ?>/</span></h3>
        <a class="btn btn-ghost btn-sm" href="/admin/guard.php">← К защите демо</a>
    </div>
    <p class="hint">
        Статус:
        <?php if ($shell): ?><span class="g-pill on">защищено</span><?php else: ?><span class="g-pill off">не защищено</span><?php endif; ?>
        <?php if ($key): ?> · ключ <code><?= e($key['key_id']) ?></code> · <?= e($key['domain']) ?> · папка <code><?= e((string)$key['folder']) ?></code><?php endif; ?>
        <br>Меняйте разметку, тексты и скрипты как в обычном HTML-файле. После «Сохранить и защитить» страница зашифруется заново (тем же ключом) и станет недоступна для копирования.
        <a class="demo-link" href="/demo/<?= e($folder) ?>/" target="_blank" rel="noopener">Открыть демо ↗</a>
    </p>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="folder" value="<?= e($folder) ?>">
        <label class="fld">
            <span>Исходный HTML демо (<?= number_format(strlen($source), 0, '', ' ') ?> символов)</span>
            <textarea name="source" id="guardSource" spellcheck="false" style="min-height:70vh;font:12.5px/1.5 ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;white-space:pre;tab-size:2"><?= htmlspecialchars($source, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></textarea>
        </label>
        <div class="form-actions" style="display:flex;gap:10px;flex-wrap:wrap">
            <button type="submit" class="btn btn-primary">Сохранить и защитить</button>
            <a class="btn btn-ghost" href="/admin/guard.php">Отмена</a>
        </div>
    </form>
</div>

<?php admin_footer(); ?>
