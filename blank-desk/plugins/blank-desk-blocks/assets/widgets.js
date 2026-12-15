/**
 * The moving parts: the tape, the drift, the timer and the arrows.
 *
 * Plain JavaScript, no build step. The markup reads without this file: the
 * tape is a list, and the rail shows its cards. Everything stands still when
 * the reader asks for less motion.
 */
( function () {
	'use strict';

	var motion = window.matchMedia ? window.matchMedia( '(prefers-reduced-motion: reduce)' ) : null;

	function still() {
		return !!( motion && motion.matches );
	}

	function each( list, run ) {
		Array.prototype.forEach.call( list, run );
	}

	/**
	 * The tape runs with CSS. Stop it while it is far from the screen, so an
	 * old page in a background tab costs nothing.
	 */
	function tape( wrap ) {
		var track = wrap.querySelector( '.headline-ticker__track' );

		if ( ! track || ! ( 'IntersectionObserver' in window ) ) {
			return;
		}

		var watch = new IntersectionObserver( function ( entries ) {
			entries.forEach( function ( entry ) {
				wrap.classList.toggle( 'is-away', ! entry.isIntersecting );
			} );
		}, { threshold: 0 } );

		watch.observe( wrap );
	}

	/**
	 * One carousel: the arrows, the drift of the auto mode, the timer of the
	 * side mode.
	 */
	function carousel( wrap ) {
		var track = wrap.querySelector( '.latest-carousel__track' );

		if ( ! track ) {
			return;
		}

		var mode = wrap.getAttribute( 'data-carousel-mode' ) || 'arrows';
		var prev = wrap.querySelector( '[data-carousel-prev]' );
		var next = wrap.querySelector( '[data-carousel-next]' );

		function stepSize() {
			var card = track.querySelector( '.latest-card' );
			var style = window.getComputedStyle( track );
			var gap = parseFloat( style.columnGap || style.gap || 0 ) || 0;

			return card ? card.getBoundingClientRect().width + gap : Math.max( 240, track.clientWidth * 0.82 );
		}

		function sync() {
			if ( ! prev || ! next ) {
				return;
			}

			prev.disabled = track.scrollLeft <= 2;
			next.disabled = track.scrollLeft + track.clientWidth >= track.scrollWidth - 2;
		}

		function go( delta ) {
			track.scrollBy( { left: delta, behavior: still() ? 'auto' : 'smooth' } );
		}

		if ( prev ) {
			prev.addEventListener( 'click', function () {
				go( -stepSize() );
			} );
		}

		if ( next ) {
			next.addEventListener( 'click', function () {
				go( stepSize() );
			} );
		}

		track.addEventListener( 'scroll', sync, { passive: true } );
		window.addEventListener( 'resize', sync );
		sync();

		if ( 'auto' === mode ) {
			var paused = false;
			var last = 0;

			var drift = function ( now ) {
				if ( ! last ) {
					last = now;
				}

				var delta = Math.min( 48, now - last );
				last = now;

				if ( ! paused && ! still() ) {
					track.scrollLeft += delta * 0.035;

					if ( track.scrollLeft >= track.scrollWidth - track.clientWidth - 1 ) {
						track.scrollLeft = 0;
					}
				}

				window.requestAnimationFrame( drift );
			};

			wrap.addEventListener( 'mouseenter', function () {
				paused = true;
			} );
			wrap.addEventListener( 'mouseleave', function () {
				paused = false;
				last = 0;
			} );
			wrap.addEventListener( 'focusin', function () {
				paused = true;
			} );
			wrap.addEventListener( 'focusout', function () {
				paused = false;
				last = 0;
			} );

			if ( ! still() ) {
				window.requestAnimationFrame( drift );
			}
		}

		if ( 'side' === mode ) {
			var every = parseInt( wrap.getAttribute( 'data-step' ), 10 ) || 4200;
			var timer = null;
			var held = false;

			var advance = function () {
				if ( track.scrollLeft + track.clientWidth >= track.scrollWidth - 2 ) {
					track.scrollTo( { left: 0, behavior: still() ? 'auto' : 'smooth' } );
					return;
				}

				go( stepSize() );
			};

			var stop = function () {
				if ( timer ) {
					window.clearTimeout( timer );
					timer = null;
				}
			};

			var schedule = function () {
				stop();

				if ( held || still() ) {
					return;
				}

				timer = window.setTimeout( function () {
					advance();
					schedule();
				}, every );
			};

			wrap.addEventListener( 'mouseenter', function () {
				held = true;
				stop();
			} );
			wrap.addEventListener( 'mouseleave', function () {
				held = false;
				schedule();
			} );
			wrap.addEventListener( 'focusin', function () {
				held = true;
				stop();
			} );
			wrap.addEventListener( 'focusout', function ( event ) {
				if ( wrap.contains( event.relatedTarget ) ) {
					return;
				}

				held = false;
				schedule();
			} );
			wrap.addEventListener( 'click', function ( event ) {
				if ( event.target.closest( '[data-carousel-prev],[data-carousel-next]' ) ) {
					schedule();
				}
			} );

			schedule();
		}
	}

	/**
	 * The shine runs once, when the line comes into view. The class stays, so
	 * the sweep never repeats.
	 */
	function shine( line ) {
		if ( still() ) {
			return;
		}

		if ( ! ( 'IntersectionObserver' in window ) ) {
			line.classList.add( 'is-shine' );
			return;
		}

		var look = new IntersectionObserver( function ( entries ) {
			entries.forEach( function ( entry ) {
				if ( entry.isIntersecting ) {
					line.classList.add( 'is-shine' );
					look.unobserve( line );
				}
			} );
		}, { rootMargin: '0px 0px -10% 0px' } );

		look.observe( line );
	}

	/**
	 * The fade switch. The page gets cb-js first, so a page without this file
	 * keeps every block in view. A block enters once and stays.
	 */
	function fade() {
		document.body.classList.add( 'cb-js' );

		var blocks = document.querySelectorAll( '.cb--fade' );

		if ( still() || ! ( 'IntersectionObserver' in window ) ) {
			each( blocks, function ( block ) {
				block.classList.add( 'is-in' );
			} );

			return;
		}

		var look = new IntersectionObserver( function ( entries ) {
			entries.forEach( function ( entry ) {
				if ( entry.isIntersecting ) {
					entry.target.classList.add( 'is-in' );
					look.unobserve( entry.target );
				}
			} );
		}, { rootMargin: '0px 0px -8% 0px' } );

		each( blocks, function ( block ) {
			look.observe( block );
		} );
	}

	function start() {
		each( document.querySelectorAll( '[data-ticker]' ), tape );
		each( document.querySelectorAll( '[data-carousel]' ), carousel );
		each( document.querySelectorAll( '[data-shine]' ), shine );
		fade();
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
} )();
