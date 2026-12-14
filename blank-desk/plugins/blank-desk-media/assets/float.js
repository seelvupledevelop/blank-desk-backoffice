/* Floating picture (BD-607). No library, one picture, one close, once per session. */
(function () {
  var el = document.querySelector('.bd-float');
  if (!el) return;
  var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  if (reduce) return;
  var key = 'bd_float_seen_' + (el.getAttribute('data-seconds') || '5');
  try { if (sessionStorage.getItem(key)) return; sessionStorage.setItem(key, '1'); } catch (e) {}
  var secs = parseInt(el.getAttribute('data-seconds'), 10);
  if ([3, 5, 10].indexOf(secs) === -1) secs = 5;
  var timer = 0;
  function hide() {
    clearTimeout(timer);
    el.hidden = true;
  }
  function show() {
    el.hidden = false;
    var close = el.querySelector('.bd-float-close');
    if (close) { close.addEventListener('click', hide); close.focus(); }
    timer = setTimeout(hide, secs * 1000);
  }
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') hide(); });
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', show);
  else show();
})();
