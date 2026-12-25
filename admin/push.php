<?php
declare(strict_types=1);
/**
 * Админка → Уведомления на телефон (PWA + Web Push).
 * Бесплатная альтернатива мобильному приложению: уведомления приходят
 * на iPhone (iOS 16.4+, сайт добавлен на экран «Домой») и Android/ПК.
 */
require_once __DIR__ . '/partials.php';
require_once dirname(__DIR__) . '/lib/push.php';

require_admin();
push_schema();

/* =====================================================================
   ДЕЙСТВИЯ
   ===================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'test') {
        $type = (string)($_POST['type'] ?? 'test');
        if (!in_array($type, ['test', 'buy', 'hot', 'lead', 'msg', 'vk', 'warn'], true)) $type = 'test';
        [$tTitle, $tBody] = push_test_sample($type);
        $r = push_send($tTitle, $tBody, '/admin/push', 'aura-test-' . $type, $type);
        if ($r['sent'] > 0) {
            flash('Тестовое уведомление отправлено на устройств: ' . (int)$r['sent']
                . ($r['failed'] > 0 ? ' (ошибок: ' . (int)$r['failed'] . ')' : '') . ' ✦');
        } elseif ($r['failed'] > 0) {
            flash('Не доставлено: ' . implode('; ', array_slice($r['errors'], 0, 3)), 'err');
        } else {
            flash('Нет подписанных устройств — сначала включите уведомления на телефоне/компьютере.', 'err');
        }
        redirect('/admin/push');
    }

    if ($action === 'delete') {
        push_sub_delete((int)($_POST['id'] ?? 0));
        flash('Устройство удалено из списка ✦');
        redirect('/admin/push');
    }

    if ($action === 'clear') {
        foreach (push_subs() as $s) {
            push_sub_delete((int)$s['id']);
        }
        flash('Все подписки удалены.');
        redirect('/admin/push');
    }

    redirect('/admin/push');
}

$subs  = push_subs();
$diag  = push_diag();
$vapid = push_public_key();
$site  = rtrim((string)(cfg()['site_url'] ?? ''), '/');

admin_header('Уведомления на телефон', 'push');
?>

<style>
.pu-grid{display:grid;grid-template-columns:1.15fr .85fr;gap:18px;align-items:start}
@media (max-width:900px){.pu-grid{grid-template-columns:1fr}}
.pu-steps{margin:0;padding-left:20px;font-size:13.5px;line-height:1.75;color:var(--mut)}
.pu-steps b{color:var(--tx)}
.pu-steps code,.pu-code{font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:12px;background:rgba(255,255,255,.06);padding:2px 6px;border-radius:6px;color:var(--tx)}
.pu-diag{display:flex;flex-direction:column;gap:8px;margin:0 0 14px}
.pu-diag-row{display:flex;align-items:center;gap:10px;font-size:13px}
.pu-dot{flex:none;width:9px;height:9px;border-radius:50%;background:#fb7185;box-shadow:0 0 0 3px rgba(251,113,133,.18)}
.pu-dot.ok{background:#34d399;box-shadow:0 0 0 3px rgba(52,211,153,.18)}
.pu-diag-row b{font-weight:700;color:var(--tx)}
.pu-diag-row i{font-style:normal;color:var(--mut);font-size:12px}
.pu-dev-state{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:12px}
.pu-state{font-size:13.5px;font-weight:700;color:var(--tx)}
.pu-btns{display:flex;gap:9px;flex-wrap:wrap}
.pu-out{margin-top:12px;padding:10px 12px;border-radius:11px;font-size:13px;line-height:1.5}
.pu-out.ok{background:rgba(52,211,153,.1);border:1px solid rgba(52,211,153,.3);color:#6ee7b7}
.pu-out.err{background:rgba(251,113,133,.1);border:1px solid rgba(251,113,133,.3);color:#fda4af}
.pu-note{padding:10px 12px;border-radius:11px;background:rgba(139,92,246,.1);border:1px dashed rgba(139,92,246,.35);font-size:13px;line-height:1.55;color:var(--tx);margin-bottom:12px}
.pu-note[hidden]{display:none}
.pu-tbl-wrap{overflow-x:auto}
.pu-tbl{width:100%;border-collapse:collapse;min-width:520px}
.pu-tbl th{text-align:left;font-size:11px;letter-spacing:.07em;text-transform:uppercase;color:var(--mut);padding:8px 10px;border-bottom:1px solid var(--line)}
.pu-tbl td{padding:10px;border-bottom:1px solid var(--line);font-size:13px;vertical-align:top}
.pu-tbl td small{display:block;color:var(--mut);font-size:11.5px;margin-top:2px;word-break:break-word}
.pu-ok{color:#34d399}.pu-err{color:#fb7185}.pu-mut{color:var(--mut)}
</style>

<div class="pu-grid">
    <div>
        <div class="panel">
            <div class="panel-head">
                <h3>Push-уведомления на телефон</h3>
                <span class="muted">бесплатно · без App Store · через PWA</span>
            </div>

            <div class="pu-note" id="pushIosHint" hidden>
                <b>Вы на iPhone в Safari.</b> Чтобы включить уведомления, добавьте эту страницу на экран «Домой»:
                <b>Поделиться</b> (квадрат со стрелкой) → <b>На экран «Домой»</b> → откройте появившуюся иконку
                и нажмите кнопку ниже. Нужна iOS 16.4 или новее.
            </div>

            <div class="pu-dev-state">
                <span class="pu-state" id="pushState">Проверяю…</span>
            </div>
            <div class="pu-btns">
                <button type="button" class="btn btn-primary" id="pushEnable" hidden>Включить уведомления на этом устройстве</button>
                <button type="button" class="btn btn-ghost" id="pushDisable" hidden>Выключить на этом устройстве</button>
                <button type="button" class="btn btn-ghost" id="pushTest">Проверить (тестовое)</button>
                <select id="pushTestType" style="max-width:240px;background:#0c0c15;color:var(--tx);border:1px solid var(--line);border-radius:12px;padding:10px 12px;font:inherit;font-size:13px" aria-label="Тип тестового уведомления">
                    <option value="test">✦ Проверка связи</option>
                    <option value="buy">🔥 Клиент готов купить</option>
                    <option value="hot">⚡ Горячий лид (ИИ)</option>
                    <option value="lead">🔔 Новая заявка</option>
                    <option value="msg">💬 Сообщение чата</option>
                    <option value="vk">🤖 VK-бот</option>
                    <option value="warn">⚠️ Ошибка / сбой</option>
                </select>
            </div>
            <div class="pu-out" id="pushOut" hidden></div>

            <p class="hint" style="margin-top:14px">
                Уведомления приходят сюда же, куда и в Telegram: новые заявки, сообщения онлайн-чата,
                «клиент готов заказать» из чата и VK-бота. У каждого события свой значок:
                🔥 готов купить · ⚡ горячий лид · 🔔 заявка · 💬 сообщение · 🤖 VK-бот · ⚠️ сбой.
                На iPhone значок-эмодзи виден перед заголовком; на Android/ПК ещё и цветная иконка события.
                На iPhone — только если страница добавлена на экран «Домой» и iOS 16.4+.
                На Android — в Chrome, на компьютере — в Chrome/Edge/Firefox.
            </p>
        </div>

        <div class="panel" style="margin-top:18px">
            <div class="panel-head">
                <h3>Подключённые устройства</h3>
                <span class="muted"><?= count($subs) ?> шт.</span>
            </div>

            <?php if (!$subs): ?>
                <p class="hint" style="margin:0">Пока ни одного устройства. Включите уведомления на телефоне — оно появится здесь.</p>
            <?php else: ?>
                <div class="pu-tbl-wrap">
                    <table class="pu-tbl">
                        <thead>
                            <tr><th>Устройство</th><th>Добавлено</th><th>Доставлено</th><th></th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($subs as $s):
                            $id = (int)$s['id'];
                            $lastOk = (string)($s['last_ok_at'] ?? '');
                            $lastErr = (string)($s['last_err'] ?? '');
                            ?>
                            <tr>
                                <td>
                                    <b><?= e((string)$s['label'] ?: 'Устройство') ?></b>
                                    <small><?= e(mb_substr((string)$s['ua'], 0, 110)) ?></small>
                                </td>
                                <td class="pu-mut"><?= e(ru_date((string)$s['created_at'], true)) ?></td>
                                <td>
                                    <?php if ($lastOk !== ''): ?>
                                        <span class="pu-ok"><?= e(ru_date($lastOk, true)) ?></span>
                                    <?php else: ?>
                                        <span class="pu-mut">ещё не было</span>
                                    <?php endif; ?>
                                    <?php if ($lastErr !== ''): ?>
                                        <small class="pu-err"><?= e($lastErr) ?></small>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align:right">
                                    <form method="post" data-confirm="Удалить это устройство из уведомлений?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= $id ?>">
                                        <button type="submit" class="btn btn-ghost btn-sm">Удалить</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <form method="post" style="margin-top:14px" data-confirm="Удалить все устройства? Уведомления на них перестанут приходить.">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="clear">
                    <button type="submit" class="btn btn-ghost btn-sm">Удалить все устройства</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <div>
        <div class="panel">
            <div class="panel-head"><h3>Как включить на iPhone</h3></div>
            <ol class="pu-steps">
                <li>Откройте <b>эту страницу</b> в <b>Safari</b> на iPhone (нужна iOS 16.4+).</li>
                <li>Нажмите <b>Поделиться</b> → <b>На экран «Домой»</b> → <b>Добавить</b>.</li>
                <li>Откройте появившуюся иконку на рабочем столе (это и есть приложение).</li>
                <li>Войдите в админку, если попросит, и нажмите <b>«Включить уведомления на этом устройстве»</b>.</li>
                <li>Разрешите уведомления и нажмите <b>«Проверить (тестовое)»</b>.</li>
            </ol>
            <p class="hint" style="margin-top:12px">
                Те же шаги на Android: Chrome → меню ⋮ → «Установить приложение» / «Добавить на главный экран».
                На компьютере — просто включите на этой странице.
            </p>
        </div>

        <div class="panel" style="margin-top:18px">
            <div class="panel-head"><h3>Проверка сервера</h3></div>
            <div class="pu-diag">
                <?php foreach ($diag as $d): ?>
                    <div class="pu-diag-row">
                        <span class="pu-dot<?= $d['ok'] ? ' ok' : '' ?>"></span>
                        <b><?= e($d['label']) ?></b>
                        <i>— <?= e($d['note']) ?></i>
                    </div>
                <?php endforeach; ?>
            </div>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="test">
                <input type="hidden" name="type" value="test">
                <button type="submit" class="btn btn-ghost btn-sm">Отправить тестовое со страницы</button>
            </form>
            <p class="hint" style="margin-top:10px">
                Если «cURL с HTTP/2» недоступен, на iPhone (Apple Push) уведомления не дойдут —
                это особенность хостинга, напишите в поддержку.
            </p>
        </div>
    </div>
</div>

<script>
(function () {
  'use strict';

  var VAPID  = <?= json_encode($vapid, JSON_UNESCAPED_UNICODE) ?>;
  var CSRF   = <?= json_encode(csrf_token()) ?>;
  var btnOn  = document.getElementById('pushEnable');
  var btnOff = document.getElementById('pushDisable');
  var btnTest = document.getElementById('pushTest');
  var st     = document.getElementById('pushState');
  var out    = document.getElementById('pushOut');
  var hint   = document.getElementById('pushIosHint');

  function setState(t) { if (st) st.textContent = t; }
  function msg(t, isErr) {
    if (!out) return;
    out.hidden = false;
    out.className = 'pu-out ' + (isErr ? 'err' : 'ok');
    out.textContent = t;
  }

  function supported() {
    return ('serviceWorker' in navigator) && ('PushManager' in window) && ('Notification' in window);
  }

  function urlB64ToUint8Array(s) {
    var pad = '===='.slice(0, (4 - s.length % 4) % 4);
    var b64 = (s + pad).replace(/-/g, '+').replace(/_/g, '/');
    var raw = atob(b64);
    var arr = new Uint8Array(raw.length);
    for (var i = 0; i < raw.length; i++) arr[i] = raw.charCodeAt(i);
    return arr;
  }

  function bufToB64(buf) {
    if (!buf) return '';
    var b = new Uint8Array(buf), s = '';
    for (var i = 0; i < b.length; i++) s += String.fromCharCode(b[i]);
    return btoa(s);
  }

  function post(data, csrf) {
    var p = new URLSearchParams();
    p.set('csrf', csrf || CSRF);
    Object.keys(data).forEach(function (k) { p.set(k, data[k]); });
    return fetch('/admin/push-api.php', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
      body: p.toString()
    }).then(function (r) { return r.json(); });
  }

  function getReg() {
    if (!('serviceWorker' in navigator)) return Promise.resolve(null);
    return navigator.serviceWorker.getRegistration('/').catch(function () { return null; });
  }

  function refresh() {
    if (!supported()) {
      setState('Этот браузер не поддерживает push-уведомления');
      if (btnOn) btnOn.hidden = true;
      if (btnOff) btnOff.hidden = true;
      return;
    }
    getReg().then(function (reg) {
      if (!reg) {
        setState('Уведомления на этом устройстве выключены');
        btnOn.hidden = false; btnOff.hidden = true;
        return;
      }
      return reg.pushManager.getSubscription().then(function (sub) {
        if (sub) {
          setState('Уведомления на этом устройстве включены ✓');
          btnOn.hidden = true; btnOff.hidden = false;
        } else {
          setState('Уведомления на этом устройстве выключены');
          btnOn.hidden = false; btnOff.hidden = true;
        }
      });
    }).catch(function () {
      setState('Не удалось проверить состояние');
      btnOn.hidden = false; btnOff.hidden = true;
    });
  }

  function askPerm() {
    return new Promise(function (resolve) {
      try {
        var r = Notification.requestPermission(function (p) { resolve(p); });
        if (r && typeof r.then === 'function') r.then(resolve);
      } catch (e) {
        resolve('denied');
      }
    });
  }

  function enable() {
    if (!supported()) {
      msg('Браузер не поддерживает push. На iPhone нужна iOS 16.4+ и сайт, добавленный на экран «Домой».', true);
      return;
    }
    if (Notification.permission === 'denied') {
      msg('Уведомления запрещены в настройках браузера/системы — разрешите их для сайта и попробуйте снова.', true);
      return;
    }
    btnOn.disabled = true;
    setState('Запрашиваю разрешение…');

    navigator.serviceWorker.register('/sw.js', { scope: '/' })
      .then(function () { return navigator.serviceWorker.ready; })
      .then(function (reg) {
        return Promise.resolve(Notification.permission === 'granted' ? 'granted' : askPerm()).then(function (perm) {
          if (perm !== 'granted') throw new Error('Вы не разрешили уведомления.');
          return reg.pushManager.getSubscription().then(function (sub) {
            if (sub) return sub;
            return reg.pushManager.subscribe({
              userVisibleOnly: true,
              applicationServerKey: urlB64ToUint8Array(VAPID)
            });
          });
        });
      })
      .then(function (sub) {
        var j = {};
        try { j = sub.toJSON ? sub.toJSON() : {}; } catch (e) { j = {}; }
        var keys = j.keys || {};
        var p256 = keys.p256dh || bufToB64(sub.getKey && sub.getKey('p256dh'));
        var auth = keys.auth || bufToB64(sub.getKey && sub.getKey('auth'));
        return post({ a: 'subscribe', endpoint: sub.endpoint, p256dh: p256, auth: auth, label: '' });
      })
      .then(function (r) {
        btnOn.disabled = false;
        if (!r || !r.ok) throw new Error((r && r.error) ? r.error : 'Сервер не принял подписку.');
        msg('Готово! Уведомления включены. Нажмите «Проверить (тестовое)», чтобы получить тестовое сообщение.', false);
        refresh();
      })
      .catch(function (e) {
        btnOn.disabled = false;
        msg((e && e.message) ? e.message : 'Не получилось включить уведомления.', true);
        refresh();
      });
  }

  function disable() {
    btnOff.disabled = true;
    getReg().then(function (reg) {
      if (!reg) return null;
      return reg.pushManager.getSubscription().then(function (sub) {
        if (!sub) return null;
        var ep = sub.endpoint;
        return sub.unsubscribe().then(function () {
          return post({ a: 'unsubscribe', endpoint: ep });
        });
      });
    }).then(function () {
      btnOff.disabled = false;
      msg('Уведомления на этом устройстве выключены.', false);
      refresh();
    }).catch(function (e) {
      btnOff.disabled = false;
      msg('Не удалось выключить: ' + ((e && e.message) ? e.message : e), true);
    });
  }

  function test() {
    btnTest.disabled = true;
    var sel = document.getElementById('pushTestType');
    post({ a: 'test', type: sel ? sel.value : 'test' }).then(function (r) {
      btnTest.disabled = false;
      if (!r || !r.ok) { msg((r && r.error) ? r.error : 'Ошибка проверки.', true); return; }
      if (r.sent > 0) {
        msg('Тестовое отправлено на устройств: ' + r.sent + (r.failed > 0 ? ' (ошибок: ' + r.failed + ')' : ''), false);
      } else if (r.failed > 0) {
        msg('Не доставлено: ' + ((r.errors || []).join('; ') || 'неизвестная ошибка'), true);
      } else {
        msg('Нет подписанных устройств — сначала включите уведомления.', true);
      }
    }).catch(function () {
      btnTest.disabled = false;
      msg('Нет связи с сервером.', true);
    });
  }

  if (btnOn) btnOn.addEventListener('click', enable);
  if (btnOff) btnOff.addEventListener('click', disable);
  if (btnTest) btnTest.addEventListener('click', test);

  /* Подсказка для iPhone: нужно добавить страницу на экран «Домой» */
  try {
    var ios = /iPad|iPhone|iPod/.test(navigator.userAgent);
    var standalone = window.navigator.standalone === true
      || (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches);
    if (ios && !standalone && hint) hint.hidden = false;
  } catch (e) { /* ignore */ }

  refresh();
})();
</script>

<?php admin_footer(); ?>