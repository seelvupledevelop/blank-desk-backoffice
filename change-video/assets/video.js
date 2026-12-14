/* A film in a story: one click opens it in a popup. The popup is built on the
   first click, so a page holds no film until a reader asks for one. No
   library. The key Esc, a click on the dark place and the close button all
   close it, and the keyboard goes back to the card. */
(function () {
	'use strict';

	var words = window.changeVideoWords || { close: 'Close', play: 'Play the video' };
	var popup = null;
	var last = null;
	var watch = null;

	function close() {
		if (!popup) {
			return;
		}

		if (popup.parentNode) {
			popup.parentNode.removeChild(popup);
		}

		popup = null;

		if (watch) {
			window.clearInterval(watch);
			watch = null;
		}

		document.body.classList.remove('change-video-open');

		if (last && last.focus) {
			last.focus();
		}
	}

	function open(link) {
		var src = link.getAttribute('data-change-video-src');

		if (!src) {
			return;
		}

		close();

		var title = link.getAttribute('data-change-video-title') || words.play;

		last = link;
		popup = document.createElement('div');
		popup.className = 'change-video__popup';
		popup.setAttribute('role', 'dialog');
		popup.setAttribute('aria-modal', 'true');
		popup.setAttribute('aria-label', title);

		var box = document.createElement('div');
		box.className = 'change-video__box';

		var player = document.createElement('div');
		player.className = 'change-video__player';

		var frame = document.createElement('iframe');
		frame.src = src;
		frame.title = title;
		frame.setAttribute('allow', 'autoplay; fullscreen; picture-in-picture; encrypted-media');
		frame.setAttribute('allowfullscreen', '');
		frame.setAttribute('referrerpolicy', 'strict-origin-when-cross-origin');

		var button = document.createElement('button');
		button.type = 'button';
		button.className = 'change-video__close';
		button.setAttribute('aria-label', words.close);

		/* The close button comes first in the page, so the key Tab walks from
		   it into the film. A film that is reached this way takes the keys, and
		   a reader with no mouse can use the film controls. */
		player.appendChild(frame);
		box.appendChild(button);
		box.appendChild(player);
		popup.appendChild(box);
		document.body.appendChild(popup);
		document.body.classList.add('change-video-open');
		button.focus();

		/* The keys stay in the popup. A film is its own page, so it does not
		   report that the keys left it; a small watch keeps the focus on the
		   close button when the keys go back to the page behind. */
		if (watch) {
			window.clearInterval(watch);
		}

		watch = window.setInterval(function () {
			if (!popup || !document.body.contains(popup)) {
				window.clearInterval(watch);
				watch = null;
				return;
			}

			var active = document.activeElement;

			if (active && (popup.contains(active) || active === popup)) {
				return;
			}

			var back = popup.querySelector('.change-video__close');

			if (back) {
				back.focus();
			}
		}, 200);

		popup.addEventListener('click', function (event) {
			if (event.target === popup) {
				close();
			}
		});

		button.addEventListener('click', close);
	}

	/* A film inside the page: the picture becomes the player, in the same
	   place. Nothing moves and no popup opens. */
	function play(link) {
		var src = link.getAttribute('data-change-video-inline-src');
		var holder = link.parentNode;

		if (!src || !holder) {
			return;
		}

		var frame = document.createElement('iframe');
		frame.className = 'change-video-inline__frame';
		frame.src = src;
		frame.title = link.getAttribute('data-change-video-inline-title') || words.play;
		frame.setAttribute('allow', 'autoplay; fullscreen; picture-in-picture; encrypted-media');
		frame.setAttribute('allowfullscreen', '');
		frame.setAttribute('referrerpolicy', 'strict-origin-when-cross-origin');
		holder.replaceChild(frame, link);
		frame.focus();
	}

	/* A picture of a film can be missing. The small picture is printed on the
	   card as a second address, and it is used when the first one fails. */
	document.addEventListener(
		'error',
		function (event) {
			var img = event.target;

			if (!img || !img.getAttribute) {
				return;
			}

			var fallback = img.getAttribute('data-change-video-fallback');

			if (!fallback || '1' === img.getAttribute('data-change-video-failed')) {
				return;
			}

			img.setAttribute('data-change-video-failed', '1');
			img.src = fallback;
		},
		true
	);

	document.addEventListener('click', function (event) {
		var target = event.target;

		if (!target || !target.closest) {
			return;
		}

		var link = target.closest('[data-change-video-src]');

		if (link) {
			event.preventDefault();
			open(link);
			return;
		}

		var inline = target.closest('[data-change-video-inline-src]');

		if (inline) {
			event.preventDefault();
			play(inline);
		}
	});

	document.addEventListener('keydown', function (event) {
		if (!popup) {
			return;
		}

		if (event.key === 'Escape' || event.key === 'Esc') {
			event.preventDefault();
			close();
		}
	});
})();
