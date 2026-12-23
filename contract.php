<?php
declare(strict_types=1);

require_once __DIR__ . '/lib/account.php';
require_once __DIR__ . '/lib/contracts.php';

acc_boot();
ctr_schema();

$user = acc_require_user();
$id   = (int)($_GET['id'] ?? 0);
$fmt  = ($_GET['fmt'] ?? 'pdf') === 'docx' ? 'docx' : 'pdf';

$c = $id > 0 ? ctr_find($id) : null;
if (!$c) {
    http_response_code(404);
    exit('Договор не найден.');
}

$allowed = false;
$st = db()->prepare('SELECT COUNT(*) FROM account_purchases WHERE user_id = ? AND contract_id = ?');
$st->execute([(int)$user['id'], $id]);
if ((int)$st->fetchColumn() > 0) $allowed = true;
if (!$allowed) {
    // договор мог быть отправлен напрямую в чат по заказу
    try {
        $st = db()->prepare('SELECT COUNT(*) FROM chat_threads WHERE user_id = ? AND contract_id = ?');
        $st->execute([(int)$user['id'], $id]);
        if ((int)$st->fetchColumn() > 0) $allowed = true;
    } catch (Throwable $e) {
    }
}
if (!$allowed) {
    http_response_code(404);
    exit('Договор не найден.');
}

$field = $fmt === 'docx' ? 'file_docx' : 'file_pdf';
$name  = basename((string)($c[$field] ?? ''));
$path  = ctr_dir() . '/' . $name;

if ($name === '' || !is_file($path)) {
    [$pdf, $docx] = ctr_generate_files($c);
    db()->prepare('UPDATE contracts SET file_pdf = ?, file_docx = ? WHERE id = ?')->execute([$pdf, $docx, $id]);
    $name = $fmt === 'docx' ? $docx : $pdf;
    $path = ctr_dir() . '/' . $name;
    if (!is_file($path)) {
        http_response_code(500);
        exit('Не удалось создать файл договора.');
    }
}

$mime = $fmt === 'docx'
    ? 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
    : 'application/pdf';
$dl = isset($_GET['dl']);
$ascii = 'Dogovor_' . preg_replace('/[^A-Za-z0-9\-_]/', '_', (string)$c['num']) . '_' . $c['doc_date'] . '.' . $fmt;
$utf8 = rawurlencode('Договор № ' . $c['num'] . ' от ' . $c['doc_date'] . '.' . $fmt);

header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: ' . ($dl ? 'attachment' : 'inline') . '; filename="' . $ascii . '"; filename*=UTF-8\'\'' . $utf8);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($path);
exit;
