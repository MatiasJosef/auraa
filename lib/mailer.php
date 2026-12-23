<?php
declare(strict_types=1);

/**
 * ============================================================
 *  aura•sites — отправка писем через SMTP
 * ============================================================
 *  Настройки задаются в админке: Настройки → Почта (SMTP).
 *  Без внешних зависимостей: чистый SMTP-клиент на сокетах
 *  (SSL или STARTTLS, AUTH LOGIN).
 */

function mail_smtp_on(): bool
{
    return setting('smtp_enabled', '0') === '1'
        && trim((string)setting('smtp_host', '')) !== ''
        && trim((string)setting('smtp_user', '')) !== ''
        && (string)setting('smtp_pass', '') !== '';
}

/**
 * Соединение с SMTP: приветствие, EHLO, при STARTTLS — шифрование.
 * SSL-сбой в PHP часто даёт пустой $errstr — достаём причину из
 * error_get_last(). Имя хоста резолвим в IPv4 (обход IPv6-проблем).
 * @return array{0:resource|null,1:string}
 */
function smtp_connect(string $host, int $port, string $mode, bool $verify)
{
    $addr = $host;
    $rec  = @dns_get_record($host, DNS_A);
    if (is_array($rec) && !empty($rec[0]['ip'])) {
        $addr = $rec[0]['ip'];
    }
    $ctx = stream_context_create(['ssl' => [
        'SNI_enabled'       => true,
        'peer_name'         => $host,
        'verify_peer'       => $verify,
        'verify_peer_name'  => $verify,
        'allow_self_signed' => !$verify,
    ]]);
    $fp = @stream_socket_client(
        ($mode === 'ssl' ? 'ssl://' : 'tcp://') . $addr . ':' . $port,
        $en, $es, 10, STREAM_CLIENT_CONNECT, $ctx
    );
    if (!$fp) {
        $last = error_get_last();
        $why  = trim((string)$es) !== '' ? $es : (string)($last['message'] ?? '');
        $why  = preg_replace('/^stream_socket_client\(\):\s*/', '', $why);
        return [null, trim($why) !== '' ? $why : 'соединение не установлено (код ' . (int)$en . ')'];
    }
    stream_set_timeout($fp, 10);

    $read = static function () use ($fp): string {
        $data = '';
        while (($line = fgets($fp, 515)) !== false) {
            $data .= $line;
            if (isset($line[3]) && $line[3] === ' ') break;
        }
        return $data;
    };
    $ok = static function (string $resp, array $codes): bool {
        return in_array((int)substr($resp, 0, 3), $codes, true);
    };
    $put = static function (string $cmd) use ($fp): void { fwrite($fp, $cmd . "\r\n"); };
    $fail = static function (string $why) use ($fp): array { @fclose($fp); return [null, $why]; };

    $ehlo = 'EHLO ' . (parse_url((string)(cfg()['site_url'] ?? ''), PHP_URL_HOST) ?: 'localhost');
    if (!$ok($read(), [220])) return $fail('сервер не ответил приветствием');
    $put($ehlo);
    if (!$ok($read(), [250])) return $fail('EHLO отклонён');
    if ($mode === 'starttls') {
        $put('STARTTLS');
        if (!$ok($read(), [220])) return $fail('STARTTLS отклонён сервером');
        $crypto = @stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
        if (!$crypto) {
            $last = error_get_last();
            return $fail('TLS-рукопожатие не удалось: ' . (string)($last['message'] ?? 'неизвестная причина'));
        }
        $put($ehlo);
        if (!$ok($read(), [250])) return $fail('EHLO после TLS отклонён');
    }
    return [$fp, ''];
}

/**
 * Отправить HTML-письмо. Возвращает [ok, error].
 * При сбое соединения пробует: без проверки сертификата (битый CA-бандл
 * на хостинге), затем запасной режим/порт (465 SSL <-> 587 STARTTLS).
 * Ошибки авторизации не ретраятся — сразу показываются.
 * @return array{0:bool,1:string}
 */
function smtp_send(string $to, string $subject, string $html): array
{
    $host = trim((string)setting('smtp_host', ''));
    $port = (int)setting('smtp_port', '465') ?: 465;
    $sec  = setting('smtp_secure', 'ssl') === 'starttls' ? 'starttls' : 'ssl';
    $user = trim((string)setting('smtp_user', ''));
    $pass = (string)setting('smtp_pass', '');
    $from = trim((string)setting('smtp_from', 'support@aura-assistant.ru')) ?: 'support@aura-assistant.ru';
    $name = trim((string)setting('smtp_from_name', (string)(cfg()['brand'] ?? 'aura•sites')));
    $ehloHost = parse_url((string)(cfg()['site_url'] ?? ''), PHP_URL_HOST) ?: 'localhost';

    $plans = [[$sec, $port, true], [$sec, $port, false]];
    $alt   = $sec === 'ssl' ? ['starttls', 587] : ['ssl', 465];
    if ($port !== $alt[1]) {
        $plans[] = [$alt[0], $alt[1], true];
        $plans[] = [$alt[0], $alt[1], false];
    }

    $tried   = [];
    $deadline = time() + 25;
    foreach ($plans as [$mode, $p, $verify]) {
        if (time() > $deadline) break;
        $label = $mode . ':' . $p . ($verify ? '' : ' (без проверки сертификата)');
        [$fp, $why] = smtp_connect($host, $p, $mode, $verify);
        if (!$fp) {
            $tried[] = $label . ' — ' . $why;
            continue;
        }
        stream_set_timeout($fp, 10);
        $read = static function () use ($fp): string {
            $data = '';
            while (($line = fgets($fp, 515)) !== false) {
                $data .= $line;
                if (isset($line[3]) && $line[3] === ' ') break;
            }
            return $data;
        };
        $ok = static function (string $resp, array $codes): bool {
            return in_array((int)substr($resp, 0, 3), $codes, true);
        };
        $put = static function (string $cmd) use ($fp): void { fwrite($fp, $cmd . "\r\n"); };
        try {
            $put('AUTH LOGIN');
            if (!$ok($read(), [334])) throw new RuntimeException('AUTH LOGIN отклонён');
            $put(base64_encode($user));
            if (!$ok($read(), [334])) throw new RuntimeException('логин SMTP отклонён');
            $put(base64_encode($pass));
            if (!$ok($read(), [235])) throw new RuntimeException('пароль SMTP отклонён — проверьте логин/пароль ящика');
            $put('MAIL FROM:<' . $from . '>');
            if (!$ok($read(), [250])) throw new RuntimeException('MAIL FROM отклонён — сервер не принимает адрес ' . $from);
            $put('RCPT TO:<' . $to . '>');
            if (!$ok($read(), [250, 251])) throw new RuntimeException('RCPT TO отклонён');
            $put('DATA');
            if (!$ok($read(), [354])) throw new RuntimeException('DATA отклонён');
            $headers = [
                'Date: ' . date('r'),
                'From: =?UTF-8?B?' . base64_encode($name) . '?= <' . $from . '>',
                'To: <' . $to . '>',
                'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
                'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $ehloHost . '>',
                'MIME-Version: 1.0',
                'Content-Type: text/html; charset=UTF-8',
                'Content-Transfer-Encoding: base64',
            ];
            $put(implode("\r\n", $headers) . "\r\n\r\n" . chunk_split(base64_encode($html), 76, "\r\n") . "\r\n.");
            if (!$ok($read(), [250])) throw new RuntimeException('письмо не принято сервером');
            $put('QUIT');
            fclose($fp);
            return [true, ''];
        } catch (Throwable $e) {
            @fclose($fp);
            return [false, $label . ': ' . $e->getMessage()];
        }
    }
    return [false, implode('; ', $tried) . '. Если везде таймаут/отказ — хостинг блокирует исходящий SMTP: откройте порт у провайдера или используйте его SMTP-релей.'];
}

/**
 * Фирменное HTML-письмо с кодом подтверждения по центру.
 * Тёмная тема сайта, градиент violet→cyan, табличная вёрстка
 * с инлайн-стилями — корректно отображается в почтовых клиентах.
 */
function verify_mail_html(string $name, string $code, string $link): string
{
    $brand = htmlspecialchars((string)(cfg()['brand'] ?? 'aura•sites'), ENT_QUOTES);
    $hello = htmlspecialchars($name !== '' ? $name : 'друг', ENT_QUOTES);
    $code  = htmlspecialchars($code, ENT_QUOTES);
    $link  = htmlspecialchars($link, ENT_QUOTES);
    $from  = htmlspecialchars((string)setting('smtp_from', 'support@aura-assistant.ru'), ENT_QUOTES);
    $site  = htmlspecialchars(rtrim((string)(cfg()['site_url'] ?? ''), '/'), ENT_QUOTES);
    $year  = date('Y');

    return <<<HTML
<!DOCTYPE html>
<html lang="ru" xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="dark">
<title>Код подтверждения — {$brand}</title>
</head>
<body style="margin:0;padding:0;background-color:#08080f;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#08080f;">
<tr><td align="center" style="padding:36px 14px;">

    <table role="presentation" width="560" cellpadding="0" cellspacing="0" border="0" style="width:560px;max-width:100%;background-color:#12121e;border:1px solid #26263a;border-radius:20px;overflow:hidden;">
        <tr><td height="5" style="height:5px;line-height:5px;font-size:0;background-color:#8b5cf6;background-image:linear-gradient(90deg,#8b5cf6,#22d3ee);">&nbsp;</td></tr>
        <tr><td style="padding:34px 38px 30px;font-family:Arial,Helvetica,sans-serif;">

            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                <tr>
                    <td style="font-family:Arial,Helvetica,sans-serif;font-size:19px;font-weight:bold;color:#ffffff;letter-spacing:.5px;">aura<span style="color:#22d3ee;">&#8226;sites</span></td>
                    <td align="right" style="font-family:Arial,Helvetica,sans-serif;font-size:18px;color:#8b5cf6;">&#10022;</td>
                </tr>
            </table>

            <h1 style="margin:26px 0 10px;font-family:Arial,Helvetica,sans-serif;font-size:24px;line-height:1.25;font-weight:bold;color:#ffffff;">Подтвердите почту</h1>
            <p style="margin:0 0 8px;font-family:Arial,Helvetica,sans-serif;font-size:14.5px;line-height:1.65;color:#a3a3bd;">Привет, <b style="color:#ffffff;">{$hello}</b>! Вы регистрируетесь на {$brand}. Остался один шаг — введите этот код на странице подтверждения:</p>

            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:22px 0;">
                <tr>
                    <td align="center" style="background-color:#0c0c15;border:1px dashed #3d3d5c;border-radius:14px;padding:24px 10px;">
                        <div style="font-family:'Courier New',monospace;font-size:36px;font-weight:bold;letter-spacing:14px;color:#22d3ee;text-align:center;">{$code}</div>
                        <div style="margin-top:8px;font-family:Arial,Helvetica,sans-serif;font-size:12px;color:#6f6f8a;text-align:center;">код действует 30 минут</div>
                    </td>
                </tr>
            </table>

            <p style="margin:0 0 16px;font-family:Arial,Helvetica,sans-serif;font-size:14.5px;line-height:1.65;color:#a3a3bd;">Или просто нажмите кнопку — почта подтвердится сама:</p>
            <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%">
                <tr>
                    <td align="center">
                        <a href="{$link}" target="_blank" style="display:inline-block;padding:14px 36px;font-family:Arial,Helvetica,sans-serif;font-size:15px;font-weight:bold;color:#ffffff;text-decoration:none;border-radius:12px;background-color:#8b5cf6;background-image:linear-gradient(92deg,#8b5cf6,#22d3ee);">Подтвердить почту &#10022;</a>
                    </td>
                </tr>
            </table>

            <p style="margin:20px 0 0;font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:1.6;color:#6f6f8a;word-break:break-all;">Если кнопка не работает, откройте ссылку вручную:<br><a href="{$link}" target="_blank" style="color:#22d3ee;text-decoration:none;">{$link}</a></p>

            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:26px;border-top:1px solid #26263a;">
                <tr><td style="padding-top:18px;font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:1.7;color:#6f6f8a;">
                    Если вы не регистрировались на {$brand} — просто проигнорируйте это письмо, аккаунт не будет активирован.<br>
                    Вопросы: <a href="mailto:{$from}" style="color:#22d3ee;text-decoration:none;">{$from}</a> &#183; <a href="{$site}" target="_blank" style="color:#22d3ee;text-decoration:none;">{$site}</a><br>
                    &#169; {$year} {$brand} &#183; сайты с аурой &#10022;
                </td></tr>
            </table>

        </td></tr>
    </table>

</td></tr>
</table>
</body>
</html>
HTML;
}


/**
 * Универсальное фирменное письмо: тёмная тема сайта, градиент violet→cyan,
 * табличная вёрстка с инлайн-стилями. Тот же шаблон, что и у письма
 * подтверждения почты, — чтобы все письма выглядели одинаково.
 *
 * $o = [
 *   'title'     => заголовок <title> и превью,
 *   'heading'   => крупный заголовок письма,
 *   'lead'      => HTML-абзац(ы) под заголовком,
 *   'code'      => код для крупного блока (необязательно),
 *   'code_note' => подпись под кодом,
 *   'facts'     => [['label'=>..., 'value'=>...], ...] (необязательно),
 *   'cta_url'   => ссылка кнопки (необязательно),
 *   'cta_label' => текст кнопки,
 *   'fine'      => HTML мелким шрифтом внизу карточки,
 * ]
 */
function brand_mail_html(array $o): string
{
    $brand = htmlspecialchars((string)(cfg()['brand'] ?? 'aura•sites'), ENT_QUOTES);
    $from  = htmlspecialchars((string)setting('smtp_from', 'support@aura-assistant.ru'), ENT_QUOTES);
    $site  = htmlspecialchars(rtrim((string)(cfg()['site_url'] ?? ''), '/'), ENT_QUOTES);
    $year  = date('Y');

    $docTitle = htmlspecialchars((string)($o['title'] ?? 'Письмо'), ENT_QUOTES);
    $heading  = htmlspecialchars((string)($o['heading'] ?? ''), ENT_QUOTES);
    $lead     = (string)($o['lead'] ?? '');
    $fine     = (string)($o['fine'] ?? '');

    $codeBlock = '';
    if ((string)($o['code'] ?? '') !== '') {
        $code = htmlspecialchars((string)$o['code'], ENT_QUOTES);
        $note = htmlspecialchars((string)($o['code_note'] ?? 'код действует 15 минут'), ENT_QUOTES);
        $codeBlock = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:22px 0;">'
            . '<tr><td align="center" style="background-color:#0c0c15;border:1px dashed #3d3d5c;border-radius:14px;padding:24px 10px;">'
            . '<div style="font-family:\'Courier New\',monospace;font-size:36px;font-weight:bold;letter-spacing:14px;color:#22d3ee;text-align:center;">' . $code . '</div>'
            . '<div style="margin-top:8px;font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:1.5;color:#6f6f8a;text-align:center;">' . $note . '</div>'
            . '</td></tr></table>';
    }

    $factsBlock = '';
    if (!empty($o['facts']) && is_array($o['facts'])) {
        $rows = '';
        foreach ($o['facts'] as $f) {
            $label = htmlspecialchars((string)($f['label'] ?? ''), ENT_QUOTES);
            $value = htmlspecialchars((string)($f['value'] ?? ''), ENT_QUOTES);
            $rows .= '<tr>'
                . '<td style="padding:10px 14px 10px 0;font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:1.5;color:#6f6f8a;white-space:nowrap;vertical-align:top;">' . $label . '</td>'
                . '<td style="padding:10px 0;font-family:Arial,Helvetica,sans-serif;font-size:13.5px;line-height:1.5;font-weight:bold;color:#ffffff;vertical-align:top;">' . $value . '</td>'
                . '</tr>';
        }
        $factsBlock = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:18px 0 0;border-collapse:collapse;">' . $rows . '</table>';
    }

    $ctaBlock = '';
    if ((string)($o['cta_url'] ?? '') !== '' && (string)($o['cta_label'] ?? '') !== '') {
        $ctaUrl   = htmlspecialchars((string)$o['cta_url'], ENT_QUOTES);
        $ctaLabel = htmlspecialchars((string)$o['cta_label'], ENT_QUOTES);
        $ctaBlock = '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:24px 0 0;">'
            . '<tr><td align="center">'
            . '<a href="' . $ctaUrl . '" target="_blank" style="display:inline-block;padding:14px 36px;font-family:Arial,Helvetica,sans-serif;font-size:15px;font-weight:bold;color:#ffffff;text-decoration:none;border-radius:12px;background-color:#8b5cf6;background-image:linear-gradient(92deg,#8b5cf6,#22d3ee);">' . $ctaLabel . ' &#10022;</a>'
            . '</td></tr></table>';
    }

    return <<<HTML
<!DOCTYPE html>
<html lang="ru" xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="dark">
<title>{$docTitle} — {$brand}</title>
</head>
<body style="margin:0;padding:0;background-color:#08080f;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#08080f;">
<tr><td align="center" style="padding:36px 14px;">

    <table role="presentation" width="560" cellpadding="0" cellspacing="0" border="0" style="width:560px;max-width:100%;background-color:#12121e;border:1px solid #26263a;border-radius:20px;overflow:hidden;">
        <tr><td height="5" style="height:5px;line-height:5px;font-size:0;background-color:#8b5cf6;background-image:linear-gradient(90deg,#8b5cf6,#22d3ee);">&nbsp;</td></tr>
        <tr><td style="padding:34px 38px 30px;font-family:Arial,Helvetica,sans-serif;">

            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                <tr>
                    <td style="font-family:Arial,Helvetica,sans-serif;font-size:19px;font-weight:bold;color:#ffffff;letter-spacing:.5px;">aura<span style="color:#22d3ee;">&#8226;sites</span></td>
                    <td align="right" style="font-family:Arial,Helvetica,sans-serif;font-size:18px;color:#8b5cf6;">&#10022;</td>
                </tr>
            </table>

            <h1 style="margin:26px 0 10px;font-family:Arial,Helvetica,sans-serif;font-size:24px;line-height:1.25;font-weight:bold;color:#ffffff;">{$heading}</h1>
            {$lead}
            {$codeBlock}
            {$factsBlock}
            {$ctaBlock}
            {$fine}

            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:26px;border-top:1px solid #26263a;">
                <tr><td style="padding-top:18px;font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:1.7;color:#6f6f8a;">
                    Вопросы: <a href="mailto:{$from}" style="color:#22d3ee;text-decoration:none;">{$from}</a> &#183; <a href="{$site}" target="_blank" style="color:#22d3ee;text-decoration:none;">{$site}</a><br>
                    &#169; {$year} {$brand} &#183; сайты с аурой &#10022;
                </td></tr>
            </table>

        </td></tr>
    </table>

</td></tr>
</table>
</body>
</html>
HTML;
}

/** Письмо сброса пароля: фирменный стиль, кнопка-ссылка по центру. */
function reset_mail_html(string $name, string $link): string
{
    $brand = htmlspecialchars((string)(cfg()['brand'] ?? 'aura•sites'), ENT_QUOTES);
    $hello = htmlspecialchars($name !== '' ? $name : 'друг', ENT_QUOTES);
    $link  = htmlspecialchars($link, ENT_QUOTES);
    $from  = htmlspecialchars((string)setting('smtp_from', 'support@aura-assistant.ru'), ENT_QUOTES);
    $site  = htmlspecialchars(rtrim((string)(cfg()['site_url'] ?? ''), '/'), ENT_QUOTES);
    $year  = date('Y');

    return <<<HTML
<!DOCTYPE html>
<html lang="ru" xmlns="http://www.w3.org/1999/xhtml">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="color-scheme" content="dark"><title>Сброс пароля — {$brand}</title></head>
<body style="margin:0;padding:0;background-color:#08080f;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#08080f;">
<tr><td align="center" style="padding:36px 14px;">
    <table role="presentation" width="560" cellpadding="0" cellspacing="0" border="0" style="width:560px;max-width:100%;background-color:#12121e;border:1px solid #26263a;border-radius:20px;overflow:hidden;">
        <tr><td height="5" style="height:5px;line-height:5px;font-size:0;background-color:#8b5cf6;background-image:linear-gradient(90deg,#8b5cf6,#22d3ee);">&nbsp;</td></tr>
        <tr><td style="padding:34px 38px 30px;font-family:Arial,Helvetica,sans-serif;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>
                <td style="font-size:19px;font-weight:bold;color:#ffffff;letter-spacing:.5px;">aura<span style="color:#22d3ee;">&#8226;sites</span></td>
                <td align="right" style="font-size:18px;color:#8b5cf6;">&#10022;</td>
            </tr></table>
            <h1 style="margin:26px 0 10px;font-size:24px;line-height:1.25;font-weight:bold;color:#ffffff;">Сброс пароля</h1>
            <p style="margin:0 0 20px;font-size:14.5px;line-height:1.65;color:#a3a3bd;">Привет, <b style="color:#ffffff;">{$hello}</b>! Кто-то (надеемся, вы) попросил сбросить пароль от кабинета {$brand}. Нажмите кнопку — откроется страница, где можно задать новый пароль:</p>
            <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%"><tr><td align="center">
                <a href="{$link}" target="_blank" style="display:inline-block;padding:14px 36px;font-size:15px;font-weight:bold;color:#ffffff;text-decoration:none;border-radius:12px;background-color:#8b5cf6;background-image:linear-gradient(92deg,#8b5cf6,#22d3ee);">Задать новый пароль &#10022;</a>
            </td></tr></table>
            <p style="margin:18px 0 0;font-size:12.5px;line-height:1.6;color:#6f6f8a;text-align:center;">Ссылка действует 30 минут и сработает один раз.</p>
            <p style="margin:16px 0 0;font-size:12px;line-height:1.6;color:#6f6f8a;word-break:break-all;">Если кнопка не работает, откройте ссылку вручную:<br><a href="{$link}" target="_blank" style="color:#22d3ee;text-decoration:none;">{$link}</a></p>
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:26px;border-top:1px solid #26263a;"><tr><td style="padding-top:18px;font-size:12px;line-height:1.7;color:#6f6f8a;">
                Если вы не запрашивали сброс — просто проигнорируйте письмо, старый пароль продолжит работать.<br>
                Вопросы: <a href="mailto:{$from}" style="color:#22d3ee;text-decoration:none;">{$from}</a> &#183; <a href="{$site}" target="_blank" style="color:#22d3ee;text-decoration:none;">{$site}</a><br>
                &#169; {$year} {$brand} &#183; сайты с аурой &#10022;
            </td></tr></table>
        </td></tr>
    </table>
</td></tr>
</table>
</body>
</html>
HTML;
}


/** Письмо со сменой почты: код подтверждения нового адреса (без ссылки). */
function email_change_mail_html(string $name, string $code): string
{
    $brand = htmlspecialchars((string)(cfg()['brand'] ?? 'aura•sites'), ENT_QUOTES);
    $hello = htmlspecialchars($name !== '' ? $name : 'друг', ENT_QUOTES);
    $code  = htmlspecialchars($code, ENT_QUOTES);
    $from  = htmlspecialchars((string)setting('smtp_from', 'support@aura-assistant.ru'), ENT_QUOTES);
    $site  = htmlspecialchars(rtrim((string)(cfg()['site_url'] ?? ''), '/'), ENT_QUOTES);
    $year  = date('Y');

    return <<<HTML
<!DOCTYPE html>
<html lang="ru" xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="dark">
<title>Код смены почты — {$brand}</title>
</head>
<body style="margin:0;padding:0;background-color:#08080f;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#08080f;">
<tr><td align="center" style="padding:36px 14px;">

    <table role="presentation" width="560" cellpadding="0" cellspacing="0" border="0" style="width:560px;max-width:100%;background-color:#12121e;border:1px solid #26263a;border-radius:20px;overflow:hidden;">
        <tr><td height="5" style="height:5px;line-height:5px;font-size:0;background-color:#8b5cf6;background-image:linear-gradient(90deg,#8b5cf6,#22d3ee);">&nbsp;</td></tr>
        <tr><td style="padding:34px 38px 30px;font-family:Arial,Helvetica,sans-serif;">

            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                <tr>
                    <td style="font-family:Arial,Helvetica,sans-serif;font-size:19px;font-weight:bold;color:#ffffff;letter-spacing:.5px;">aura<span style="color:#22d3ee;">&#8226;sites</span></td>
                    <td align="right" style="font-family:Arial,Helvetica,sans-serif;font-size:18px;color:#8b5cf6;">&#10022;</td>
                </tr>
            </table>

            <h1 style="margin:26px 0 10px;font-family:Arial,Helvetica,sans-serif;font-size:24px;line-height:1.25;font-weight:bold;color:#ffffff;">Смена почты</h1>
            <p style="margin:0 0 8px;font-family:Arial,Helvetica,sans-serif;font-size:14.5px;line-height:1.65;color:#a3a3bd;">Привет, <b style="color:#ffffff;">{$hello}</b>! Вы запросили смену почты личного кабинета на {$brand}. Введите этот код в настройках кабинета — и новый адрес станет вашим логином:</p>

            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:22px 0;">
                <tr>
                    <td align="center" style="background-color:#0c0c15;border:1px dashed #3d3d5c;border-radius:14px;padding:24px 10px;">
                        <div style="font-family:'Courier New',monospace;font-size:36px;font-weight:bold;letter-spacing:14px;color:#22d3ee;text-align:center;">{$code}</div>
                        <div style="margin-top:8px;font-family:Arial,Helvetica,sans-serif;font-size:12px;color:#6f6f8a;text-align:center;">код действует 30 минут</div>
                    </td>
                </tr>
            </table>

            <p style="margin:0;font-family:Arial,Helvetica,sans-serif;font-size:14.5px;line-height:1.65;color:#a3a3bd;">Пока код не введён, почта и вход в кабинет остаются прежними.</p>

            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:26px;border-top:1px solid #26263a;">
                <tr><td style="padding-top:18px;font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:1.7;color:#6f6f8a;">
                    Если вы не запрашивали смену почты — просто проигнорируйте это письмо, адрес не изменится.<br>
                    Вопросы: <a href="mailto:{$from}" style="color:#22d3ee;text-decoration:none;">{$from}</a> &#183; <a href="{$site}" target="_blank" style="color:#22d3ee;text-decoration:none;">{$site}</a><br>
                    &#169; {$year} {$brand} &#183; сайты с аурой &#10022;
                </td></tr>
            </table>

        </td></tr>
    </table>

</td></tr>
</table>
</body>
</html>
HTML;
}
