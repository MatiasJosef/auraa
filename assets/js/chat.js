(function () {
    'use strict';

    var app = document.getElementById('chApp');
    if (!app) return;

    var threadId = app.getAttribute('data-thread') || '0';
    var role     = app.getAttribute('data-role') || 'client';
    var csrf     = app.getAttribute('data-csrf') || '';
    var pollMs   = Math.max(2500, parseInt(app.getAttribute('data-poll') || '4000', 10) || 4000);
    var since    = parseInt(app.getAttribute('data-since') || '0', 10) || 0;

    var msgs     = document.getElementById('chMsgs');
    var headMeta = document.getElementById('chHeadMeta');
    var matBox   = document.getElementById('chMaterials');
    var taskBox  = document.getElementById('chTasks');
    var ctrBox   = document.getElementById('chContract');
    var infoBox  = document.getElementById('chInfoCards');
    var form     = document.getElementById('chForm');
    var input    = document.getElementById('chInput');
    var sendBtn  = document.getElementById('chSend');
    var locked   = document.getElementById('chLocked');
    var closed   = document.getElementById('chClosed');
    var tasksPanel = document.getElementById('chTasksPanel');
    var tabBtns  = document.querySelectorAll('[data-ch-tab]');
    var internalInput = document.getElementById('chInternal');

    var busy      = false; // идёт отправка
    var pollBusy  = false; // идёт опрос — не запускаем второй параллельно

    function nearBottom() {
        if (!msgs) return true;
        return msgs.scrollHeight - msgs.scrollTop - msgs.clientHeight < 120;
    }

    function toBottom() {
        if (!msgs) return;
        msgs.scrollTop = msgs.scrollHeight;
    }

    function hasMessage(id) {
        if (!msgs || !id) return false;
        return !!msgs.querySelector('[data-id="' + String(id).replace(/"/g, '') + '"]');
    }

    /* Добавляет HTML сообщений, пропуская те, что уже есть на экране.
       Это убирает «двойников» при гонке опроса и отправки. */
    function append(html) {
        if (!html || !msgs) return 0;
        var wrap = document.createElement('div');
        wrap.innerHTML = html;
        var frag = document.createDocumentFragment();
        var added = 0;
        while (wrap.firstChild) {
            var node = wrap.firstChild;
            wrap.removeChild(node);
            if (node.nodeType === 1) {
                var id = node.getAttribute('data-id');
                if (id && hasMessage(id)) continue;
            }
            frag.appendChild(node);
            added++;
        }
        if (added) msgs.appendChild(frag);
        return added;
    }

    function setPanels(d) {
        if (d.head_html && headMeta) headMeta.innerHTML = d.head_html;
        if (d.materials_html && matBox) matBox.innerHTML = d.materials_html;
        if (d.tasks_html && taskBox) taskBox.innerHTML = d.tasks_html;
        if (d.contract_html && ctrBox) ctrBox.innerHTML = d.contract_html;
        if (d.info_html && infoBox) infoBox.innerHTML = d.info_html;

        if (typeof d.archived === 'boolean' && closed) {
            closed.hidden = !d.archived;
        }
        if (typeof d.can_write === 'boolean') {
            var canWrite = !!d.can_write && !d.archived;
            if (form) form.hidden = !canWrite;
            if (locked) locked.hidden = canWrite || !!d.archived;
        }
        if (tasksPanel && typeof d.task_public === 'boolean') {
            tasksPanel.hidden = !d.task_public;
        }
    }

    function poll() {
        if (document.hidden || pollBusy) return;
        pollBusy = true;
        fetch('/chat-api.php?thread=' + encodeURIComponent(threadId) + '&since=' + since, {
            headers: { 'X-Requested-With': 'fetch' },
            credentials: 'same-origin'
        }).then(function (r) {
            if (!r.ok) throw new Error('http');
            return r.json();
        }).then(function (d) {
            if (!d || !d.ok) return;
            var stick = nearBottom();
            var added = d.messages_html ? append(d.messages_html) : 0;
            since = Math.max(since, parseInt(d.last_id || '0', 10) || 0);
            setPanels(d);
            if (added && stick) {
                requestAnimationFrame(function () { toBottom(); });
            }
        }).catch(function () {
            /* сеть — попробуем ещё раз */
        }).then(function () {
            pollBusy = false;
        });
    }

    function makeCid() {
        var s = '';
        var abc = 'abcdef0123456789';
        for (var i = 0; i < 20; i++) {
            s += abc.charAt(Math.floor(Math.random() * abc.length));
        }
        return s;
    }

    function send(e) {
        if (e) e.preventDefault();
        if (!form || busy) return;
        var text = (input ? input.value : '').trim();
        if (!text) return;
        busy = true;
        if (sendBtn) sendBtn.disabled = true;

        var fd = new FormData(form);
        fd.append('thread', threadId);
        fd.append('action', 'send');
        fd.append('csrf', csrf);
        fd.append('cid', makeCid());
        if (internalInput && internalInput.value === '1') fd.append('internal', '1');

        fetch('/chat-api.php', {
            method: 'POST',
            body: fd,
            headers: { 'X-Requested-With': 'fetch' },
            credentials: 'same-origin'
        }).then(function (r) { return r.json(); }).then(function (d) {
            if (!d || !d.ok) {
                alert((d && d.error) ? d.error : 'Не удалось отправить сообщение.');
                return;
            }
            if (d.message_html) append(d.message_html);
            if (d.last_id) since = Math.max(since, parseInt(d.last_id, 10) || 0);
            if (input) {
                input.value = '';
                input.style.height = 'auto';
            }
            toBottom();
        }).catch(function () {
            alert('Не удалось отправить сообщение. Проверьте интернет и попробуйте ещё раз.');
        }).then(function () {
            busy = false;
            if (sendBtn) sendBtn.disabled = false;
            if (input) input.focus();
        });
    }

    if (form) form.addEventListener('submit', send);

    if (input) {
        input.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                send(e);
            }
        });
        input.addEventListener('input', function () {
            input.style.height = 'auto';
            input.style.height = Math.min(150, input.scrollHeight) + 'px';
        });
    }

    tabBtns.forEach(function (btn) {
        btn.addEventListener('click', function () {
            var internal = btn.getAttribute('data-ch-tab') === 'internal';
            tabBtns.forEach(function (b) { b.classList.toggle('is-active', b === btn); });
            if (internalInput) internalInput.value = internal ? '1' : '0';
            if (input) {
                input.placeholder = internal
                    ? 'Внутренняя заметка — видит только команда…'
                    : (role === 'staff' ? 'Сообщение клиенту…' : 'Ваше сообщение…');
                input.focus();
            }
        });
    });

    document.addEventListener('submit', function (e) {
        var f = e.target && e.target.closest ? e.target.closest('form[data-confirm]') : null;
        if (f && !window.confirm(f.getAttribute('data-confirm') || 'Точно?')) {
            e.preventDefault();
        }
    }, true);

    setInterval(poll, pollMs);
    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) poll();
    });
    toBottom();
    setTimeout(poll, 600);
})();
