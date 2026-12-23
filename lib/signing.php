<?php
declare(strict_types=1);

/**
 * Подписание договора заказчиком.
 *
 * Два законных способа:
 *  1) Простая электронная подпись (ПЭП) — одноразовый код на e-mail заказчика.
 *     Правовая база: п. 2 ст. 160, п. 2 ст. 434 ГК РФ, ст. 6 ФЗ-63 «Об электронной
 *     подписи». Условия применения закреплены в п. 9.6 договора и Приложении № 1.
 *  2) Собственноручная подпись на бумаге: заказчик печатает последний лист,
 *     подписывает и загружает скан/фото. Равнозначность скана оригиналу —
 *     п. 9.2 договора.
 *
 * По каждому подписанию формируется протокол: дата и время, e-mail, IP,
 * user-agent, SHA-256 версии документа до подписания, хеш кода. Протокол
 * впечатывается в PDF/DOCX, а неподписанная версия PDF сохраняется в архиве.
 */

require_once __DIR__ . '/contracts.php';
require_once __DIR__ . '/mailer.php';

/* =====================================================================
   1. СХЕМА
   ===================================================================== */

function sign_schema(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    if (setting('sign_schema', '0') === '1') return;

    $sqlite = db_driver() === 'sqlite';
    $pk  = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT AUTO_INCREMENT PRIMARY KEY';
    $opt = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';

    db()->exec("CREATE TABLE IF NOT EXISTS contract_signatures (
        id $pk,
        contract_id INT NOT NULL DEFAULT 0,
        thread_id INT NOT NULL DEFAULT 0,
        user_id INT NOT NULL DEFAULT 0,
        method VARCHAR(8) NOT NULL DEFAULT '',
        status VARCHAR(12) NOT NULL DEFAULT 'pending',
        signer_name VARCHAR(255) NOT NULL DEFAULT '',
        signer_email VARCHAR(190) NOT NULL DEFAULT '',
        code_hash VARCHAR(255) NOT NULL DEFAULT '',
        code_hint VARCHAR(8) NOT NULL DEFAULT '',
        code_sent_at VARCHAR(19) NOT NULL DEFAULT '',
        code_expires_at VARCHAR(19) NOT NULL DEFAULT '',
        code_tries INT NOT NULL DEFAULT 0,
        signed_at VARCHAR(19) NOT NULL DEFAULT '',
        ip VARCHAR(64) NOT NULL DEFAULT '',
        ua VARCHAR(255) NOT NULL DEFAULT '',
        doc_hash VARCHAR(64) NOT NULL DEFAULT '',
        doc_file VARCHAR(255) NOT NULL DEFAULT '',
        scan_file VARCHAR(255) NOT NULL DEFAULT '',
        scan_hash VARCHAR(64) NOT NULL DEFAULT '',
        scan_size INT NOT NULL DEFAULT 0,
        consent VARCHAR(255) NOT NULL DEFAULT '',
        created_at VARCHAR(19) NOT NULL DEFAULT '',
        updated_at VARCHAR(19) NOT NULL DEFAULT ''
    )$opt");

    set_setting('sign_schema', '1');
}

/* =====================================================================
   2. ПУТИ, КОНТЕКСТ, ДОСТУП
   ===================================================================== */

function sign_dir(): string
{
    $dir = ctr_dir() . '/sign';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    if (!is_file($dir . '/index.html')) @file_put_contents($dir . '/index.html', '');
    return $dir;
}

function sign_ip(): string
{
    return substr(trim((string)($_SERVER['REMOTE_ADDR'] ?? '')), 0, 64);
}

function sign_ua(): string
{
    return mb_substr(trim((string)($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 255);
}

function sign_now(): string
{
    return date('Y-m-d H:i:s');
}

/** Дата/время для протокола: 24.12.2026 14:32:10 (MSK). */
function sign_dt(string $iso): string
{
    $ts = strtotime($iso);
    if ($ts === false) return $iso;
    return date('d.m.Y H:i:s', $ts) . ' (' . date('T', $ts) . ')';
}

/** Короткая дата: 24.12.2026. */
function sign_date(string $iso): string
{
    $ts = strtotime($iso);
    return $ts !== false ? date('d.m.Y', $ts) : $iso;
}

/**
 * Договор + чат, если у пользователя есть право его подписывать.
 * @return array{contract:array,thread:?array}|null
 */
function sign_context(int $contractId, array $user): ?array
{
    if ($contractId <= 0) return null;
    $c = ctr_find($contractId);
    if (!$c) return null;

    $thread = null;
    try {
        $st = db()->prepare('SELECT * FROM chat_threads WHERE contract_id = ? AND user_id = ? ORDER BY id DESC LIMIT 1');
        $st->execute([$contractId, (int)$user['id']]);
        $thread = $st->fetch() ?: null;
    } catch (Throwable $e) {
    }
    if ($thread) {
        return ['contract' => $c, 'thread' => $thread];
    }

    try {
        $st = db()->prepare('SELECT COUNT(*) FROM account_purchases WHERE contract_id = ? AND user_id = ?');
        $st->execute([$contractId, (int)$user['id']]);
        if ((int)$st->fetchColumn() > 0) {
            return ['contract' => $c, 'thread' => null];
        }
    } catch (Throwable $e) {
    }
    return null;
}

/** ФИО подписанта: для ООО — директор, иначе сам заказчик. */
function sign_signer_name(array $c): string
{
    $ct = (string)$c['client_type'];
    if ($ct === 'ooo' && trim((string)$c['client_signer']) !== '') {
        return trim((string)$c['client_signer']);
    }
    return trim((string)$c['client_name']);
}

/* =====================================================================
   3. ЗАПИСИ О ПОДПИСАНИИ
   ===================================================================== */

function sign_row(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM contract_signatures WHERE id = ?');
    $st->execute([$id]);
    $r = $st->fetch();
    return $r ?: null;
}

/** Текущая (ещё не завершённая) попытка подписания. */
function sign_pending(int $contractId, int $userId): ?array
{
    $st = db()->prepare("SELECT * FROM contract_signatures WHERE contract_id = ? AND user_id = ? AND status = 'pending' ORDER BY id DESC LIMIT 1");
    $st->execute([$contractId, $userId]);
    $r = $st->fetch();
    return $r ?: null;
}

/** Уже подписанный договор (или null). */
function sign_state(int $contractId): ?array
{
    return ctr_signature_row($contractId, true);
}

function sign_method_label(string $method): string
{
    return $method === 'pes' ? 'Простая электронная подпись' : 'Собственноручная подпись (скан)';
}

function sign_method_short(string $method): string
{
    return $method === 'pes' ? 'ЭП по e-mail' : 'Скан с подписью';
}

/** Полный путь к скану. */
function sign_scan_path(array|string|null $sig): ?string
{
    if (is_array($sig)) $sig = (string)($sig['scan_file'] ?? '');
    $name = basename((string)$sig);
    if ($name === '') return null;
    $p = sign_dir() . '/' . $name;
    return is_file($p) ? $p : null;
}

/* =====================================================================
   4. КОД ПОДТВЕРЖДЕНИЯ (ПЭП)
   ===================================================================== */

/** @return array{0:bool,1:string} */
function sign_send_code(array $c, ?array $thread, array $user, string $email): array
{
    $email = mb_strtolower(trim($email), 'UTF-8');
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return [false, 'Укажите корректный адрес электронной почты.'];
    }
    if (!mail_smtp_on()) {
        return [false, 'Отправка писем на сайте не настроена. Выберите подпись на бумаге или напишите нам в чат — поможем.'];
    }
    if (sign_state((int)$c['id'])) {
        return [false, 'Договор уже подписан.'];
    }

    $row = sign_pending((int)$c['id'], (int)$user['id']);
    if ($row) {
        $sent = strtotime((string)$row['code_sent_at']) ?: 0;
        if ($sent > time() - 60) {
            $wait = max(1, 60 - (time() - $sent));
            return [false, 'Код уже отправлен. Новый код — через ' . $wait . ' с.'];
        }
    }

    $code = (string)random_int(100000, 999999);
    $now  = sign_now();
    $exp  = date('Y-m-d H:i:s', time() + 900);
    $hash = password_hash($code, PASSWORD_DEFAULT);
    $hint = '••••' . substr($code, -2);
    $name = sign_signer_name($c);

    if ($row) {
        db()->prepare("UPDATE contract_signatures SET method = 'pes', signer_name = ?, signer_email = ?, code_hash = ?, code_hint = ?, code_sent_at = ?, code_expires_at = ?, code_tries = 0, updated_at = ? WHERE id = ?")
            ->execute([$name, $email, $hash, $hint, $now, $exp, $now, (int)$row['id']]);
    } else {
        db()->prepare("INSERT INTO contract_signatures (contract_id, thread_id, user_id, method, status, signer_name, signer_email, code_hash, code_hint, code_sent_at, code_expires_at, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)")
            ->execute([
                (int)$c['id'], $thread ? (int)$thread['id'] : 0, (int)$user['id'],
                'pes', 'pending', $name, $email, $hash, $hint, $now, $exp, $now, $now,
            ]);
    }

    $rowId = $row ? (int)$row['id'] : (int)db()->lastInsertId();

    [$ok, $err] = smtp_send(
        $email,
        'Код подписания договора № ' . (string)$c['num'] . ' — ' . (string)(cfg()['brand'] ?? 'aura•sites'),
        sign_mail_code_html($c, $name, $code, $email)
    );
    if (!$ok) {
        // Письмо не ушло — не показываем клиенту «код отправлен» и разрешаем повторить сразу.
        if ($rowId > 0) {
            db()->prepare("UPDATE contract_signatures SET code_hash = '', code_sent_at = '', code_expires_at = '', updated_at = ? WHERE id = ?")
                ->execute([sign_now(), $rowId]);
        }
        return [false, 'Не удалось отправить письмо: ' . $err . '. Попробуйте ещё раз или выберите подпись на бумаге.'];
    }
    return [true, 'Код отправлен на ' . $email . '. Проверьте почту и папку «Спам». Код действует 15 минут.'];
}

/** @return array{0:bool,1:string} */
function sign_verify_code(array $c, ?array $thread, array $user, string $code): array
{
    $row = sign_pending((int)$c['id'], (int)$user['id']);
    if (!$row || (string)$row['method'] !== 'pes' || (string)$row['code_hash'] === '') {
        return [false, 'Сначала запросите код подтверждения.'];
    }
    if (sign_state((int)$c['id'])) {
        return [false, 'Договор уже подписан.'];
    }
    $code = preg_replace('/\D+/', '', $code) ?? '';
    if (strlen($code) !== 6) {
        return [false, 'Код состоит из 6 цифр — проверьте письмо.'];
    }
    if (strtotime((string)$row['code_expires_at']) < time()) {
        return [false, 'Срок действия кода истёк. Запросите новый код.'];
    }
    if ((int)$row['code_tries'] >= 5) {
        return [false, 'Слишком много неверных попыток. Запросите новый код.'];
    }
    if (!password_verify($code, (string)$row['code_hash'])) {
        db()->prepare('UPDATE contract_signatures SET code_tries = code_tries + 1, updated_at = ? WHERE id = ?')
            ->execute([sign_now(), (int)$row['id']]);
        $left = max(0, 5 - ((int)$row['code_tries'] + 1));
        return [false, 'Неверный код. Осталось попыток: ' . $left . '.'];
    }

    db()->prepare("UPDATE contract_signatures SET method = 'pes', signer_name = ?, consent = ?, updated_at = ? WHERE id = ?")
        ->execute([sign_signer_name($c), 'ПЭП: ознакомление с договором, согласие с Приложением № 1, подтверждение владения e-mail', sign_now(), (int)$row['id']]);

    return sign_finalize($c, $thread, (int)$row['id']);
}

/* =====================================================================
   5. СКАН С ПОДПИСЬЮ
   ===================================================================== */

/** @return array{0:bool,1:string} */
function sign_upload_scan(array $c, ?array $thread, array $user): array
{
    if (sign_state((int)$c['id'])) {
        return [false, 'Договор уже подписан.'];
    }
    $f = $_FILES['scan'] ?? null;
    if (!is_array($f) || (int)($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $code = (int)($f['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE) {
            return [false, 'Файл слишком большой. Загрузите фото до 6 МБ — можно сжать его в галерее телефона.'];
        }
        return [false, 'Выберите файл со сканом или фото подписанного листа.'];
    }
    $size = (int)($f['size'] ?? 0);
    $limitMb = min(10, max(1, (int)(cfg()['upload_max_mb'] ?? 6)));
    if ($size <= 0 || $size > $limitMb * 1024 * 1024) {
        return [false, 'Файл должен быть не больше ' . $limitMb . ' МБ.'];
    }
    $tmp = (string)($f['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return [false, 'Не удалось принять файл. Попробуйте ещё раз.'];
    }
    $info = @getimagesize($tmp);
    if (!$info || !in_array((int)($info[2] ?? 0), [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
        return [false, 'Нужен файл JPG, PNG или WEBP. PDF-скан не подойдёт — сохраните страницу как картинку.'];
    }
    if ((int)$info[0] < 400 || (int)$info[1] < 400) {
        return [false, 'Разрешение слишком низкое. Сфотографируйте лист крупно при хорошем свете.'];
    }
    if (!function_exists('imagecreatefromstring')) {
        return [false, 'На сервере не установлено расширение GD — не получится вставить скан в договор. Напишите нам в чат, подпишем другим способом.'];
    }

    $ext = 'jpg';
    $name = 'scan-' . (int)$c['id'] . '-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
    $path = sign_dir() . '/' . $name;

    // Приводим фото к нормальному виду: поворот по EXIF, белый фон, разумный размер.
    $bin = (string)@file_get_contents($tmp);
    $im = @imagecreatefromstring($bin);
    if ($im === false) {
        return [false, 'Не удалось прочитать изображение. Попробуйте другой файл.'];
    }
    if (function_exists('exif_read_data') && (int)$info[2] === IMAGETYPE_JPEG) {
        $ex = @exif_read_data($tmp);
        $o  = (int)($ex['Orientation'] ?? 1);
        $ang = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
        if ($ang !== 0) {
            $rot = imagerotate($im, $ang, 0);
            if ($rot !== false) { imagedestroy($im); $im = $rot; }
        }
    }
    $w = imagesx($im); $h = imagesy($im);
    $scale = min(1.0, 1800 / max(1, $w), 2400 / max(1, $h));
    if ($scale < 1.0) {
        $sc = imagescale($im, max(1, (int)round($w * $scale)), max(1, (int)round($h * $scale)), IMG_BILINEAR_FIXED);
        if ($sc !== false) { imagedestroy($im); $im = $sc; }
    }
    $w = imagesx($im); $h = imagesy($im);
    $canvas = imagecreatetruecolor($w, $h);
    imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
    imagecopy($canvas, $im, 0, 0, 0, 0, $w, $h);
    imagedestroy($im);
    if (!imagejpeg($canvas, $path, 88)) {
        imagedestroy($canvas);
        return [false, 'Не удалось сохранить скан. Попробуйте ещё раз.'];
    }
    imagedestroy($canvas);
    @chmod($path, 0644);

    $hash = (string)hash_file('sha256', $path);
    $now  = sign_now();
    db()->prepare("INSERT INTO contract_signatures (contract_id, thread_id, user_id, method, status, signer_name, signer_email, scan_file, scan_hash, scan_size, consent, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)")
        ->execute([
            (int)$c['id'], $thread ? (int)$thread['id'] : 0, (int)$user['id'],
            'scan', 'pending', sign_signer_name($c), (string)($user['email'] ?? ''),
            $name, $hash, (int)filesize($path),
            'Скан: подтверждение собственноручного подписания и соответствия скана оригиналу',
            $now, $now,
        ]);
    $id = (int)db()->lastInsertId();
    if ($id <= 0) {
        $row = sign_pending((int)$c['id'], (int)$user['id']);
        $id = $row ? (int)$row['id'] : 0;
    }
    if ($id <= 0) {
        @unlink($path);
        return [false, 'Не удалось сохранить подпись. Попробуйте ещё раз.'];
    }
    return sign_finalize($c, $thread, $id);
}

/* =====================================================================
   6. ФИКСАЦИЯ ПОДПИСАНИЯ
   ===================================================================== */

/** @return array{0:bool,1:string} */
function sign_finalize(array $c, ?array $thread, int $sigId): array
{
    $sig = sign_row($sigId);
    if (!$sig) return [false, 'Запись о подписании не найдена.'];

    $cid = (int)$c['id'];
    $docHash = (string)($sig['doc_hash'] ?? '');
    $docFile = (string)($sig['doc_file'] ?? '');

    /* Архивная копия версии, которую видел заказчик. Её SHA-256 попадает в протокол. */
    if ($docHash === '') {
        try {
            $cNow = ctr_find($cid) ?: $c;
            $pdfName = basename((string)($cNow['file_pdf'] ?? ''));
            $src = $pdfName !== '' ? ctr_dir() . '/' . $pdfName : '';
            if ($src === '' || !is_file($src)) {
                [$pdfName] = ctr_generate_files($cNow);
                $cNow = ctr_find($cid) ?: $cNow;
                db()->prepare('UPDATE contracts SET file_pdf = ?, file_docx = ? WHERE id = ?')
                    ->execute([$pdfName, (string)($cNow['file_docx'] ?? ''), $cid]);
                $src = ctr_dir() . '/' . $pdfName;
            }
            if (is_file($src)) {
                $docHash = (string)hash_file('sha256', $src);
                $docFile = 'unsigned-' . $cid . '-' . date('Ymd-His') . '-' . substr($docHash, 0, 8) . '.pdf';
                @copy($src, sign_dir() . '/' . $docFile);
            }
        } catch (Throwable $e) {
            $docHash = '';
            $docFile = '';
        }
    }

    $now = sign_now();
    db()->prepare("UPDATE contract_signatures SET status = 'signed', signed_at = ?, ip = ?, ua = ?, doc_hash = ?, doc_file = ?, updated_at = ? WHERE id = ?")
        ->execute([$now, sign_ip(), sign_ua(), $docHash, $docFile, $now, $sigId]);
    ctr_signature_row($cid, true);
    // Незавершённые попытки (например, старый код ПЭП) больше не действуют.
    try {
        db()->prepare("DELETE FROM contract_signatures WHERE contract_id = ? AND status = 'pending' AND id <> ?")
            ->execute([$cid, $sigId]);
    } catch (Throwable $e) {
    }

    /* Статус в чате / покупках */
    try {
        if ($thread) {
            db()->prepare("UPDATE chat_threads SET contract_status = 'signed', updated_at = ? WHERE id = ?")
                ->execute([$now, (int)$thread['id']]);
        }
        db()->prepare("UPDATE chat_threads SET contract_status = 'signed', updated_at = ? WHERE contract_id = ? AND contract_status <> 'signed'")
            ->execute([$now, $cid]);
    } catch (Throwable $e) {
    }

    /* Пересобираем PDF и DOCX — теперь уже с подписью и протоколом */
    $warning = '';
    try {
        $cNow = ctr_find($cid) ?: $c;
        [$pdf, $docx] = ctr_generate_files($cNow);
        db()->prepare('UPDATE contracts SET file_pdf = ?, file_docx = ?, updated_at = ? WHERE id = ?')
            ->execute([$pdf, $docx, $now, $cid]);
    } catch (Throwable $e) {
        $warning = ' Файлы договора не пересобрались: ' . $e->getMessage() . '. Напишите нам в чат — исправим.';
    }

    $cNow = ctr_find($cid) ?: $c;
    $sig  = sign_row($sigId) ?: $sig;

    /* Уведомление в чат */
    if (function_exists('chat_system')) {
        $tid = $thread ? (int)$thread['id'] : 0;
        if ($tid <= 0) {
            try {
                $st = db()->prepare('SELECT id FROM chat_threads WHERE contract_id = ? ORDER BY id DESC LIMIT 1');
                $st->execute([$cid]);
                $tid = (int)($st->fetchColumn() ?: 0);
            } catch (Throwable $e) {
            }
        }
        if ($tid > 0) {
            chat_system($tid, 'Договор № ' . (string)$cNow['num'] . ' подписан клиентом (' . sign_method_short((string)$sig['method']) . ') ✓');
        }
    }

    /* Письма: подтверждение заказчику и уведомление исполнителю */
    $clientMail = trim((string)($sig['signer_email'] ?? '')) !== ''
        ? (string)$sig['signer_email']
        : trim((string)($cNow['client_email'] ?? ''));
    if ($clientMail !== '' && filter_var($clientMail, FILTER_VALIDATE_EMAIL) && mail_smtp_on()) {
        smtp_send($clientMail, 'Договор № ' . (string)$cNow['num'] . ' подписан — ' . (string)(cfg()['brand'] ?? 'aura•sites'), sign_mail_done_html($cNow, $sig, false));
    }
    $execMail = trim((string)($cNow['exec_email'] ?? ''));
    if ($execMail !== '' && filter_var($execMail, FILTER_VALIDATE_EMAIL) && mail_smtp_on()) {
        smtp_send($execMail, 'Клиент подписал договор № ' . (string)$cNow['num'], sign_mail_done_html($cNow, $sig, true));
    }

    return [true, 'Договор подписан — спасибо! Подписанный экземпляр уже доступен для скачивания.' . $warning];
}

/* =====================================================================
   7. ПИСЬМА
   ===================================================================== */

function sign_mail_wrap(string $title, string $body): string
{
    $brand = (string)(cfg()['brand'] ?? 'aura•sites');
    $site  = rtrim((string)(cfg()['site_url'] ?? ''), '/');
    return '<!DOCTYPE html><html lang="ru"><body style="margin:0;padding:0;background:#f4f5fa;font-family:Arial,Helvetica,sans-serif;color:#1b1d2a">'
        . '<div style="max-width:560px;margin:0 auto;padding:28px 18px">'
        . '<div style="background:#0b0b16;border-radius:18px 18px 0 0;padding:20px 26px;color:#fff">'
        . '<div style="font-size:17px;font-weight:700;letter-spacing:.02em">' . htmlspecialchars($brand, ENT_QUOTES, 'UTF-8') . '</div>'
        . '<div style="font-size:11px;color:#9aa0b8;margin-top:3px">договоры и документы</div></div>'
        . '<div style="background:#fff;border-radius:0 0 18px 18px;padding:26px">'
        . '<h1 style="font-size:20px;line-height:1.35;margin:0 0 14px">' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h1>'
        . $body
        . '<p style="font-size:12px;color:#7b819b;line-height:1.6;margin:22px 0 0">Если у вас возникли вопросы — ответьте на это письмо или напишите в чат личного кабинета.</p>'
        . '</div>'
        . '<div style="text-align:center;font-size:11px;color:#9aa0b8;padding-top:14px">' . htmlspecialchars($site, ENT_QUOTES, 'UTF-8') . '</div>'
        . '</div></body></html>';
}

function sign_mail_code_html(array $c, string $name, string $code, string $email): string
{
    $safeName = htmlspecialchars($name !== '' ? $name : 'коллега', ENT_QUOTES, 'UTF-8');
    $num  = htmlspecialchars((string)$c['num'], ENT_QUOTES, 'UTF-8');
    $date = htmlspecialchars(ctr_ru_date((string)$c['doc_date']), ENT_QUOTES, 'UTF-8');
    $safeEmail = htmlspecialchars($email, ENT_QUOTES, 'UTF-8');
    $body = '<p style="font-size:14px;line-height:1.65;margin:0 0 16px">Здравствуйте, ' . $safeName . '!</p>'
        . '<p style="font-size:14px;line-height:1.65;margin:0 0 18px">Вы подписываете договор <b>№ ' . $num . ' от ' . $date . '</b> простой электронной подписью. Код подтверждения:</p>'
        . '<div style="background:#f1f0ff;border:1px solid #d9d5ff;border-radius:14px;padding:18px;text-align:center;font-size:34px;letter-spacing:.28em;font-weight:700;color:#4c2ecf">' . $code . '</div>'
        . '<p style="font-size:13px;line-height:1.6;margin:18px 0 0">Код действует <b>15 минут</b> и подходит только для одного подписания. Введите его на сайте в открытой странице подписания.</p>'
        . '<p style="font-size:13px;line-height:1.6;margin:12px 0 0;color:#8a3b3b"><b>Если вы не запрашивали код</b>, никому его не сообщайте и напишите нам — возможно, кто-то пытается войти в ваш аккаунт.</p>'
        . '<p style="font-size:12px;color:#7b819b;line-height:1.6;margin:14px 0 0">Адрес получателя: ' . $safeEmail . '</p>';
    return sign_mail_wrap('Код подписания договора № ' . (string)$c['num'], $body);
}

function sign_mail_done_html(array $c, array $sig, bool $forExec): string
{
    $num  = htmlspecialchars((string)$c['num'], ENT_QUOTES, 'UTF-8');
    $date = htmlspecialchars(ctr_ru_date((string)$c['doc_date']), ENT_QUOTES, 'UTF-8');
    $who  = htmlspecialchars((string)($sig['signer_name'] ?? ''), ENT_QUOTES, 'UTF-8');
    $method = sign_method_label((string)($sig['method'] ?? ''));
    $when = htmlspecialchars(sign_dt((string)($sig['signed_at'] ?? '')));
    $link = rtrim((string)(cfg()['site_url'] ?? ''), '/') . '/contract?id=' . (int)$c['id'] . '&fmt=pdf';
    $hash = (string)($sig['doc_hash'] ?? '');
    $body = $forExec
        ? '<p style="font-size:14px;line-height:1.65;margin:0 0 16px">Клиент подписал договор <b>№ ' . $num . ' от ' . $date . '</b>.</p>'
        : '<p style="font-size:14px;line-height:1.65;margin:0 0 16px">Договор <b>№ ' . $num . ' от ' . $date . '</b> подписан. Спасибо!</p>';
    $body .= '<table style="width:100%;border-collapse:collapse;font-size:13px;line-height:1.6">'
        . '<tr><td style="padding:6px 0;color:#7b819b">Способ</td><td style="padding:6px 0"><b>' . htmlspecialchars($method, ENT_QUOTES, 'UTF-8') . '</b></td></tr>'
        . '<tr><td style="padding:6px 0;color:#7b819b">Подписант</td><td style="padding:6px 0"><b>' . $who . '</b></td></tr>'
        . '<tr><td style="padding:6px 0;color:#7b819b">Дата и время</td><td style="padding:6px 0">' . $when . '</td></tr>'
        . ($hash !== '' ? '<tr><td style="padding:6px 0;color:#7b819b;vertical-align:top">SHA-256</td><td style="padding:6px 0;font-family:monospace;font-size:10px;word-break:break-all">' . htmlspecialchars($hash, ENT_QUOTES, 'UTF-8') . '</td></tr>' : '')
        . '</table>'
        . '<p style="margin:20px 0 0"><a href="' . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '" style="display:inline-block;background:linear-gradient(135deg,#8b5cf6,#22d3ee);color:#fff;text-decoration:none;padding:12px 22px;border-radius:12px;font-size:14px;font-weight:700">Открыть подписанный договор</a></p>'
        . '<p style="font-size:12px;color:#7b819b;line-height:1.6;margin:14px 0 0">Ссылка открывается после входа в личный кабинет.</p>';
    return sign_mail_wrap($forExec ? 'Клиент подписал договор № ' . (string)$c['num'] : 'Договор № ' . (string)$c['num'] . ' подписан', $body);
}
