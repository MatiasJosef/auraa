<?php
declare(strict_types=1);
/**
 * Админка → Онлайн-чат (гостевой чат на сайте).
 * Диалоги с посетителями, ответы мастера, заявки из чата.
 */
require_once __DIR__ . '/partials.php';
require_once dirname(__DIR__) . '/lib/livechat.php';

require_admin();
livechat_schema();

$id     = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$thread = $id > 0 ? livechat_thread_find($id) : null;

/* =====================================================================
   ДЕЙСТВИЯ
   ===================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');
    $tid    = (int)($_POST['id'] ?? $id);
    $t      = livechat_thread_find($tid);

    if (!$t) {
        flash('Диалог не найден.', 'err');
        redirect('/admin/livechat');
    }

    if ($action === 'send') {
        $body = trim((string)($_POST['body'] ?? ''));
        if ($body === '') {
            flash('Сообщение пустое.', 'err');
        } elseif (mb_strlen($body, 'UTF-8') > 4000) {
            flash('Сообщение — до 4000 символов.', 'err');
        } else {
            $who = function_exists('chat_staff_identity') ? chat_staff_identity() : ['name' => seller_full(), 'role' => ''];
            $res = livechat_staff_send($tid, $body, (string)$who['name']);
            if ($res['ok']) {
                flash('Сообщение отправлено ✦');
            } else {
                flash($res['error'], 'err');
            }
        }
        redirect('/admin/livechat?id=' . $tid);
    }

    if ($action === 'close') {
        livechat_thread_close($tid, true);
        flash('Диалог закрыт и перенесён в архив ✦');
        redirect('/admin/livechat?id=' . $tid);
    }

    if ($action === 'reopen') {
        livechat_thread_close($tid, false);
        flash('Диалог снова открыт ✦');
        redirect('/admin/livechat?id=' . $tid);
    }

    if ($action === 'toggle_ai') {
        $on = (int)$t['ai_on'] === 1 ? 0 : 1;
        livechat_set_ai($tid, (bool)$on);
        flash($on ? 'ИИ снова отвечает в этом диалоге ✦' : 'ИИ отключён в этом диалоге — отвечаете вы ✦');
        redirect('/admin/livechat?id=' . $tid);
    }

    if ($action === 'delete') {
        livechat_thread_delete($tid);
        flash('Диалог удалён ✦');
        redirect('/admin/livechat');
    }

    redirect('/admin/livechat?id=' . $tid);
}

/* =====================================================================
   СПИСОК И ДИАЛОГ
   ===================================================================== */
$filter = (string)($_GET['show'] ?? 'all');
if (!in_array($filter, ['all', 'unread', 'open', 'closed'], true)) {
    $filter = 'all';
}

if ($thread) {
    livechat_mark_read_staff((int)$thread['id']);
    $thread = livechat_thread_find((int)$thread['id']);
}

$threads     = livechat_threads($filter);
$allCount    = (int)db()->query('SELECT COUNT(*) FROM live_threads')->fetchColumn();
$openCount   = (int)db()->query("SELECT COUNT(*) FROM live_threads WHERE status <> 'closed'")->fetchColumn();
$closedCount = (int)db()->query("SELECT COUNT(*) FROM live_threads WHERE status = 'closed'")->fetchColumn();
$unreadTotal = livechat_unread_messages_total();

$messages = $thread ? livechat_messages_recent((int)$thread['id'], 120) : [];
$lastId   = $thread ? livechat_last_message_id((int)$thread['id']) : 0;

admin_header('Онлайн-чат', 'livechat');
?>

<div class="lca-top">
    <div class="lca-top-note">Гостевой чат на сайте: клиент пишет с любой страницы, его консультирует ИИ, а вы отвечаете здесь. Новые сообщения приходят в Telegram.</div>
    <div class="lca-top-pills">
        <span class="sales-pill <?= $unreadTotal ? 'on' : 'off' ?>"><span class="dot"></span>Непрочитанных: <?= (int)$unreadTotal ?></span>
        <a class="btn btn-ghost btn-sm" href="/admin/settings#livechat">Настройки чата</a>
    </div>
</div>

<div class="lca-shell">
    <aside class="panel lca-side">
        <div class="lca-filters">
            <a class="fchip <?= $filter === 'all' ? 'active' : '' ?>" href="/admin/livechat">Все <b><?= (int)$allCount ?></b></a>
            <a class="fchip <?= $filter === 'unread' ? 'active' : '' ?>" href="/admin/livechat?show=unread">Новые <b><?= (int)$unreadTotal ?></b></a>
            <a class="fchip <?= $filter === 'open' ? 'active' : '' ?>" href="/admin/livechat?show=open">Открытые <b><?= (int)$openCount ?></b></a>
            <a class="fchip <?= $filter === 'closed' ? 'active' : '' ?>" href="/admin/livechat?show=closed">Закрытые <b><?= (int)$closedCount ?></b></a>
        </div>
        <div class="lca-list" id="lcaList">
            <?= livechat_admin_list_html($threads, $thread ? (int)$thread['id'] : 0, $filter) ?>
        </div>
    </aside>

    <section class="panel lca-main">
        <?php if (!$thread): ?>
            <div class="lca-empty">
                <span class="lca-empty-ico">✆</span>
                <h3>Выберите диалог</h3>
                <p>Как только посетитель напишет в чат на сайте, диалог появится слева. ИИ ответит первым, а вы сможете подключиться в любой момент.</p>
            </div>
        <?php else:
            $tid = (int)$thread['id'];
            $who = livechat_thread_name($thread);
            $closed = (string)$thread['status'] === 'closed';
            $aiOn = (int)$thread['ai_on'] === 1;
            ?>
            <header class="lca-head">
                <span class="lca-ava"><?= e(livechat_admin_initials($who)) ?></span>
                <div class="lca-head-txt">
                    <div class="lca-head-name">
                        <h3><?= e($who) ?></h3>
                        <span class="ch-pill <?= $closed ? 'st-cancel' : 'st-work' ?>"><?= $closed ? 'Закрыт' : 'В работе' ?></span>
                        <?php if ((int)$thread['unread_client'] > 0): ?><span class="ch-pill st-new">Не прочитано клиентом: <?= (int)$thread['unread_client'] ?></span><?php endif; ?>
                        <?php if ((string)$thread['lead_at'] !== ''): ?><span class="ch-pill st-done">Оставил заявку</span><?php endif; ?>
                    </div>
                    <div class="lca-head-meta">
                        <span>Диалог #<?= (int)$thread['id'] ?> · <?= e(ru_date((string)$thread['created_at'], true)) ?></span>
                        <?php if ((string)$thread['contact'] !== ''): ?><span>Контакт: <b><?= e((string)$thread['contact']) ?></b></span><?php endif; ?>
                        <?php if ((string)$thread['page'] !== ''): ?><span>Страница: <a href="<?= e((string)$thread['page']) ?>" target="_blank" rel="noopener"><?= e(mb_substr((string)$thread['page'], 0, 70)) ?> ↗</a></span><?php endif; ?>
                        <?php if ((string)$thread['ip'] !== ''): ?><span>IP: <?= e((string)$thread['ip']) ?></span><?php endif; ?>
                    </div>
                </div>
                <div class="lca-head-actions">
                    <span class="lca-ai-state <?= $aiOn ? 'on' : 'off' ?>"><?= $aiOn ? '✦ ИИ отвечает' : 'ИИ выключен' ?></span>
                    <form method="post" data-confirm="<?= $closed ? 'Снова открыть диалог?' : 'Закрыть диалог?' ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= (int)$thread['id'] ?>">
                        <input type="hidden" name="action" value="<?= $closed ? 'reopen' : 'close' ?>">
                        <button type="submit" class="btn btn-ghost btn-sm"><?= $closed ? 'Открыть' : 'Закрыть' ?></button>
                    </form>
                    <form method="post" data-confirm="<?= $aiOn ? 'Отключить ИИ в этом диалоге?' : 'Включить ИИ в этом диалоге?' ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= (int)$thread['id'] ?>">
                        <input type="hidden" name="action" value="toggle_ai">
                        <button type="submit" class="btn btn-ghost btn-sm"><?= $aiOn ? 'Выключить ИИ' : 'Включить ИИ' ?></button>
                    </form>
                    <form method="post" data-confirm="Удалить диалог вместе с сообщениями? Это действие необратимо.">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= (int)$thread['id'] ?>">
                        <input type="hidden" name="action" value="delete">
                        <button type="submit" class="btn btn-ghost btn-sm lca-del">Удалить</button>
                    </form>
                </div>
            </header>

            <div class="lca-msgs" id="lcaMsgs" data-last="<?= (int)$lastId ?>">
                <?= livechat_admin_messages_html($messages) ?>
            </div>

            <form method="post" class="lca-form" id="lcaForm" data-id="<?= (int)$thread['id'] ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int)$thread['id'] ?>">
                <input type="hidden" name="action" value="send">
                <textarea name="body" id="lcaInput" rows="2" maxlength="4000" placeholder="Ответить клиенту…"></textarea>
                <button type="submit" class="btn btn-primary" id="lcaSend">Отправить</button>
            </form>
        <?php endif; ?>
    </section>
</div>

<script>
(function () {
  'use strict';
  var threadId = <?= $thread ? (int)$thread['id'] : 0 ?>;
  var csrf = <?= json_encode(csrf_token(), JSON_UNESCAPED_UNICODE) ?>;
  var box = document.getElementById('lcaMsgs');
  var lastId = box ? parseInt(box.getAttribute('data-last') || '0', 10) : 0;

  function scrollBottom() {
    if (box) box.scrollTop = box.scrollHeight;
  }
  scrollBottom();

  /* Добавить сообщения в ленту без дублей: опрос и ответ на отправку
     могут принести одно и то же сообщение — второе пропускаем. */
  function appendAdmin(html) {
    if (!html || !box) return 0;
    var tmp = document.createElement('div');
    tmp.innerHTML = html;
    var nodes = tmp.querySelectorAll('[data-id]');
    var frag = document.createDocumentFragment();
    var added = 0;

    Array.prototype.forEach.call(nodes, function (el) {
      var id = parseInt(el.getAttribute('data-id'), 10) || 0;
      if (id && id <= lastId) return;
      if (id && box.querySelector('[data-id="' + id + '"]')) return;
      frag.appendChild(el);
      if (id > lastId) lastId = id;
      added++;
    });

    if (added) {
      box.appendChild(frag);
      scrollBottom();
    }
    return added;
  }

  function poll() {
    if (!threadId || !box) return;
    fetch('/admin/livechat-api.php?a=poll&id=' + threadId + '&since=' + lastId, { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (r) {
        if (!r || !r.ok) return;
        if (r.html) appendAdmin(r.html);
        if (r.last_id > lastId) lastId = r.last_id;
      })
      .catch(function () {});
  }

  setInterval(poll, 5000);
  document.addEventListener('visibilitychange', function () {
    if (!document.hidden) poll();
  });

  var form = document.getElementById('lcaForm');
  if (form) {
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var ta = form.querySelector('textarea');
      var btn = document.getElementById('lcaSend');
      var text = (ta.value || '').trim();
      if (!text) { ta.focus(); return; }
      if (btn.disabled) return;

      btn.disabled = true;
      var p = new URLSearchParams();
      p.set('a', 'send');
      p.set('id', String(threadId));
      p.set('csrf', csrf);
      p.set('body', text);

      fetch('/admin/livechat-api.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
        body: p.toString()
      }).then(function (r) { return r.json(); }).then(function (r) {
        btn.disabled = false;
        if (!r || !r.ok) {
          alert((r && r.error) ? r.error : 'Не удалось отправить сообщение.');
          return;
        }
        if (r.html) appendAdmin(r.html);
        if (r.last_id > lastId) lastId = r.last_id;
        ta.value = '';
        ta.style.height = 'auto';
        ta.focus();
      }).catch(function () {
        btn.disabled = false;
        alert('Нет связи с сервером. Попробуйте ещё раз.');
      });
    });

    var ta = form.querySelector('textarea');
    if (ta) {
      ta.addEventListener('keydown', function (e) {
        if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
          e.preventDefault();
          form.dispatchEvent(new Event('submit', { cancelable: true }));
        }
      });
    }
  }
})();
</script>

<?php admin_footer(); ?>
