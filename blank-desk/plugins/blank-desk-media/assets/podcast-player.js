/* Blank Desk podcast player. No library. Native <audio>, generated waveform, seek, share. */
(function () {
  function fmt(sec) {
    sec = Math.max(0, Math.floor(isFinite(sec) ? sec : 0));
    var h = Math.floor(sec / 3600), m = Math.floor((sec % 3600) / 60), s = sec % 60;
    function p(n) { return (n < 10 ? '0' : '') + n; }
    return p(h) + ':' + p(m) + ':' + p(s);
  }
  function hash(str) {
    var h = 2166136261;
    for (var i = 0; i < str.length; i++) { h ^= str.charCodeAt(i); h = Math.imul(h, 16777619); }
    return h >>> 0;
  }
  function rnd(seed) {
    seed = (Math.imul(seed, 1664525) + 1013904223) >>> 0;
    return seed / 4294967296;
  }
  var BAR_COUNT = 96;
  var players = document.querySelectorAll('.bd-podcast');
  Array.prototype.forEach.call(players, function (root) {
    var audio = root.querySelector('.bd-podcast-audio');
    var playBtn = root.querySelector('.bd-podcast-play');
    var wave = root.querySelector('.bd-podcast-wave');
    var barsBox = root.querySelector('.bd-podcast-bars');
    var timeEl = root.querySelector('.bd-podcast-time');
    var shareBtn = root.querySelector('.bd-podcast-share');
    var descBtn = root.querySelector('.bd-podcast-desc-toggle');
    var descEl = root.querySelector('.bd-podcast-desc');
    var titleEl = root.querySelector('.bd-podcast-title');
    if (!audio || !playBtn || !wave || !barsBox || !timeEl) return;

    var fallbackDur = parseFloat(root.getAttribute('data-duration')) || 0;
    var bars = [];
    var seed = hash(root.getAttribute('data-guid') || 'bd-podcast');
    for (var i = 0; i < BAR_COUNT; i++) {
      var bar = document.createElement('i');
      seed = (Math.imul(seed, 1664525) + 1013904223) >>> 0;
      var v = seed / 4294967296;
      // Centre-weighted height so the line looks like a speech waveform.
      var t = i / (BAR_COUNT - 1);
      var env = 0.35 + 0.65 * Math.sin(Math.PI * t);
      var h = Math.round((env * (0.45 + v * 0.55)) * 100);
      bar.style.height = Math.max(18, h) + '%';
      barsBox.appendChild(bar);
      bars.push(bar);
    }

    function duration() { return isFinite(audio.duration) && audio.duration > 0 ? audio.duration : fallbackDur; }
    function render() {
      var d = duration();
      var cur = audio.currentTime || 0;
      var pct = d > 0 ? Math.min(1, cur / d) : 0;
      timeEl.textContent = fmt(cur) + ' / ' + fmt(d);
      wave.setAttribute('aria-valuemax', String(Math.round(d)));
      wave.setAttribute('aria-valuenow', String(Math.round(cur)));
      wave.setAttribute('aria-valuetext', fmt(cur));
      var played = Math.round(pct * BAR_COUNT);
      for (var j = 0; j < BAR_COUNT; j++) {
        if (j < played) bars[j].classList.add('is-played');
        else bars[j].classList.remove('is-played');
      }
    }
    function setPlaying(on) {
      root.classList.toggle('is-playing', on);
      playBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
      playBtn.setAttribute('aria-label', on ? 'Pause episode' : 'Play episode');
    }
    function seekTo(ratio) {
      var d = duration();
      if (d <= 0) return;
      ratio = Math.max(0, Math.min(1, ratio));
      audio.currentTime = ratio * d;
      render();
    }
    function seekFromEvent(ev) {
      var rect = wave.getBoundingClientRect();
      if (!rect.width) return;
      seekTo((ev.clientX - rect.left) / rect.width);
    }

    playBtn.addEventListener('click', function () {
      if (audio.paused) {
        Array.prototype.forEach.call(document.querySelectorAll('.bd-podcast-audio'), function (other) {
          if (other !== audio && !other.paused) {
            other.pause();
            var o = other.closest('.bd-podcast');
            if (o) { o.classList.remove('is-playing'); var b = o.querySelector('.bd-podcast-play'); if (b) { b.setAttribute('aria-pressed', 'false'); b.setAttribute('aria-label', 'Play episode'); } }
          }
        });
        var p = audio.play();
        if (p && p.catch) p.catch(function () { setPlaying(false); });
      } else {
        audio.pause();
      }
    });
    audio.addEventListener('play', function () { setPlaying(true); });
    audio.addEventListener('pause', function () { setPlaying(false); });
    audio.addEventListener('ended', function () { setPlaying(false); render(); });
    audio.addEventListener('loadedmetadata', render);
    audio.addEventListener('durationchange', render);
    audio.addEventListener('timeupdate', render);
    audio.addEventListener('error', function () {
      timeEl.textContent = 'Audio unavailable';
    });

    wave.addEventListener('click', seekFromEvent);
    wave.addEventListener('keydown', function (ev) {
      var d = duration();
      if (ev.key === 'ArrowLeft') { audio.currentTime = Math.max(0, audio.currentTime - 5); ev.preventDefault(); }
      else if (ev.key === 'ArrowRight') { audio.currentTime = Math.min(d || 0, audio.currentTime + 5); ev.preventDefault(); }
      else if (ev.key === 'Home') { audio.currentTime = 0; ev.preventDefault(); }
      else if (ev.key === 'End') { audio.currentTime = d; ev.preventDefault(); }
      else if (ev.key === ' ' || ev.key === 'Enter') { playBtn.click(); ev.preventDefault(); }
    });

    if (shareBtn) {
      shareBtn.addEventListener('click', function () {
        var url = root.getAttribute('data-share-url') || window.location.href;
        var title = (titleEl ? titleEl.textContent : '') || document.title;
        function copied() {
          var old = shareBtn.textContent;
          shareBtn.textContent = 'Link copied';
          shareBtn.disabled = true;
          setTimeout(function () { shareBtn.textContent = old; shareBtn.disabled = false; }, 1600);
        }
        if (navigator.share) {
          navigator.share({ title: title, url: url }).catch(function () {});
        } else if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(url).then(copied, function () { window.prompt('Copy this link', url); });
        } else {
          window.prompt('Copy this link', url);
        }
      });
    }
    if (descBtn && descEl) {
      descBtn.addEventListener('click', function () {
        var open = descEl.hidden;
        descEl.hidden = !open;
        descBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
      });
    }
    render();
  });
})();
