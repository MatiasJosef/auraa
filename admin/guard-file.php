<?php
declare(strict_types=1);
require_once __DIR__ . '/partials.php';
require_once dirname(__DIR__) . '/lib/guard.php';
require_admin();

/**
 * «Файл для клиента» — скачать защищённый index.html, собранный из
 * исходника демо, но с ключом-токеном выбранного ключа (его домен/поддомен,
 * папка, срок). Нужен, чтобы передать покупателю сайт, привязанный к его
 * домену: у него страница расшифруется и заработает, а отзыв/удаление/
 * перегенерация ключа в админке заблокирует её (заглушка «Сайт заблокирован»).
 */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/admin/guard.php');
}
csrf_check();

$id  = (int)($_POST['id'] ?? 0);
$key = guard_key_by_id($id);
if (!$key) {
    flash('Ключ не найден.', 'err');
    redirect('/admin/guard.php');
}
if ((int)$key['status'] !== 1) {
    flash('Ключ ' . $key['key_id'] . ' отозван — сначала верните его (кнопка «Вернуть»), потом скачивайте файл.', 'err');
    redirect('/admin/guard.php');
}

// из какого демо собирать файл: у ключа на конкретную папку — она сама, у ключа «все папки» — выбор из формы
$folder = guard_clean_folder((string)($_POST['folder'] ?? ''));
if ((string)$key['folder'] !== '*') {
    $folder = guard_clean_folder((string)$key['folder']);
}
if ($folder === '*') {
    flash('Выберите демо, из которого собрать файл для клиента.', 'err');
    redirect('/admin/guard.php');
}

// исходник: из базы (guard_demos.source) или с диска (расшифровать оболочку)
$row    = guard_demo_row($folder);
$source = (string)($row['source'] ?? '');
if ($source === '') {
    $fs = guard_demo_folders();
    if (isset($fs[$folder])) {
        $raw    = (string)@file_get_contents($fs[$folder]['file']);
        $source = (string)(guard_extract_plain($raw) ?? '');
    }
}
if (trim($source) === '') {
    flash('Не найден исходник демо «' . $folder . '» — откройте раздел «Защита демо» и нажмите «Защитить» для этого демо.', 'err');
    redirect('/admin/guard.php');
}

try {
    $shell = guard_shell_build($source, (string)$key['token']);
} catch (Throwable $e) {
    error_log('[aura-guard] client file: ' . $e->getMessage());
    $shell = '';
}
if ($shell === '') {
    flash('Не удалось собрать файл для клиента (ошибка шифрования).', 'err');
    redirect('/admin/guard.php');
}

$safe = static fn(string $s): string => (string)preg_replace('/[^A-Za-z0-9._-]/', '_', $s);
$ascii = 'index_' . $safe($folder) . '_' . $safe((string)$key['domain']) . '.html';

header('Content-Type: text/html; charset=utf-8');
header('Content-Length: ' . strlen($shell));
header('Content-Disposition: attachment; filename="' . $ascii . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
echo $shell;
exit;
