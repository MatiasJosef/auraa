/* aura•sites credit: клик/тап открывает карточку, повторный клик — закрывает. */
(function () {
  var root = document.getElementById('asCredit');
  if (!root) return;
  var btn = root.querySelector('.as-credit-btn');
  if (!btn) return;

  function setOpen(open) {
    root.classList.toggle('is-open', open);
    btn.setAttribute('aria-expanded', open ? 'true' : 'false');
  }

  btn.addEventListener('click', function (e) {
    e.stopPropagation();
    setOpen(!root.classList.contains('is-open'));
  });

  document.addEventListener('click', function (e) {
    if (!root.contains(e.target)) setOpen(false);
  });

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') setOpen(false);
  });
})();
