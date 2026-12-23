<?php
declare(strict_types=1);

/**
 * ============================================================
 *  aura•sites — страница выдачи материала клиенту
 * ============================================================
 *  Ссылка: /dist/<slug>-<key>
 *  Клиент видит «Спасибо за покупку!», вводит одноразовый код
 *  из чата и скачивает архив. Код гасится после первого скачивания.
 * ============================================================
 */

require_once __DIR__ . '/lib/helpers.php';
require_once __DIR__ . '/lib/materials.php';

admin_session();
mat_schema();

$slug  = trim((string)($_GET['slug'] ?? ''));
$key   = strtolower(trim((string)($_GET['key'] ?? '')));
$issue = ($slug !== '' && $key !== '') ? mat_issue_by_key($slug, $key) : null;

$error = '';
$lockSeconds = 0;

/* --- попытки ввода кода: не больше 5 за 5 минут --- */
$tryKey = 'mat_try_' . substr($key, 0, 16);
$tries  = isset($_SESSION[$tryKey]) && is_array($_SESSION[$tryKey]) ? $_SESSION[$tryKey] : ['n' => 0, 't' => 0];
if ((int)$tries['t'] > 0 && (time() - (int)$tries['t']) > 300) {
    $tries = ['n' => 0, 't' => 0];
}
if ((int)$tries['n'] >= 5) {
    $lockSeconds = max(1, 300 - (time() - (int)$tries['t']));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if ($lockSeconds > 0) {
        $error = 'Слишком много попыток. Подождите пару минут и попробуйте снова.';
    } elseif (!$issue) {
        $error = 'Ссылка недействительна.';
    } elseif ((string)$issue['status'] === 'used') {
        $error = 'Этот код уже использован. Если архив не скачался — напишите нам, выдадим новый код.';
    } else {
        $code = strtoupper((string)preg_replace('/[^A-Za-z0-9]/', '', (string)($_POST['code'] ?? '')));
        $need = strtoupper((string)preg_replace('/[^A-Za-z0-9]/', '', (string)$issue['code']));
        if ($code === '' || $need === '' || !hash_equals($need, $code)) {
            $tries['n'] = (int)$tries['n'] + 1;
            $tries['t'] = time();
            $_SESSION[$tryKey] = $tries;
            if ((int)$tries['n'] >= 5) {
                $error = 'Слишком много попыток. Подождите пару минут и попробуйте снова.';
                $lockSeconds = 300;
            } else {
                $error = 'Неверный код. Проверьте код из чата и попробуйте ещё раз.';
            }
        } else {
            $path = dirname(__DIR__) . '/data/materials/' . (string)$issue['mat_file'];
            if (!is_file($path)) {
                $error = 'Файл временно недоступен на сервере. Напишите нам — пришлём материал другим способом.';
            } else {
                mat_issue_consume($issue);
                mat_serve([
                    'file' => (string)$issue['mat_file'],
                    'slug' => (string)$issue['mat_slug'],
                ]);
            }
        }
    }
}

$title  = $issue ? (string)$issue['mat_title'] : 'Материал';
$size   = $issue ? mat_size((int)$issue['mat_size']) : '';
$used   = $issue && (string)$issue['status'] === 'used';
$brand  = (string)(cfg()['brand'] ?? 'aura•sites');

header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
?><!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Спасибо за покупку — <?= e($title) ?></title>
<meta name="robots" content="noindex,nofollow">
<link rel="icon" type="image/svg+xml" href="/assets/img/favicon.svg">
<style>
:root{--bg:#07070f;--panel:#12121e;--line:rgba(255,255,255,.1);--tx:#f2f2f8;--mut:#9a9ab0;--v:#8b5cf6;--c:#22d3ee}
*{box-sizing:border-box;margin:0;padding:0}
html,body{min-height:100%}
body{background:var(--bg);color:var(--tx);font:16px/1.7 Manrope,system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;-webkit-font-smoothing:antialiased;display:flex;align-items:center;justify-content:center;padding:28px 18px;overflow-x:hidden}
body::before{content:"";position:fixed;inset:0;z-index:-1;background-image:radial-gradient(620px 440px at 12% 0%,rgba(139,92,246,.2),transparent 62%),radial-gradient(620px 440px at 92% 100%,rgba(34,211,238,.14),transparent 62%)}
.wrap{width:min(560px,100%)}
.top{display:flex;align-items:center;justify-content:space-between;margin-bottom:22px}
.brand{font-size:15px;font-weight:800;letter-spacing:.01em;color:#fff;text-decoration:none;display:inline-flex;align-items:center;gap:8px}
.brand b{color:#22d3ee}
.brand i{font-style:normal;width:9px;height:9px;border-radius:50%;background:linear-gradient(135deg,#8b5cf6,#22d3ee);box-shadow:0 0 16px #8b5cf6;display:block}
.card{position:relative;padding:44px 38px 34px;border-radius:26px;background:rgba(18,18,30,.88);border:1px solid var(--line);border-top:3px solid #8b5cf6;box-shadow:0 40px 100px -40px rgba(0,0,0,.9)}
.check{width:60px;height:60px;margin:0 auto 18px;border-radius:18px;display:flex;align-items:center;justify-content:center;font-size:26px;color:#c4b5fd;background:linear-gradient(135deg,rgba(139,92,246,.25),rgba(34,211,238,.18));border:1px solid rgba(139,92,246,.4)}
h1{font-size:clamp(24px,4.4vw,32px);line-height:1.15;font-weight:800;text-align:center;letter-spacing:-.01em}
.lead{margin-top:10px;text-align:center;color:var(--mut);font-size:15px}
.lead b{color:#e8e8f7;font-weight:700}
.file{margin:24px 0 22px;padding:15px 17px;border-radius:16px;display:flex;gap:14px;align-items:center;background:rgba(255,255,255,.035);border:1px solid var(--line)}
.file .ico{flex:0 0 auto;width:40px;height:40px;border-radius:12px;display:flex;align-items:center;justify-content:center;background:rgba(34,211,238,.12);color:#22d3ee;font-size:18px}
.file b{display:block;font-size:14.5px;font-weight:700}
.file span{display:block;font-size:12.5px;color:var(--mut);margin-top:2px}
label{display:block;font-size:12px;font-weight:800;letter-spacing:.16em;text-transform:uppercase;color:#a6a6bd;margin-bottom:8px}
.code-row{display:flex;gap:10px}
input[name="code"]{flex:1;min-width:0;padding:14px 16px;border-radius:14px;background:#0b0b16;border:1px solid rgba(255,255,255,.14);color:#fff;font:600 17px/1.2 ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;letter-spacing:.14em;text-transform:uppercase;outline:none;transition:border-color .2s,box-shadow .2s}
input[name="code"]::placeholder{color:#4b4b63;letter-spacing:.14em}
input[name="code"]:focus{border-color:rgba(139,92,246,.7);box-shadow:0 0 0 4px rgba(139,92,246,.16)}
button[type="submit"]{flex:0 0 auto;padding:14px 24px;border:0;border-radius:14px;background:linear-gradient(92deg,#8b5cf6,#22d3ee);color:#fff;font:800 13.5px/1 Manrope,system-ui,sans-serif;letter-spacing:.04em;cursor:pointer;transition:filter .2s,transform .2s}
button[type="submit"]:hover{filter:brightness(1.12);transform:translateY(-1px)}
button[type="submit"]:active{transform:none}
.hint{margin-top:12px;font-size:12.5px;color:#7d7d95;text-align:center}
.err{margin-top:16px;padding:11px 14px;border-radius:12px;background:rgba(244,63,94,.1);border:1px solid rgba(244,63,94,.35);color:#fda4af;font-size:13px;text-align:center}
.done{margin-top:16px;padding:13px 16px;border-radius:14px;background:rgba(34,211,238,.08);border:1px solid rgba(34,211,238,.3);color:#a5f3fc;font-size:13.5px;text-align:center}
.foot{margin-top:20px;text-align:center;font-size:12px;color:#5f5f78}
.foot a{color:#a78bfa;text-decoration:none}
.foot a:hover{text-decoration:underline}
@media(max-width:520px){.card{padding:34px 22px 26px}.code-row{flex-direction:column}button[type="submit"]{width:100%;padding:15px}}
</style>
</head>
<body>
<div class="wrap">
  <div class="top">
    <a class="brand" href="/"><i></i>aura<b>•sites</b></a>
  </div>

  <section class="card">
    <div class="check" aria-hidden="true">✦</div>
    <h1>Спасибо за покупку!</h1>
    <p class="lead">Удачи в бизнесе, <b><?= e($title) ?></b></p>

    <?php if ($issue): ?>
      <div class="file">
        <span class="ico" aria-hidden="true">⬇</span>
        <div>
          <b><?= e($title) ?></b>
          <span>Архив с готовым сайтом · <?= e($size) ?></span>
        </div>
      </div>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
      <div class="err"><?= e($error) ?></div>
    <?php endif; ?>

    <?php if (!$issue): ?>
      <div class="done">Ссылка недействительна или устарела.<br>Если вы купили сайт — напишите нам, мы пришлём новую.</div>
    <?php elseif ($used): ?>
      <div class="done">Этот код уже использован — архив скачан.<br>Нужен повторный доступ? Напишите нам в чат.</div>
    <?php else: ?>
      <form method="post" autocomplete="off">
        <?= csrf_field() ?>
        <label for="code">Одноразовый код</label>
        <div class="code-row">
          <input id="code" name="code" maxlength="12" inputmode="text" autocomplete="one-time-code" placeholder="XXXX-XXXX" autofocus required>
          <button type="submit">Скачать</button>
        </div>
        <p class="hint">Код отправил вам менеджер в чате — введите его, чтобы скачать архив.</p>
      </form>
    <?php endif; ?>
  </section>

  <p class="foot">Материалы предоставляются в рамках заказа · <a href="/"><?= e($brand) ?></a></p>
</div>
</body>
</html>
