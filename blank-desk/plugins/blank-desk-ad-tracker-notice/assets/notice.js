/* Blank Desk Ad & Tracker Notice — close, remember and stay clear of the consent banner. */
(function () {
  function init() {
    var el = document.getElementById('bd-atn-notice');
    if (!el) return;
    var version = el.getAttribute('data-version') || '1';
    var days = parseInt(el.getAttribute('data-dismiss-days'), 10);
    if (!(days > 0)) days = 7;
    var key = 'bd_atn_dismissed_' + version;

    function isDismissed() {
      try {
        var raw = localStorage.getItem(key);
        if (!raw) return false;
        var data = JSON.parse(raw);
        if (!data || typeof data.at !== 'number') return false;
        return (Date.now() - data.at) < days * 86400000;
      } catch (e) {
        return false;
      }
    }

    function hide(save) {
      el.hidden = true;
      if (!save) return;
      try {
        localStorage.setItem(key, JSON.stringify({ at: Date.now(), version: version }));
      } catch (e) {}
    }

    if (isDismissed()) {
      el.hidden = true;
      return;
    }

    el.hidden = false;

    el.addEventListener('click', function (ev) {
      var target = ev.target && ev.target.closest ? ev.target.closest('[data-bd-atn-dismiss]') : null;
      if (!target) return;
      ev.preventDefault();
      hide(true);
    });

    document.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape' && !el.hidden) hide(true);
    });

    function placeAboveConsent() {
      var bottom = 20;
      var banner = document.getElementById('bd-consent-banner');
      if (banner) {
        var rect = banner.getBoundingClientRect();
        if (rect.height > 0 && rect.top < window.innerHeight) {
          bottom = Math.round(window.innerHeight - rect.top + 12);
        }
      }
      document.documentElement.style.setProperty('--bd-atn-bottom', bottom + 'px');
    }

    placeAboveConsent();
    window.addEventListener('resize', placeAboveConsent);
    window.addEventListener('scroll', placeAboveConsent, { passive: true });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
