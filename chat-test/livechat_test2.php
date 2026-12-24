<?php
declare(strict_types=1);
/**
 * Админка → Онлайн-чат.
 * Диалоги с посетителями сайта: отвечает мастер (или ИИ, пока мастер молчит).
 */
require_once __DIR__ . '/partials.php';
require_once dirname(__DIR__) . '/lib/livechat.php';
require_admin();
if (!admin_can('livechat')) {
    flash('Раздел «Онлайн-чат» недоступен для вашей роли.', 'warn');
    redirect(admin_landing_url());
}
livechat_schema();

function lc_staff_name(): string
{
    try {
        $u = function_exists('acc_user') ? acc_user() : null;
        if ($u && trim((string)($u['name'] ?? '')) !== '') {
            return (string)$u['name'];
        }
    } catch (Throwable $e) { /* ignore */ }
    return 'Мастер';
}

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'reply') {
        $body = trim((string)($_POST['body'] ?? ''));
        $th   = livechat_thread_find($id);
        if (!$th) {
            flash('Диалог не найден.', 'err');
            redirect('/admin/livechat');
        }
        if ($body === '') {
            flash('Введите текст ответа.', 'err');
        } elseif (mb_strlen($body, 'UTF-8') > 4000) {
            flash('Ответ — до 4000 символов.', 'err');
        } else {
            livechat_add_message($id, 'staff', $body, lc_staff_name());
            livechat_mark_read_staff($id);
            livechat_mark_read_client($id);
        }
        redirect('/admin/livechat?id=' . $id);
    }

    if ($action === 'close' || $action === 'reopen') {
        livechat_thread_close($id, $action === 'close');
        flash($action === 'close' ? 'Диалог закрыт.' : 'Диалог снова открыт ✦');
        redirect('/admin/livechat?id=' . $id);
    }

    if ($action === 'ai_toggle') {
        $th = livechat_thread_find($id);
        if ($th) {
            livechat_set_ai($id, (int)$th['ai_on'] !== 1);
            flash((int)$th['ai_on'] !== 1 ? 'ИИ снова отвечает в этом диалоге ✦' : 'ИИ отключён в этом диалоге — отвечаете только вы.');
        }
        redirect('/admin/livechat?id=' . $id);
    }

    if ($action === 'delete') {
        livechat_thread_delete($id);
        flash('Диалог удалён.');
        redirect('/admin/livechat');
    }

    if ($action === 'settings') {
        set_setting('livechat_enabled', isset($_POST['livechat_enabled']) ? '1' : '0');
        set_setting('livechat_ai', isset($_POST['livechat_ai']) ? '1' : '0');
        set_setting('livechat_greet', trim((string)($_POST['livechat_greet'] ?? '')));
        $chips = trim(str_replace("\r", '', (string)($_POST['livechat_chips'] ?? '')));
        $lines = [];
        foreach (explode("\n", $chips) as $line) {
            $line = trim($line);
            if ($line !== '') {
                $lines[] = mb_substr($line, 0, 60);
            }
        }
        set_setting('livechat_chips', implode("\n", array_slice($lines, 0, 6)));
        flash('Настройки онлайн-чата сохранены ✦');
        redirect('/admin/livechat');
    }

    redirect('/admin/livechat');
}

$filter = (string)($_GET['f'] ?? 'all');
if (!in_array($filter, ['all', 'unread', 'open', 'closed'], true)) {
    $filter = 'all';
}

$threads = livechat_threads($filter, 150);
$thread  = $id > 0 ? livechat_thread_find($id) : null;
if ($thread) {
    livechat_mark_read_staff($id);
    livechat_mark_read_client($id);
}
$messages = $thread ? livechat_messages_recent((int)$thread['id'], 80) : [];
$lastId   = $thread ? livechat_last_message_id((int)$thread['id']) : 0;
$unread   = livechat_unread_messages_total();

$listHtml = livechat_admin_list_html($threads, (int)($thread['id'] ?? 0), $filter);

admin_header('Онлайн-чат', 'livechat');
?>

<style>
.lcadm{display:grid;grid-template-columns:320px minmax(0,1fr);gap:14px;height:calc(100vh - 210px);min-height:560px;margin-bottom:18px}
.lcadm-side,.lcadm-main{background:var(--panel);border:1px solid var(--line);border-radius:20px;display:flex;flex-direction:column;min-height:0;overflow:hidden}
.lcadm-bar{display:flex;align-items:center;gap:8px;padding:14px 16px;border-bottom:1px solid var(--line);flex:none}
.lcadm-bar h3{font-size:14.5px;font-weight:800;white-space:nowrap}
.lcadm-bar .muted{font-size:12px}
.lcadm-filters{display:flex;gap:6px;padding:10px 12px;flex-wrap:wrap;flex:none}
.lcadm-filters .fchip{font-size:12px;padding:5px 11px}
.lcadm-list{flex:1;min-height:0;overflow-y:auto;padding:2px 8px 12px}
.lcl-item{display:flex;align-items:center;gap:10px;padding:10px 10px;border-radius:14px;border:1px solid transparent;transition:background .18s,border-color .18s}
.lcl-item:hover{background:rgba(255,255,255,.04);border-color:var(--line)}
.lcl-item.is-active{background:linear-gradient(92deg,rgba(139,92,246,.24),rgba(34,211,238,.12));border-color:rgba(139,92,246,.4)}
.lcl-ava{flex:none;width:38px;height:38px;border-radius:12px;display:grid;place-items:center;font-size:13px;font-weight:800;color:#fff;background:linear-gradient(150deg,#a780ff,#7c3aed 55%,#22d3ee 140%)}
.lcl-txt{min-width:0;display:flex;flex-direction:column;gap:2px;flex:1}
.lcl-txt b{display:flex;align-items:baseline;gap:8px;font-size:13.5px;font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.lcl-txt b em{font-style:normal;font-weight:600;font-size:11px;color:var(--mut);flex:none}
.lcl-txt i{font-style:normal;font-size:12px;color:var(--mut);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.lcl-item.is-unread .lcl-txt i{color:var(--tx)}
.lcl-badge{flex:none;min-width:20px;height:20px;padding:0 6px;border-radius:999px;display:grid;place-items:center;font-size:11px;font-weight:800;color:#fff;background:linear-gradient(180deg,#fb7185,#e11d48)}
.lcl-empty{padding:26px 14px;font-size:13px;color:var(--mut);text-align:center;line-height:1.6}
.lcadm-head{display:flex;align-items:center;gap:12px;padding:12px 16px;border-bottom:1px solid var(--line);flex:none;flex-wrap:wrap}
.lcadm-head .who{min-width:0;flex:1}
.lcadm-head .who b{display:block;font-size:14.5px;font-weight:800;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.lcadm-head .who span{font-size:12px;color:var(--mut);display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.lcadm-head .who a{color:var(--c)}
.lcadm-acts{display:flex;gap:6px;flex-wrap:wrap}
.lcadm-acts form{margin:0}
.lcadm-acts .btn{padding:7px 11px;font-size:12px;border-radius:10px}
.lcadm-msgs{flex:1;min-height:0;overflow-y:auto;padding:16px 18px 6px;display:flex;flex-direction:column}
.lcm-msg{display:flex;margin-bottom:10px}
.lcm-msg--client{justify-content:flex-start}
.lcm-msg--team{justify-content:flex-end}
.lcm-bub{max-width:min(620px,88%);padding:11px 14px 7px;border-radius:16px;font-size:14px;line-height:1.55;overflow-wrap:anywhere}
.lcm-msg--client .lcm-bub{background:var(--panel2);border:1px solid var(--line);border-bottom-left-radius:6px}
.lcm-msg--team .lcm-bub{background:linear-gradient(140deg,#8b5cf6,#6d28d9 60%,#0891b2 130%);color:#fff;border-bottom-right-radius:6px}
.lcm-msg--ai .lcm-bub{background:linear-gradient(140deg,rgba(139,92,246,.32),rgba(34,211,238,.22));border:1px solid rgba(139,92,246,.45);color:var(--tx)}
.lcm-bub b{display:block;font-size:10.5px;font-weight:800;letter-spacing:.05em;text-transform:uppercase;opacity:.8;margin-bottom:3px}
.lcm-bub time{display:block;font-size:10.5px;opacity:.55;text-align:right;margin-top:5px}
.lcm-bub a{color:inherit;text-decoration:underline}
.lcm-sys{text-align:center;font-size:12px;color:var(--mut);padding:6px 0 10px}
.lcadm-typing{display:flex;align-items:center;gap:6px;padding:0 18px 8px;font-size:12px;color:var(--c);flex:none}
.lcadm-typing[hidden]{display:none}
.lcadm-typing i{width:5px;height:5px;border-radius:50%;background:var(--c);animation:lcadmA 1.1s infinite}
.lcadm-typing i:nth-child(2){animation-delay:.15s}
.lcadm-typing i:nth-child(3){animation-delay:.3s}
@keyframes lcadmA{0%,60%,100%{opacity:.3}30%{opacity:1}}
.lcadm-form{flex:none;display:flex;gap:10px;padding:12px 16px;border-top:1px solid var(--line);background:rgba(255,255,255,.02)}
.lcadm-form textarea{flex:1;min-height:46px;max-height:150px;padding:12px 14px;border-radius:14px;background:var(--bg);border:1px solid var(--line2);color:var(--tx);font:500 14px/1.5 Manrope,system-ui,sans-serif;resize:none;outline:none}
.lcadm-form textarea:focus{border-color:rgba(139,92,246,.7);box-shadow:0 0 0 3px rgba(139,92,246,.16)}
.lcadm-empty{flex:1;display:grid;place-items:center;padding:30px;text-align:center;color:var(--mut);font-size:13.5px;line-height:1.7}
.lcadm-empty b{display:block;font-size:15px;color:var(--tx);margin-bottom:6px}
.lcadm-cfg summary{cursor:pointer;font-weight:800;font-size:14px}
.lcadm-cfg .fld{margin-top:12px}
@media (max-width:900px){
  .lcadm{grid-template-columns:1fr;height:auto;min-height:0}
  .lcadm-side{max-height:280px}
  .lcadm-main{height:70vh;min-height:480px}
}
</style>

<div class="lcadm" id="lcAdm"
     data-id="<?= (int)($thread['id'] ?? 0) ?>"
     data-last="<?= (int)$lastId ?>"
     data-filter="<?= e($filter) ?>">

    <aside class="lcadm-side">
        <div class="lcadm-bar">
            <h3>Диалоги</h3>
            <span class="muted" id="lcAdmCount"><?= count($threads) ?></span>
        </div>
        <div class="lcadm-filters">
            <a class="fchip <?= $filter === 'all' ? 'active' : '' ?>" href="/admin/livechat?f=all">Все</a>
            <a class="fchip <?= $filter === 'unread' ? 'active' : '' ?>" href="/admin/livechat?f=unread">Непрочитанные</a>
            <a class="fchip <?= $filter === 'open' ? 'active' : '' ?>" href="/admin/livechat?f=open">Открытые</a>
            <a class="fchip <?= $filter === 'closed' ? 'active' : '' ?>" href="/admin/livechat?f=closed">Закрытые</a>
        </div>
        <div class="lcadm-list" id="lcAdmList"><?= $listHtml ?></div>
    </aside>

    <section class="lcadm-main">
        <?php if (!$thread): ?>
            <div class="lcadm-empty">
                <div>
                    <b>Выберите диалог слева</b>
                    Здесь появляются сообщения из онлайн-чата на сайте.<br>
                    Клиент пишет в кнопку «Онлайн-чат» в правом нижнем углу сайта —<br>
                    ИИ отвечает сам, а вы можете подключиться в любой момент.
                </div>
            </div>
        <?php else: ?>
            <div class="lcadm-head">
                <div class="who">
                    <b><?= e(livechat_thread_name($thread)) ?><?php if ((string)$thread['lead_at'] !== ''): ?> · 🔥 готов заказать<?php endif; ?></b>
                    <span>
                        <?php if ((string)$thread['contact'] !== ''): ?>Контакт: <b style="display:inline"><?= e((string)$thread['contact']) ?></b> · <?php endif; ?>
                        <?php if ((string)$thread['page'] !== ''): ?>Страница: <a href="<?= e((string)$thread['page']) ?>" target="_blank" rel="noopener"><?= e(mb_substr((string)$thread['page'], 0, 60)) ?></a> · <?php endif; ?>
                        начат <?= e((string)$thread['created_at']) ?>
                    </span>
                </div>
                <div class="lcadm-acts">
                    <form method="post" data-ajax-action="ai_toggle">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= (int)$thread['id'] ?>">
                        <input type="hidden" name="action" value="ai_toggle">
                        <button class="btn btn-ghost" type="submit"><?= (int)$thread['ai_on'] === 1 ? 'ИИ: вкл' : 'ИИ: выкл' ?></button>
                    </form>
                    <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= (int)$thread['id'] ?>">
                        <input type="hidden" name="action" value="<?= (string)$thread['status'] === 'closed' ? 'reopen' : 'close' ?>">
                        <button class="btn btn-ghost" type="submit"><?= (string)$thread['status'] === 'closed' ? 'Открыть' : 'Закрыть' ?></button>
                    </form>
                    <form method="post" data-confirm="Удалить диалог и все сообщения?">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= (int)$thread['id'] ?>">
                        <input type="hidden" name="action" value="delete">
                        <button class="btn btn-danger" type="submit">Удалить</button>
                    </form>
                </div>
            </div>

            <div class="lcadm-msgs" id="lcAdmMsgs"><?= livechat_admin_messages_html($messages) ?></div>
            <div class="lcadm-typing" id="lcAdmTyping"<?= (int)$thread['ai_pending'] === 1 ? '' : ' hidden' ?>>Аура печатает <i></i><i></i><i></i></div>

            <form class="lcadm-form" id="lcAdmForm" method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int)$thread['id'] ?>">
                <input type="hidden" name="action" value="reply">
                <textarea name="body" id="lcAdmInput" rows="1" placeholder="Ответ клиенту… (Enter — отправить, Shift+Enter — новая строка)" maxlength="4000"></textarea>
                <button class="btn btn-primary" type="submit" id="lcAdmSend">Отправить</button>
            </form>
        <?php endif; ?>
    </section>
</div>

<details class="panel lcadm-cfg">
    <summary>Настройки онлайн-чата</summary>
    <form method="post" style="margin-top:14px">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="settings">
        <label class="fld" style="display:flex;align-items:center;gap:8px">
            <input type="checkbox" name="livechat_enabled" value="1" <?= livechat_on() ? 'checked' : '' ?>>
            <span>Онлайн-чат включён на сайте (кнопка в правом нижнем углу на всех страницах)</span>
        </label>
        <label class="fld" style="display:flex;align-items:center;gap:8px">
            <input type="checkbox" name="livechat_ai" value="1" <?= livechat_ai_on() ? 'checked' : '' ?>>
            <span>ИИ отвечает автоматически, пока вы не ответили лично (GigaChat / YandexGPT из «Настройки → ИИ и VK-бот»)</span>
        </label>
        <label class="fld"><span>Приветствие в чате (пусто = стандартное)</span>
            <textarea name="livechat_greet" rows="3" placeholder="<?= e(livechat_greeting()) ?>"><?= e((string)setting('livechat_greet', '')) ?></textarea></label>
        <label class="fld"><span>Быстрые кнопки под сообщениями — по одной в строке (до 6)</span>
            <textarea name="livechat_chips" rows="4" placeholder="Сколько стоит сайт?&#10;Показать работы"><?= e((string)setting('livechat_chips', '')) ?></textarea></label>
        <p class="hint">Кнопки «Оставить заявку», «Telegram мастера» и «ВКонтакте» добавляются автоматически. Заявки из чата попадают в раздел «Заказы», уведомления о новых сообщениях приходят в Telegram (Настройки → Интеграции).</p>
        <button class="btn btn-primary" type="submit" style="margin-top:12px">Сохранить</button>
    </form>
</details>

<script>
(function () {
  'use strict';
  var app = document.getElementById('lcAdm');
  if (!app) return;

  var id = parseInt(app.dataset.id || '0', 10);
  var lastId = parseInt(app.dataset.last || '0', 10);
  var filter = app.dataset.filter || 'all';
  var msgsEl = document.getElementById('lcAdmMsgs');
  var listEl = document.getElementById('lcAdmList');
  var typEl = document.getElementById('lcAdmTyping');
  var form = document.getElementById('lcAdmForm');
  var input = document.getElementById('lcAdmInput');
  var busy = false;

  function scroll() { if (msgsEl) msgsEl.scrollTop = msgsEl.scrollHeight; }
  scroll();

  function poll() {
    if (busy || !id) return;
    busy = true;
    fetch('/admin/livechat-api.php?id=' + id + '&since=' + lastId + '&f=' + encodeURIComponent(filter), { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (r) {
        busy = false;
        if (!r || !r.ok) return;
        if (r.html) { msgsEl.insertAdjacentHTML('beforeend', r.html); scroll(); }
        if (r.last_id && r.last_id > lastId) lastId = r.last_id;
        if (typEl) typEl.hidden = !r.typing;
        if (r.list_html && listEl) {
          var atTop = listEl.scrollTop < 10;
          listEl.innerHTML = r.list_html;
          if (atTop) listEl.scrollTop = 0;
        }
        var c = document.getElementById('lcAdmCount');
        if (c && typeof r.count === 'number') c.textContent = r.count;
      })
      .catch(function () { busy = false; });
  }

  setInterval(poll, 5000);

  if (form) {
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var text = (input.value || '').trim();
      if (!text) return;
      var btn = document.getElementById('lcAdmSend');
      btn.disabled = true;
      var fd = new FormData(form);
      fd.set('body', text);
      fetch('/admin/livechat-api.php', { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (r) {
          btn.disabled = false;
          if (!r || !r.ok) { alert((r && r.error) || 'Не удалось отправить ответ.'); return; }
          input.value = '';
          input.style.height = 'auto';
          if (r.html) { msgsEl.insertAdjacentHTML('beforeend', r.html); scroll(); }
          if (r.last_id && r.last_id > lastId) lastId = r.last_id;
        })
        .catch(function () { btn.disabled = false; form.submit(); });
    });
    input.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); form.dispatchEvent(new Event('submit', { cancelable: true })); }
    });
    input.addEventListener('input', function () {
      input.style.height = 'auto';
      input.style.height = Math.min(input.scrollHeight, 150) + 'px';
    });
  }
})();
</script>

<?php admin_footer(); ?>
