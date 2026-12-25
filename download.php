<?php
declare(strict_types=1);

/**
 * Страница получения готового сайта.
 * Красивый адрес: /dist/<slug>-<key>  (rewrite в .htaccess)
 * Ключ одноразовый: скачивание погашает его.
 */

require_once __DIR__ . '/lib/helpers.php';
require_once __DIR__ . '/lib/dist.php';

if (!is_installed()) {
    http_response_code(503);
    exit('<!DOCTYPE html><meta charset="utf-8"><title>Технические работы</title><body style="background:#07070f;color:#f2f2f8;font:16px/1.6 system-ui;display:grid;place-items:center;min-height:100vh"><p>Сайт скоро вернётся.</p>');
}

$slug   = strtolower(trim((string)($_GET['slug'] ?? $_POST['slug'] ?? '')));
$code   = dist_key_normalize((string)($_GET['key'] ?? $_POST['key'] ?? ''));
$action = (string)($_POST['action'] ?? '');
$error  = '';
$done   = false;
$row    = null;

/* ---------- скачивание ---------- */
if ($action === 'download') {
    $result = dist_key_redeem($code, (string)($_SERVER['REMOTE_ADDR'] ?? ''), (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
    if (!$result['ok']) {
        $error = $result['msg'];
        $row   = $result['row'];
        $done  = false;
    } else {
        /** @var array $pkg */
        $pkg = $result['pkg'];
        $zip = (string)$result['zip'];
        if (!is_file($zip)) {
            $error = 'Архив не найден на сервере. Напишите нам — выдадим новый ключ.';
        } else {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            @set_time_limit(0);
            $name = (string)$pkg['slug'] . '.zip';
            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="' . $name . '"; filename*=UTF-8\'\'' . rawurlencode($name));
            header('Content-Length: ' . (string)filesize($zip));
            header('Content-Transfer-Encoding: binary');
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');
            header('X-Content-Type-Options: nosniff');
            if (function_exists('apache_setenv')) {
                @apache_setenv('no-gzip', '1');
            }
            readfile($zip);
            exit;
        }
    }
}

/* ---------- проверка ключа без списания ---------- */
if ($row === null && $code !== '') {
    $row = dist_key_find($code);
    if (!$row && $error === '') {
        $error = 'Ключ не найден. Проверьте, что скопировали его целиком, без лишних символов.';
    }
}

$state = dist_key_state($row);
if ($row && !$state['ok'] && $error === '') {
    $error = match ($state['reason']) {
        'used'    => 'Этот ключ уже использован. Если архив не скачался — напишите нам, и мы выдадим новый.',
        'expired' => 'Срок действия ключа истёк. Напишите нам — продлим или выдадим новый.',
        'revoked' => 'Ключ отозван. Свяжитесь с менеджером, чтобы получить новый.',
        default   => $state['label'] . '.',
    };
}

$accepted = $row !== null && $state['ok'] && $error === '';
$pkg      = $row ? (dist_packages(true)[(string)$row['slug']] ?? null) : null;
if ($row && !$pkg && $error === '') {
    $error = 'Файлы этого сайта временно недоступны. Напишите нам — всё выдадим вручную.';
    $accepted = false;
}
if ($accepted && $pkg) {
    $zipCheck = dist_ensure_zip($pkg);
    if (!$zipCheck['ok']) {
        $error = 'Архив временно недоступен: ' . $zipCheck['msg'];
        $accepted = false;
    }
}

$title       = $pkg ? (string)$pkg['title'] : ($row ? (string)$row['title'] : '');
$brand       = (string)cfg()['brand'];
$supportMail = seller_email();
$tg          = tg_url();
$vk          = vk_url();
$zipSize     = $pkg ? dist_format_size((int)$pkg['zip_size']) : '';
$usesLeft    = $row ? max(0, (int)$row['max_uses'] - (int)$row['uses']) : 0;
$siteUrl     = rtrim((string)cfg()['site_url'], '/');
$codeShow    = $code;
$keyParam    = $code !== '' ? ' value="' . e($codeShow) . '"' : '';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

?><!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $accepted ? 'Скачать сайт' : 'Получение сайта' ?> — <?= e($brand) ?></title>
<meta name="robots" content="noindex,nofollow">
<meta name="theme-color" content="#07070f">
<link rel="icon" type="image/svg+xml" href="/assets/img/favicon.svg">
<link rel="stylesheet" href="/assets/fonts/fonts.css">
<style>
:root{--bg:#07070f;--panel:#11111d;--panel2:#0b0b14;--line:rgba(255,255,255,.1);--tx:#f2f2f8;--mut:#9b9bb3;--v:#8b5cf6;--c:#22d3ee;--ok:#34d399;--err:#fb7185}
*{box-sizing:border-box;margin:0;padding:0}
html,body{min-height:100%}
body{background:var(--bg);color:var(--tx);font:16px/1.65 Manrope,system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;-webkit-font-smoothing:antialiased;display:flex;flex-direction:column;min-height:100vh;background-image:radial-gradient(680px 480px at 12% -5%,rgba(139,92,246,.2),transparent 60%),radial-gradient(680px 480px at 92% 105%,rgba(34,211,238,.12),transparent 60%)}
a{color:inherit;text-decoration:none}
.wrap{width:min(760px,92%);margin:0 auto;flex:1;display:flex;flex-direction:column;justify-content:center;padding:34px 0 26px}
.top{display:flex;align-items:center;justify-content:space-between;gap:16px;margin-bottom:26px}
.logo{display:inline-flex;align-items:center;gap:10px;font-weight:800;font-size:17px;letter-spacing:-.02em}
.logo svg{width:26px;height:26px;display:block;filter:drop-shadow(0 0 12px rgba(139,92,246,.6));animation:logoSparkle 5s ease-in-out infinite}
@keyframes logoSparkle{0%,100%{transform:scale(1) rotate(0deg)}50%{transform:scale(1.12) rotate(18deg)}}
.logo span{font-weight:600;font-size:17px;letter-spacing:.01em;font-family:Unbounded,Manrope,sans-serif}
.logo span b{background:linear-gradient(92deg,#c4b5fd,#67e8f9);-webkit-background-clip:text;background-clip:text;color:transparent;font-weight:800}
.top-link{font-size:12.5px;color:var(--mut);font-weight:600;white-space:nowrap}
.top-link:hover{color:var(--tx)}
.card{position:relative;background:linear-gradient(180deg,rgba(23,23,38,.96),rgba(12,12,22,.98));border:1px solid var(--line);border-radius:26px;padding:34px 34px 28px;box-shadow:0 36px 90px -30px rgba(0,0,0,.85);overflow:hidden}
.card::before{content:"";position:absolute;inset:0 0 auto;height:3px;background:linear-gradient(92deg,var(--v),var(--c));opacity:.95}
.badge{display:inline-flex;align-items:center;gap:7px;padding:6px 12px;border-radius:999px;border:1px solid rgba(139,92,246,.35);background:rgba(139,92,246,.12);color:#c4b5fd;font-size:10.5px;font-weight:800;letter-spacing:.16em;text-transform:uppercase;margin-bottom:18px}
.badge i{width:6px;height:6px;border-radius:50%;background:var(--ok);box-shadow:0 0 10px var(--ok);font-style:normal}
h1{font-family:Unbounded,Manrope,sans-serif;font-size:clamp(25px,4.4vw,36px);line-height:1.14;font-weight:700;letter-spacing:-.02em;margin-bottom:10px}
h1 em{font-style:normal;background:linear-gradient(92deg,#c4b5fd,#67e8f9);-webkit-background-clip:text;background-clip:text;color:transparent}
.lead{color:var(--mut);font-size:15px;max-width:560px;margin-bottom:24px}
.lead b{color:#e7e7f5;font-weight:700}
.alert{display:flex;gap:11px;padding:13px 15px;border-radius:14px;font-size:13.5px;line-height:1.55;margin:0 0 20px;border:1px solid}
.alert.err{border-color:rgba(251,113,133,.35);background:rgba(251,113,133,.1);color:#fecdd3}
.alert.ok{border-color:rgba(52,211,153,.32);background:rgba(52,211,153,.09);color:#bbf7d0}
.alert svg{flex:none;width:18px;height:18px;margin-top:2px}
.key-form label{display:block;font-size:12px;font-weight:800;letter-spacing:.1em;text-transform:uppercase;color:var(--mut);margin-bottom:8px}
.key-row{display:flex;gap:10px}
.key-input{flex:1;min-width:0;height:54px;padding:0 16px;border-radius:14px;border:1px solid rgba(255,255,255,.13);background:var(--panel2);color:var(--tx);font:600 16px/1 ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;letter-spacing:.08em;outline:none;transition:border-color .2s,box-shadow .2s}
.key-input::placeholder{color:#5f5f7a;letter-spacing:.03em;font-weight:500}
.key-input:focus{border-color:rgba(139,92,246,.7);box-shadow:0 0 0 4px rgba(139,92,246,.14)}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:9px;height:54px;padding:0 24px;border:0;border-radius:14px;background:linear-gradient(92deg,var(--v),var(--c));color:#fff;font:800 14.5px/1 Manrope,system-ui,sans-serif;cursor:pointer;white-space:nowrap;transition:filter .2s,transform .2s;box-shadow:0 16px 34px -14px rgba(139,92,246,.7)}
.btn:hover{filter:brightness(1.1);transform:translateY(-1px)}
.btn:active{transform:none}
.btn svg{width:18px;height:18px}
.hint{margin-top:10px;font-size:12.5px;color:#777792}
.accepted{display:flex;gap:15px;align-items:flex-start;padding:17px 18px;border-radius:16px;border:1px solid rgba(52,211,153,.3);background:linear-gradient(100deg,rgba(52,211,153,.1),rgba(34,211,238,.05));margin-bottom:20px}
.accepted-ico{flex:none;width:42px;height:42px;border-radius:12px;display:grid;place-items:center;background:rgba(52,211,153,.15);color:var(--ok)}
.accepted-ico svg{width:22px;height:22px}
.accepted-ico svg path{stroke-dasharray:24;stroke-dashoffset:24;animation:okDraw .55s ease .25s forwards}
@keyframes okDraw{to{stroke-dashoffset:0}}
.accepted b{display:block;font-size:14.5px;margin-bottom:2px}
.accepted>div span{display:block;font-size:12.5px;color:var(--mut)}
.site-line{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;padding:15px 0 19px;margin-bottom:2px;border-top:1px dashed rgba(255,255,255,.1)}
.site-line b{font-size:16px}
.site-line small{display:block;color:var(--mut);font-size:12px;margin-top:3px}
.size-pill{font:700 12px/1 ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;color:#c4b5fd;background:rgba(139,92,246,.14);border:1px solid rgba(139,92,246,.3);padding:8px 11px;border-radius:9px}
.dl-form .btn{width:100%;height:56px;font-size:15px}
.dl-note{display:flex;align-items:flex-start;gap:8px;margin-top:11px;font-size:12px;color:#8b8ba5;line-height:1.5}
.dl-note svg{flex:none;width:15px;height:15px;margin-top:2px;color:#a78bfa}
.features{display:grid;grid-template-columns:1fr 1fr;gap:9px 16px;margin-top:24px;padding-top:20px;border-top:1px solid rgba(255,255,255,.08);list-style:none}
.features li{display:flex;gap:8px;font-size:12.5px;color:var(--mut)}
.features svg{flex:none;width:15px;height:15px;margin-top:3px;color:var(--ok)}
.steps{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-top:24px;padding-top:20px;border-top:1px solid rgba(255,255,255,.08)}
.step{padding:13px 13px 12px;border-radius:13px;background:rgba(255,255,255,.035);border:1px solid rgba(255,255,255,.07)}
.step b{display:block;font:800 10px/1 ui-monospace,monospace;color:#a78bfa;margin-bottom:6px}
.step span{display:block;font-size:11.5px;line-height:1.45;color:var(--mut)}
.foot{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;padding:20px 0 0;margin-top:26px;font-size:12px;color:#6f6f8a}
.foot-links{display:flex;flex-wrap:wrap;gap:14px}
.foot-links a:hover{color:#c4b5fd}
@media (max-width:640px){.wrap{padding:22px 0 18px}.card{padding:25px 20px 22px;border-radius:21px}.key-row{flex-direction:column}.key-row .btn{width:100%}.features{grid-template-columns:1fr}.steps{grid-template-columns:1fr}.top-link{display:none}.foot{flex-direction:column;align-items:flex-start}}
</style>
</head>
<body>
<div class="wrap">
    <div class="top">
        <a class="logo" href="<?= e($siteUrl) ?>/" aria-label="<?= e($brand) ?>">
            <svg viewBox="0 0 32 32" aria-hidden="true">
                <defs><linearGradient id="lg" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#8b5cf6"/><stop offset="1" stop-color="#22d3ee"/></linearGradient></defs>
                <path fill="url(#lg)" d="M16 2c1.2 6.8 3.4 9.6 10.6 11.4v5.2C19.4 20.4 17.2 23.2 16 30c-1.2-6.8-3.4-9.6-10.6-11.4v-5.2C12.6 11.6 14.8 8.8 16 2z"/>
            </svg>
            <span class="logo-text">aura<b>•sites</b></span>
        </a>
        <a class="top-link" href="<?= e($siteUrl) ?>/demos">Каталог готовых сайтов ↗</a>
    </div>

    <main class="card">
        <span class="badge"><i></i> <?= $accepted ? 'ключ принят' : 'получение сайта' ?></span>
        <h1><?= $accepted ? 'Спасибо за покупку!' : 'Спасибо за покупку' ?><br><em>Удачи в бизнесе ✦</em></h1>
        <p class="lead"><?= $accepted ? 'Остался один шаг — скачайте архив с исходниками. Он ваш навсегда: без подписок, скрытых платежей и ограничений.' : 'Введите одноразовый ключ, который вы получили в чате или от менеджера. После этого откроется архив с полностью готовым сайтом.' ?></p>

        <?php if ($error !== ''): ?>
        <div class="alert err">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7.5v5.2M12 16.4v.2"/></svg>
            <span><?= e($error) ?></span>
        </div>
        <?php endif; ?>

        <?php if ($accepted): ?>
            <div class="accepted">
                <span class="accepted-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg></span>
                <div><b>Ключ действителен<?= $usesLeft > 1 ? ' · осталось скачиваний: ' . $usesLeft : '' ?></b><span>Этот ключ привязан к сайту «<?= e($title) ?>».</span></div>
            </div>
            <div class="site-line">
                <div><b><?= e($title) ?></b><small>Исходники: HTML + CSS + JS раздельно · изображения · шрифты</small></div>
                <?php if ($zipSize !== ''): ?><span class="size-pill">ZIP · <?= e($zipSize) ?></span><?php endif; ?>
            </div>
            <form class="dl-form" method="post" action="/dist/<?= e((string)$row['slug']) ?>-<?= e((string)$row['key_code']) ?>">
                <input type="hidden" name="action" value="download">
                <input type="hidden" name="slug" value="<?= e((string)$row['slug']) ?>">
                <input type="hidden" name="key" value="<?= e((string)$row['key_code']) ?>">
                <button class="btn" type="submit">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M4 19h16"/></svg>
                    Скачать архив с сайтом
                </button>
            </form>
            <p class="dl-note"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5.5M12 7.5v.2"/></svg> Ключ одноразовый: после начала скачивания он погаснет. Если загрузка прервётся — напишите нам, выдадим новый.</p>
        <?php else: ?>
            <form class="key-form" method="post" action="/dist/<?= $slug !== '' ? e($slug) : '' ?>">
                <label for="key">Одноразовый ключ</label>
                <div class="key-row">
                    <input class="key-input" id="key" type="text" name="key"<?= $keyParam ?> placeholder="например, k7m3p9q2x4tz" autocomplete="off" autocapitalize="off" spellcheck="false" required>
                    <button class="btn" type="submit">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m13 6 6 6-6 6"/></svg>
                        Проверить ключ
                    </button>
                </div>
                <p class="hint">Ключ выглядит как 12 латинских букв и цифр. Регистр не важен.</p>
            </form>
        <?php endif; ?>

        <ul class="features">
            <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg> HTML, CSS и JS раздельно</li>
            <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg> Все изображения и шрифты внутри</li>
            <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg> Адаптив под телефоны</li>
            <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg> Файлы ваши навсегда</li>
        </ul>

        <div class="steps">
            <div class="step"><b>01</b><span>Распакуйте архив на компьютере</span></div>
            <div class="step"><b>02</b><span>Загрузите файлы в public_html</span></div>
            <div class="step"><b>03</b><span>Откройте домен — сайт работает</span></div>
        </div>
    </main>

    <footer class="foot">
        <span>© <?= date('Y') ?> <?= e($brand) ?> · готовые сайты и разработка под ключ</span>
        <span class="foot-links">
            <?php if ($tg !== ''): ?><a href="<?= e($tg) ?>" target="_blank" rel="noopener">Telegram</a><?php endif; ?>
            <?php if ($vk !== ''): ?><a href="<?= e($vk) ?>" target="_blank" rel="noopener">ВКонтакте</a><?php endif; ?>
            <?php if ($supportMail !== ''): ?><a href="mailto:<?= e($supportMail) ?>"><?= e($supportMail) ?></a><?php endif; ?>
        </span>
    </footer>
</div>
</body>
</html>
