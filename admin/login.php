<?php
declare(strict_types=1);
require_once __DIR__ . '/partials.php';

if (is_admin()) redirect('/admin/');

$error = '';
$locked = login_locked_seconds();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $locked = login_locked_seconds();
    if ($locked > 0) {
        $error = 'Слишком много попыток. Подождите ' . (int)ceil($locked / 60) . ' мин.';
    } else {
        $pass = (string)($_POST['password'] ?? '');
        $hash = setting('admin_password_hash', '');
        if ($hash && password_verify($pass, $hash)) {
            login_reset_fails();
            session_regenerate_id(true);
            $_SESSION['admin'] = true;
            redirect('/admin/');
        }
        login_register_fail();
        $locked = login_locked_seconds();
        $error = $locked > 0
            ? 'Слишком много попыток. Вход заблокирован на 15 минут.'
            : 'Неверный пароль.';
    }
}
$ny = ny_enabled();
?><!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Вход — админка aura•sites</title>
<meta name="robots" content="noindex,nofollow">
<?= icons_head() ?>
<?= font_preload() ?>
<link rel="stylesheet" href="/assets/fonts/fonts.css">
<?php if ($ny): ?><link rel="stylesheet" href="/assets/css/ny.min.css?v=<?= @filemtime(dirname(__DIR__) . '/assets/css/ny.min.css') ?: 1 ?>"><?php endif; ?>
<style>
:root{--bg:#08080f;--panel:#12121e;--line:rgba(255,255,255,.09);--tx:#f2f2f8;--mut:#9a9ab0;--v:#8b5cf6;--c:#22d3ee}
*{box-sizing:border-box;margin:0}
body{background:var(--bg);color:var(--tx);font:16px/1.6 Manrope,system-ui,sans-serif;min-height:100vh;display:grid;place-items:center;padding:24px;
background-image:radial-gradient(560px 400px at 18% 0%,rgba(139,92,246,.16),transparent 60%),radial-gradient(560px 400px at 85% 100%,rgba(34,211,238,.1),transparent 60%)}
.card{width:min(420px,100%);background:var(--panel);border:1px solid var(--line);border-radius:22px;padding:38px;text-align:center;
box-shadow:0 40px 100px -40px rgba(0,0,0,.8)}
.mark{font-size:30px;background:linear-gradient(90deg,var(--v),var(--c));-webkit-background-clip:text;background-clip:text;color:transparent;display:inline-block;animation:spin 7s linear infinite}
@keyframes spin{50%{transform:rotate(180deg) scale(1.15)}100%{transform:rotate(360deg)}}
h1{font-family:Unbounded,Manrope,sans-serif;font-size:20px;font-weight:600;margin:10px 0 4px}
h1 b{background:linear-gradient(90deg,var(--v),var(--c));-webkit-background-clip:text;background-clip:text;color:transparent}
.sub{color:var(--mut);font-size:13.5px;margin-bottom:24px}
input[type=password]{width:100%;background:#0c0c15;border:1px solid var(--line);border-radius:14px;color:var(--tx);padding:14px 16px;font:inherit;text-align:center;letter-spacing:.2em}
input:focus{outline:2px solid rgba(139,92,246,.55);border-color:transparent}
button{margin-top:14px;width:100%;border:0;border-radius:14px;padding:14px;font:700 15px Manrope,sans-serif;color:#fff;cursor:pointer;
background:linear-gradient(92deg,var(--v),var(--c));box-shadow:0 12px 32px -12px rgba(139,92,246,.6);transition:filter .2s,transform .2s}
button:hover{filter:brightness(1.12);transform:translateY(-1px)}
.err{margin-bottom:16px;background:rgba(251,113,133,.1);border:1px solid rgba(251,113,133,.35);color:#fecaca;border-radius:12px;padding:11px 14px;font-size:13.5px}
.back{display:inline-block;margin-top:20px;color:var(--mut);font-size:13px;text-decoration:none}
.back:hover{color:var(--tx)}
.dev-entry{display:block;margin:0 0 14px;padding:12px 14px;border-radius:13px;border:1px solid rgba(139,92,246,.45);background:rgba(139,92,246,.09);color:var(--tx);font-size:13.5px;font-weight:700;text-decoration:none;transition:background .2s,transform .2s}
.dev-entry:hover{background:rgba(139,92,246,.18);transform:translateY(-1px)}
.hint-pass{color:var(--mut);font-size:12px;margin:14px 0 6px}
@media (max-width:480px){body{padding:16px}.card{padding:28px 20px;border-radius:18px}}
</style>
</head>
<body class="adm-login<?= $ny ? ' ny' : '' ?>">
<?php if ($ny): ?><script>try{if(localStorage.getItem('aura_ny')==='0')document.body.classList.remove('ny')}catch(e){}</script>
<div class="ny-garland" id="nyGarland" aria-hidden="true"></div>
<canvas class="ny-snow" id="nySnow" aria-hidden="true"></canvas>
<?php endif; ?>
<div class="card">
    <span class="mark">✦</span>
    <h1>aura<b>•sites</b></h1>
    <p class="sub">панель управления витриной</p>
    <a class="dev-entry" href="/login?next=/admin/">Войти через профиль — разработчик или сотрудник →</a>
    <?php if ($error): ?><div class="err"><?= e($error) ?></div><?php endif; ?>
    <p class="hint-pass">Резервный вход — по паролю админки:</p>
    <form method="post">
        <?= csrf_field() ?>
        <input type="password" name="password" placeholder="••••••••" required autofocus autocomplete="current-password" <?= $locked > 0 ? 'disabled' : '' ?>>
        <button type="submit" <?= $locked > 0 ? 'disabled style="opacity:.5;cursor:not-allowed"' : '' ?>>Войти</button>
    </form>
    <a class="back" href="/">← вернуться на сайт</a>
</div>
<?php if ($ny): ?>
<button class="ny-toggle" id="nyToggle" type="button" aria-pressed="true" title="Выключить новогоднее оформление">
    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true">
        <path d="M12 2v20M4 6l16 12M20 6L4 18M12 2l-2.5 2.5M12 2l2.5 2.5M12 22l-2.5-2.5M12 22l2.5-2.5M4 6l3.5.5M4 6l.5 3.5M20 18l-3.5-.5M20 18l-.5-3.5M20 6l-3.5.5M20 6l-.5 3.5M4 18l3.5-.5M4 18l.5-3.5"/>
        <line class="ny-slash" x1="3" y1="21" x2="21" y2="3"/>
    </svg>
    <span class="ny-toggle-label">Новый год</span>
</button>
<?php endif; ?>
<?php if ($ny): ?><script src="/assets/js/ny.min.js?v=<?= @filemtime(dirname(__DIR__) . '/assets/js/ny.min.js') ?: 1 ?>" defer></script><?php endif; ?>
</body>
</html>
