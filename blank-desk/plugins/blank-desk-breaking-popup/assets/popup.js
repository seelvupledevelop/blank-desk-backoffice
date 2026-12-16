/* Blank Desk Breaking Popup — show, hide, stacking, device memory and events. */
(function () {
  'use strict';

  function readJson(storage, key) {
    try {
      var raw = storage.getItem(key);
      if (!raw) return {};
      var data = JSON.parse(raw);
      return data && typeof data === 'object' ? data : {};
    } catch (e) {
      return {};
    }
  }

  function writeJson(storage, key, value) {
    try {
      storage.setItem(key, JSON.stringify(value));
      return true;
    } catch (e) {
      return false;
    }
  }

  function init() {
    var el = document.querySelector('[data-bd-bp]');
    if (!el) return;

    var popupId = el.getAttribute('data-popup-id') || '0';
    var storyId = el.getAttribute('data-story-id') || '0';
    var desk = el.getAttribute('data-desk') || 'global';
    var title = el.querySelector('h2');
    var live = el.querySelector('[data-bd-bp-live]');
    var eventUrl = el.getAttribute('data-event-url') || '';
    var cooldown = parseInt(el.getAttribute('data-cooldown-minutes'), 10);
    if (!(cooldown >= 0)) cooldown = 15;
    var maxSession = parseInt(el.getAttribute('data-max-session'), 10);
    if (!(maxSession >= 1)) maxSession = 3;

    var seenKey = 'bd_bp_seen_v1';
    var lastKey = 'bd_bp_last_shown_v1';
    var sessionKey = 'bd_bp_session_v1_' + desk;
    var memorySeen = {};
    var memoryLast = 0;
    var memorySession = 0;
    var storageOk = true;

    function getSeen() {
      var data = readJson(window.localStorage, seenKey);
      for (var k in memorySeen) {
        if (Object.prototype.hasOwnProperty.call(memorySeen, k) && !data[k]) data[k] = memorySeen[k];
      }
      return data;
    }

    function markSeen() {
      memorySeen[storyId] = Date.now();
      var data = getSeen();
      data[storyId] = memorySeen[storyId];
      var entries = Object.keys(data).map(function (id) {
        return [id, Number(data[id]) || 0];
      });
      entries.sort(function (a, b) { return b[1] - a[1]; });
      entries = entries.slice(0, 50);
      var pruned = {};
      entries.forEach(function (pair) { pruned[pair[0]] = pair[1]; });
      if (!writeJson(window.localStorage, seenKey, pruned)) storageOk = false;
    }

    function lastShown() {
      var data = readJson(window.localStorage, lastKey);
      return Math.max(Number(data[desk]) || 0, memoryLast);
    }

    function recordLastShown() {
      memoryLast = Date.now();
      var data = readJson(window.localStorage, lastKey);
      data[desk] = memoryLast;
      var keep = Object.keys(data).slice(-50);
      var pruned = {};
      keep.forEach(function (key) { pruned[key] = data[key]; });
      if (!writeJson(window.localStorage, lastKey, pruned)) storageOk = false;
    }

    function sessionCount() {
      var n = 0;
      try {
        n = parseInt(window.sessionStorage.getItem(sessionKey) || '0', 10);
      } catch (e) {
        n = 0;
      }
      if (!(n >= 0)) n = 0;
      return Math.max(n, memorySession);
    }

    function bumpSession() {
      memorySession++;
      try {
        window.sessionStorage.setItem(sessionKey, String(memorySession));
      } catch (e) {}
    }

    function placeAbove() {
      var bottom = 20;
      var ids = ['bd-consent-banner', 'bd-atn-notice'];
      for (var i = 0; i < ids.length; i++) {
        var other = document.getElementById(ids[i]);
        if (!other || other.hidden) continue;
        var rect = other.getBoundingClientRect();
        if (rect.height <= 0 || rect.width <= 0) continue;
        if (rect.bottom <= 0 || rect.top >= window.innerHeight) continue;
        bottom = Math.max(bottom, Math.round(window.innerHeight - rect.top + 12));
      }
      document.documentElement.style.setProperty('--bd-bp-bottom', bottom + 'px');
    }

    function emit(eventName, useBeacon) {
      if (!eventUrl) return;
      var payload = JSON.stringify({
        popup_id: parseInt(popupId, 10) || 0,
        story_id: parseInt(storyId, 10) || 0,
        event: eventName
      });
      try {
        if (useBeacon && navigator.sendBeacon) {
          var blob = new Blob([payload], { type: 'application/json' });
          if (navigator.sendBeacon(eventUrl, blob)) return;
        }
        if (window.fetch) {
          window.fetch(eventUrl, {
            method: 'POST',
            credentials: 'same-origin',
            cache: 'no-store',
            keepalive: true,
            headers: { 'Content-Type': 'application/json' },
            body: payload
          }).catch(function () {});
        }
      } catch (e) {}
    }

    var seen = getSeen();
    if (seen[storyId]) {
      el.hidden = true;
      return;
    }
    if (cooldown > 0) {
      var last = lastShown();
      if (last > 0 && (Date.now() - last) < cooldown * 60000) {
        el.hidden = true;
        return;
      }
    }
    if (sessionCount() >= maxSession) {
      el.hidden = true;
      return;
    }

    placeAbove();
    el.hidden = false;
    if (live && title) live.textContent = 'New story: ' + title.textContent;
    recordLastShown();
    bumpSession();
    if (!storageOk) {
      // Storage is blocked: the card still works for this page view.
    }
    emit('shown', false);

    function hideAndRemember() {
      if (el.hidden) return;
      el.hidden = true;
      markSeen();
      emit('dismissed', true);
    }

    el.addEventListener('click', function (ev) {
      var target = ev.target && ev.target.closest ? ev.target.closest('[data-bd-bp-close]') : null;
      if (target) {
        ev.preventDefault();
        hideAndRemember();
        return;
      }
      var link = ev.target && ev.target.closest ? ev.target.closest('[data-bd-bp-link]') : null;
      if (link) {
        // Mark seen and report the dismissal, then let the link open the story.
        el.hidden = true;
        markSeen();
        emit('dismissed', true);
      }
    });

    document.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape' && !el.hidden) {
        ev.preventDefault();
        hideAndRemember();
      }
    });

    window.addEventListener('resize', placeAbove);
    window.addEventListener('scroll', placeAbove, { passive: true });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
