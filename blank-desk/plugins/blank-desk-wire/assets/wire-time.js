/* Live desk clock of the Wire strip: ticks every second in the desk timezone. */
(function () {
  'use strict';

  function zoneLabel(tz, now) {
    try {
      var z = '';
      new Intl.DateTimeFormat('en-GB', { timeZone: tz, timeZoneName: 'shortOffset' }).formatToParts(now).forEach(function (p) {
        if (p.type === 'timeZoneName') z = p.value;
      });
      if (z) { z = z.replace(/^GMT/, 'UTC'); if (z === 'UTC+0' || z === 'UTC-0') z = 'UTC'; return z; }
    } catch (e) {}
    return '';
  }

  function parts(tz, now) {
    var time = '--:--:--', zone = zoneLabel(tz, now);
    try {
      var p = new Intl.DateTimeFormat('en-GB', {
        timeZone: tz, hour: '2-digit', minute: '2-digit', second: '2-digit',
        hourCycle: 'h23'
      }).formatToParts(now);
      var h = '', m = '', s = '';
      for (var i = 0; i < p.length; i++) {
        if (p[i].type === 'hour') h = p[i].value;
        else if (p[i].type === 'minute') m = p[i].value;
        else if (p[i].type === 'second') s = p[i].value;
      }
      if (h !== '' && m !== '' && s !== '') time = h + ':' + m + ':' + s;
    } catch (e) {
      try { time = now.toLocaleTimeString('en-GB', { timeZone: tz, hour12: false }); } catch (e2) {}
    }
    return { time: time, zone: zone };
  }

  var PERF = !!(window.performance && typeof window.performance.now === 'function');
  var START = PERF ? window.performance.now() : Date.now();
  function tick() {
    var nodes = document.querySelectorAll('[data-change-wire-time]');
    if (!nodes.length) return;
    var elapsed = PERF ? (window.performance.now() - START) : (Date.now() - START);
    if (elapsed < 0) elapsed = 0;
    Array.prototype.forEach.call(nodes, function (el) {
      var tz = el.getAttribute('data-tz') || 'UTC';
      var base = parseFloat(el.getAttribute('data-now'));
      var now = (isFinite(base) && base > 0) ? new Date(base * 1000 + elapsed) : new Date();
      var c = parts(tz, now);
      var t = el.querySelector('.change-strip__time-clock'); if (t) t.textContent = c.time;
      var z = el.querySelector('.change-strip__time-zone'); if (z && c.zone) z.textContent = c.zone;
      el.setAttribute('datetime', now.toISOString());
    });
  }

  tick();
  setInterval(tick, 1000);
  document.addEventListener('visibilitychange', function () { if (!document.hidden) tick(); });
})();
