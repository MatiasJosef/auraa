<?php
declare(strict_types=1);
require_once __DIR__ . '/partials.php';
require_once dirname(__DIR__) . '/lib/contracts.php';
require_admin();
ctr_schema();

$id  = (int)($_GET['id'] ?? 0);
$fmt = ($_GET['fmt'] ?? 'pdf') === 'docx' ? 'docx' : 'pdf';
$c = ctr_find($id);
if (!$c) { http_response_code(404); exit('Договор не найден.'); }

/* Скан подписанного листа — только для админа, папка /dogovora закрыта. */
if (($_GET['type'] ?? '') === 'scan') {
    $sig  = ctr_signature_row($id);
    $name = basename((string)($sig['scan_file'] ?? ''));
    $path = ctr_dir() . '/sign/' . $name;
    if ($name === '' || !is_file($path)) { http_response_code(404); exit('Скан не найден.'); }
    $dl = isset($_GET['dl']);
    header('Content-Type: image/jpeg');
    header('Content-Length: ' . filesize($path));
    header('Content-Disposition: ' . ($dl ? 'attachment' : 'inline') . '; filename="scan-' . (int)$c['id'] . '.jpg"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    readfile($path);
    exit;
}

$field = $fmt === 'docx' ? 'file_docx' : 'file_pdf';
$name = basename((string)$c[$field]);
$path = ctr_dir() . '/' . $name;

if ($name === '' || !is_file($path)) {
    // файлы могли потеряться — пересоздаём на лету
    [$pdf, $docx] = ctr_generate_files($c);
    db()->prepare('UPDATE contracts SET file_pdf = ?, file_docx = ? WHERE id = ?')->execute([$pdf, $docx, $id]);
    $name = $fmt === 'docx' ? $docx : $pdf;
    $path = ctr_dir() . '/' . $name;
    if (!is_file($path)) { http_response_code(500); exit('Не удалось создать файл договора.'); }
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
