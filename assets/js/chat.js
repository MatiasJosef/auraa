(function () {
    'use strict';

    var app = document.getElementById('chApp');
    if (!app) return;

    var threadId = app.getAttribute('data-thread') || '0';
    var role     = app.getAttribute('data-role') || 'client';
    var csrf     = app.getAttribute('data-csrf') || '';
    var pollMs   = Math.max(2500, parseInt(app.getAttribute('data-poll') || '4000', 10) || 4000);
    var maxPoll  = Math.max(pollMs, 15000);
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

    var pollBusy  = false;
    var pollTimer = null;
    var pollDelay = pollMs;
    var panelRev  = '';
    var lastActivity = Date.now();
    var queue = [];
    var pumping = false;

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

    function schedulePoll() {
        if (pollTimer) clearTimeout(pollTimer);
        pollTimer = setTimeout(poll, pollDelay);
    }

    function poll() {
        if (document.hidden || pollBusy) {
            schedulePoll();
            return;
        }
        pollBusy = true;
        fetch('/chat-api.php?thread=' + encodeURIComponent(threadId) + '&since=' + since + '&rev=' + encodeURIComponent(panelRev), {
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
            if (d.rev) panelRev = d.rev;
            setPanels(d);
            if (added) {
                if (stick) requestAnimationFrame(function () { toBottom(); });
                lastActivity = Date.now();
                pollDelay = pollMs;
            } else if (Date.now() - lastActivity > 45000) {
                /* тишина — опрашиваем реже, чтобы не грузить хостинг */
                pollDelay = Math.min(maxPoll, pollDelay + 1500);
            }
        }).catch(function () {
            /* сеть — попробуем ещё раз */
        }).then(function () {
            pollBusy = false;
            schedulePoll();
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

    /* ---------- оптимистичная отправка: сообщение видно сразу ---------- */

    function pendingNode(text) {
        var node = document.createElement('div');
        node.className = 'ch-msg ch-msg--mine ch-msg--pending';
        node.setAttribute('data-pending', '1');

        var top = document.createElement('div');
        top.className = 'ch-msg-top';

        var name = document.createElement('span');
        name.className = 'ch-msg-name';
        name.textContent = 'Вы';

        var time = document.createElement('span');
        time.className = 'ch-msg-time';
        time.textContent = 'отправляется…';

        top.appendChild(name);
        top.appendChild(time);

        var bubble = document.createElement('div');
        bubble.className = 'ch-msg-bubble';
        bubble.textContent = text;

        node.appendChild(top);
        node.appendChild(bubble);
        return node;
    }

    function enqueue(text) {
        if (!text) return;
        var node = pendingNode(text);
        if (msgs) {
            msgs.appendChild(node);
            toBottom();
        }
        queue.push({ text: text, node: node });
        pump();
    }

    function pump() {
        if (pumping) return;
        var item = queue[0];
        if (!item) return;
        pumping = true;

        var fd = new FormData();
        fd.append('thread', threadId);
        fd.append('action', 'send');
        fd.append('csrf', csrf);
        fd.append('body', item.text);
        fd.append('cid', makeCid());
        if (internalInput && internalInput.value === '1') {
            fd.append('internal', '1');
        }

        fetch('/chat-api.php', {
            method: 'POST',
            body: fd,
            headers: { 'X-Requested-With': 'fetch' },
            credentials: 'same-origin'
        }).then(function (r) { return r.json(); }).then(function (d) {
            if (!d || !d.ok) {
                failItem(item, (d && d.error) ? d.error : 'Не удалось отправить сообщение.');
                return;
            }
            if (item.node && item.node.parentNode) item.node.parentNode.removeChild(item.node);
            if (d.message_html) append(d.message_html);
            if (d.last_id) since = Math.max(since, parseInt(d.last_id, 10) || 0);
            lastActivity = Date.now();
            pollDelay = pollMs;
            toBottom();
        }).catch(function () {
            failItem(item, 'Нет связи с сервером.');
        }).then(function () {
            queue.shift();
            pumping = false;
            pump();
        });
    }

    function failItem(item, errorText) {
        var node = item.node;
        if (!node) {
            alert(errorText + ' Попробуйте ещё раз.');
            return;
        }
        node.classList.remove('ch-msg--pending');
        node.classList.add('ch-msg--failed');
        var time = node.querySelector('.ch-msg-time');
        if (time) {
            time.textContent = 'не отправлено · нажмите, чтобы повторить';
            time.title = errorText;
        }
        node.addEventListener('click', function retry() {
            node.removeEventListener('click', retry);
            if (node.parentNode) node.parentNode.removeChild(node);
            var i = queue.indexOf(item);
            if (i >= 0) queue.splice(i, 1);
            enqueue(item.text);
        });
    }

    function submitText() {
        if (!input) return;
        var text = String(input.value || '').trim();
        if (!text) return;
        input.value = '';
        input.style.height = 'auto';
        enqueue(text);
        input.focus();
    }

    if (form) form.addEventListener('submit', function (e) {
        e.preventDefault();
        submitText();
    });

    if (input) {
        input.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                submitText();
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

    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) {
            pollDelay = pollMs;
            schedulePoll();
            poll();
        }
    });

    toBottom();
    pollDelay = pollMs;
    pollTimer = setTimeout(poll, 600);
})();
