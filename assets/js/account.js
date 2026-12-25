(function () {
    'use strict';

    var root = document.documentElement;
    var themeBtn = document.getElementById('themeToggle');

    function paintTheme() {
        if (!themeBtn) return;
        var light = root.getAttribute('data-theme') === 'light';
        themeBtn.setAttribute('aria-pressed', light ? 'true' : 'false');
        themeBtn.setAttribute('title', light ? 'Включить тёмную тему' : 'Включить светлую тему');
        var meta = document.getElementById('themeColor');
        if (meta) meta.setAttribute('content', light ? '#f4f6fb' : '#08080f');
    }

    if (themeBtn) {
        themeBtn.addEventListener('click', function () {
            var next = root.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
            root.setAttribute('data-theme', next);
            try { localStorage.setItem('aura_theme', next); } catch (e) {}
            paintTheme();
        });
    }
    paintTheme();

    var head = document.getElementById('accHead');
    function onScroll() {
        if (!head) return;
        head.classList.toggle('scrolled', window.scrollY > 8);
    }
    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });

    var burger = document.getElementById('accBurger');
    var mobile = document.getElementById('accMobileNav');
    if (burger && mobile) {
        burger.addEventListener('click', function () {
            var open = mobile.classList.toggle('open');
            burger.classList.toggle('open', open);
            burger.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
        mobile.addEventListener('click', function (e) {
            if (e.target.tagName === 'A') {
                mobile.classList.remove('open');
                burger.classList.remove('open');
            }
        });
    }

    document.querySelectorAll('[data-copy]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var value = btn.getAttribute('data-copy') || '';
            function ok() {
                btn.classList.add('is-copied');
                setTimeout(function () { btn.classList.remove('is-copied'); }, 1600);
            }
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(value).then(ok, function () {});
            } else {
                var ta = document.createElement('textarea');
                ta.value = value;
                ta.style.position = 'fixed';
                ta.style.opacity = '0';
                document.body.appendChild(ta);
                ta.select();
                try { document.execCommand('copy'); ok(); } catch (e) {}
                document.body.removeChild(ta);
            }
        });
    });

    document.querySelectorAll('.acc-purchase a, .acc-purchase button').forEach(function (el) {
        el.addEventListener('click', function (e) { e.stopPropagation(); });
    });

    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            if (!window.confirm(form.getAttribute('data-confirm') || 'Точно удалить?')) {
                e.preventDefault();
            }
        });
    });

    document.querySelectorAll('[data-toggle-pass]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var input = document.getElementById(btn.getAttribute('data-toggle-pass'));
            if (!input) return;
            var show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.textContent = show ? 'скрыть' : 'показать';
        });
    });

    setTimeout(function () {
        document.querySelectorAll('.acc-alert--ok').forEach(function (el) {
            el.style.transition = 'opacity .6s';
            el.style.opacity = '0';
            setTimeout(function () { el.remove(); }, 700);
        });
    }, 6500);

    var matModal = document.getElementById('accMatModal');
    if (matModal) {
        var matBody  = document.getElementById('accMatBody');
        var matTitle = document.getElementById('accMatTitle');
        var lastFocus = null;

        function openMat(btn) {
            var tpl = document.getElementById(btn.getAttribute('data-mat-open'));
            if (!tpl || !matBody) return;
            if (matTitle) matTitle.textContent = btn.getAttribute('data-mat-title') || 'Материалы';
            matBody.replaceChildren(tpl.content.cloneNode(true));
            lastFocus = btn;
            matModal.hidden = false;
            requestAnimationFrame(function () { matModal.classList.add('open'); });
            document.body.classList.add('acc-modal-open');
            var x = matModal.querySelector('.acc-modal-x');
            if (x) x.focus();
        }

        function closeMat() {
            if (matModal.hidden) return;
            matModal.classList.remove('open');
            document.body.classList.remove('acc-modal-open');
            setTimeout(function () {
                matModal.hidden = true;
                if (matBody) matBody.replaceChildren();
            }, 200);
            if (lastFocus) { lastFocus.focus(); lastFocus = null; }
        }

        document.querySelectorAll('[data-mat-open]').forEach(function (btn) {
            btn.addEventListener('click', function () { openMat(btn); });
            if (btn.tagName !== 'BUTTON' && btn.tagName !== 'A') {
                btn.addEventListener('keydown', function (e) {
                    if (e.key === 'Enter' || e.key === ' ' || e.key === 'Spacebar') {
                        e.preventDefault();
                        openMat(btn);
                    }
                });
            }
        });
        matModal.querySelectorAll('[data-mat-close]').forEach(function (el) {
            el.addEventListener('click', closeMat);
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && !matModal.hidden) closeMat();
        });
    }
})();