/* Blank Desk Grid Elements: carousel arrows, dots, keyboard, loop and autoplay. */
(function () {
  'use strict';

  function initCarousel(root) {
    if (root.dataset.bdgReady === '1') return;
    root.dataset.bdgReady = '1';
    var track = root.querySelector('.bdg-carousel__track');
    var prev = root.querySelector('.bdg-carousel__btn--prev');
    var next = root.querySelector('.bdg-carousel__btn--next');
    var dotsBox = root.querySelector('.bdg-carousel__dots');
    if (!track) return;

    var slides = Array.prototype.slice.call(track.querySelectorAll('.bdg-carousel__slide'));
    var loop = root.dataset.loop !== '0';
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var behavior = reduce ? 'auto' : 'smooth';

    function step() {
      var slide = slides[0];
      return slide ? slide.getBoundingClientRect().width + 16 : 240;
    }

    function currentIndex() {
      var left = track.scrollLeft;
      var best = 0;
      var min = Infinity;
      slides.forEach(function (slide, i) {
        var d = Math.abs(slide.offsetLeft - track.offsetLeft - left);
        if (d < min) { min = d; best = i; }
      });
      return best;
    }

    function toIndex(i) {
      var slide = slides[i];
      if (!slide) return;
      var left = slide.offsetLeft - track.offsetLeft;
      if (loop) {
        if (i === slides.length - 1) {
          track.scrollTo({ left: track.scrollWidth - track.clientWidth, behavior: behavior });
          return;
        }
      }
      track.scrollTo({ left: left, behavior: behavior });
    }

    function go(dir) {
      var max = track.scrollWidth - track.clientWidth;
      var target = track.scrollLeft + dir * step();
      if (dir > 0 && target > max + 2) {
        if (loop) target = 0;
        else target = max;
      }
      if (dir < 0 && target < -2) {
        if (loop) target = max;
        else target = 0;
      }
      track.scrollTo({ left: target, behavior: behavior });
    }

    if (slides.length > 1) {
      if (prev) prev.addEventListener('click', function () { go(-1); });
      if (next) next.addEventListener('click', function () { go(1); });
      track.addEventListener('keydown', function (e) {
        if (e.key === 'ArrowLeft') { e.preventDefault(); go(-1); }
        if (e.key === 'ArrowRight') { e.preventDefault(); go(1); }
      });
      track.setAttribute('role', 'region');
      track.setAttribute('aria-label', 'Stories carousel. Use the arrow keys to move.');
    }

    if (dotsBox && slides.length > 1) {
      dotsBox.setAttribute('aria-hidden', 'false');
      var dots = slides.map(function (_, i) {
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'bdg-carousel__dot' + (i === 0 ? ' is-active' : '');
        b.setAttribute('aria-label', 'Go to story ' + (i + 1));
        b.addEventListener('click', function () { toIndex(i); });
        dotsBox.appendChild(b);
        return b;
      });
      function mark() {
        var idx = currentIndex();
        dots.forEach(function (d, i) { d.classList.toggle('is-active', i === idx); });
      }
      var markLater = function () { window.clearTimeout(mark.t); mark.t = window.setTimeout(mark, 80); };
      track.addEventListener('scroll', markLater, { passive: true });
    }

    if (root.dataset.autoplay === '1' && !reduce && slides.length > 1) {
      var paused = false;
      root.addEventListener('mouseenter', function () { paused = true; });
      root.addEventListener('mouseleave', function () { paused = false; });
      root.addEventListener('focusin', function () { paused = true; });
      root.addEventListener('focusout', function () { paused = false; });
      window.setInterval(function () {
        if (!paused && document.body.contains(root)) go(1);
      }, 6000);
    }
  }

  function initAll() {
    document.querySelectorAll('.bdg-carousel').forEach(initCarousel);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initAll);
  } else {
    initAll();
  }
})();
