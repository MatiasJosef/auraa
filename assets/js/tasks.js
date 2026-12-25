(function () {
    'use strict';

    /* ---------- поиск по списку задач ---------- */
    var search = document.querySelector('[data-tq-search]');
    if (search) {
        search.addEventListener('input', function () {
            var q = String(search.value || '').trim().toLowerCase();
            var items = document.querySelectorAll('.tq-item');
            for (var i = 0; i < items.length; i++) {
                var ttl = items[i].querySelector('.tq-title');
                var txt = ttl ? String(ttl.textContent || '').toLowerCase() : '';
                items[i].hidden = !!q && txt.indexOf(q) < 0;
            }
        });
    }

    /* ---------- переключатель «таскбар виден клиенту» ---------- */
    var pubForm = document.querySelector('[data-tq-pub]');
    if (pubForm) {
        pubForm.addEventListener('submit', function (e) {
            e.preventDefault();
            var btn = pubForm.querySelector('.tq-pub');
            var fd = new FormData(pubForm);
            fd.set('action', 'thread_public');
            fetch('/admin/tasks-api.php', {
                method: 'POST', body: fd, credentials: 'same-origin',
                headers: { 'X-Requested-With': 'fetch' }
            }).then(function (r) { return r.json(); }).then(function (d) {
                if (!d || !d.ok) {
                    alert((d && d.error) ? d.error : 'Не удалось переключить видимость.');
                    return;
                }
                var on = !!d.public;
                if (btn) {
                    btn.classList.toggle('is-on', on);
                    btn.setAttribute('aria-pressed', on ? 'true' : 'false');
                    var lbl = btn.querySelector('span');
                    if (lbl) lbl.textContent = on ? 'Таскбар виден клиенту' : 'Таскбар скрыт от клиента';
                }
            }).catch(function () {
                alert('Сеть недоступна — попробуйте ещё раз.');
            });
        });
    }

    /* ---------- доска: перетаскивание карточек между статусами ---------- */
    var board = document.querySelector('[data-tq-board].is-staff');
    var stage = document.querySelector('[data-tq-thread]');
    if (board && stage) {
        var csrf   = stage.getAttribute('data-tq-csrf') || '';
        var thread = stage.getAttribute('data-tq-thread') || '';
        var dragEl = null;

        board.addEventListener('dragstart', function (e) {
            var card = e.target && e.target.closest ? e.target.closest('.tq-card') : null;
            if (!card) return;
            dragEl = card;
            card.classList.add('is-drag');
            try {
                e.dataTransfer.setData('text/plain', card.getAttribute('data-id') || '');
                e.dataTransfer.effectAllowed = 'move';
            } catch (err) { /* старые браузеры */ }
        });

        board.addEventListener('dragend', function () {
            if (dragEl) dragEl.classList.remove('is-drag');
            dragEl = null;
            var cols = board.querySelectorAll('.tq-col');
            for (var i = 0; i < cols.length; i++) cols[i].classList.remove('is-over');
        });

        var columns = board.querySelectorAll('.tq-col');
        for (var c = 0; c < columns.length; c++) {
            (function (col) {
                col.addEventListener('dragover', function (e) {
                    e.preventDefault();
                    col.classList.add('is-over');
                });
                col.addEventListener('dragleave', function (e) {
                    if (!col.contains(e.relatedTarget)) col.classList.remove('is-over');
                });
                col.addEventListener('drop', function (e) {
                    e.preventDefault();
                    col.classList.remove('is-over');
                    if (!dragEl) return;
                    var status = col.getAttribute('data-status') || '';
                    if (dragEl.parentNode && dragEl.parentNode.getAttribute('data-status') === status) return;
                    var card = dragEl;
                    var body = col.querySelector('.tq-col-body');
                    var fd = new FormData();
                    fd.append('action', 'status');
                    fd.append('task_id', card.getAttribute('data-id') || '');
                    fd.append('status', status);
                    fd.append('id', thread);
                    fd.append('csrf', csrf);
                    fetch('/admin/tasks-api.php', {
                        method: 'POST', body: fd, credentials: 'same-origin',
                        headers: { 'X-Requested-With': 'fetch' }
                    }).then(function (r) { return r.json(); }).then(function (d) {
                        if (!d || !d.ok) {
                            alert((d && d.error) ? d.error : 'Не удалось изменить статус.');
                            return;
                        }
                        if (body) body.insertBefore(card, body.firstChild);
                        var empty = col.querySelector('.tq-col-empty');
                        if (empty) empty.remove();
                        recount();
                    }).catch(function () {
                        alert('Сеть недоступна — статус не изменён.');
                    });
                });
            })(columns[c]);
        }

        function recount() {
            var cols = board.querySelectorAll('.tq-col');
            for (var i = 0; i < cols.length; i++) {
                var b = cols[i].querySelector('.tq-col-head b');
                if (b) b.textContent = String(cols[i].querySelectorAll('.tq-card').length);
            }
        }
    }
})();
