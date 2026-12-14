/* The advertising islands: a video plays only when it is in view. A reader who
   asked for less motion keeps the poster picture. No library. */
(function () {
	'use strict';

	var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

	function frame(place) {
		if (!('IntersectionObserver' in window)) {
			place.forEach(start);
			return;
		}

		var watcher = new IntersectionObserver(function (entries) {
			entries.forEach(function (entry) {
				if (entry.isIntersecting) {
					start(entry.target);
				} else {
					stop(entry.target);
				}
			});
		}, { rootMargin: '200px 0px', threshold: 0.01 });

		place.forEach(function (node) {
			watcher.observe(node);
		});
	}

	function start(node) {
		var video = node.querySelector('[data-change-island-video]');

		if (video && !reduced) {
			video.muted = true;

			var play = video.play();

			if (play && play.catch) {
				play.catch(function () {});
			}

			var island = node.closest('.change-advert') || node;
			island.classList.add('is-playing');
		}

		var box = node.querySelector('[data-change-island-embed]');

		if (box && !reduced && !box.querySelector('iframe')) {
			var embed = document.createElement('iframe');

			embed.src = box.getAttribute('data-change-island-embed');
			embed.title = 'Advertisement';
			embed.setAttribute('frameborder', '0');
			embed.setAttribute('allow', 'autoplay; fullscreen; picture-in-picture');
			embed.setAttribute('tabindex', '-1');
			embed.setAttribute('aria-hidden', 'true');
			box.appendChild(embed);
			box.style.backgroundImage = 'none';
		}
	}

	function stop(node) {
		var video = node.querySelector('[data-change-island-video]');

		if (video && !video.paused) {
			video.pause();
		}
	}

	function poster(node) {
		var box = node.querySelector('[data-change-island-embed]');

		if (box) {
			var picture = box.getAttribute('data-change-island-poster');

			if (picture) {
				box.style.backgroundImage = 'url("' + picture + '")';
			}
		}
	}

	function ready() {
		var islands = document.querySelectorAll('.change-advert, .change-advert-skin');

		if (!islands.length) {
			return;
		}

		Array.prototype.forEach.call(islands, poster);
		frame(Array.prototype.slice.call(islands));
	}

	if ('loading' === document.readyState) {
		document.addEventListener('DOMContentLoaded', ready);
	} else {
		ready();
	}
}());
