(function () {
	'use strict';

	// Handle Read More toggles, CSS Scroll-Snap carousel buttons, Floating Corner drawer, and Load More.
	document.addEventListener('click', function (event) {
		var readBtn = event.target.closest('.gf-read-more');
		if (readBtn) {
			var body = readBtn.closest('.gf-card-body');
			if (!body) {
				return;
			}
			var shortEl = body.querySelector('.gf-text-short');
			var fullEl = body.querySelector('.gf-text-full');
			if (!shortEl || !fullEl) {
				return;
			}
			var isExpanded = !fullEl.hidden;
			shortEl.hidden = !isExpanded;
			fullEl.hidden = isExpanded;
			// Tell screen readers whether the full text is open.
			readBtn.setAttribute('aria-expanded', isExpanded ? 'false' : 'true');
			readBtn.textContent = isExpanded
				? (readBtn.getAttribute('data-more') || 'Read more')
				: (readBtn.getAttribute('data-less') || 'Show less');
			return;
		}

		var navBtn = event.target.closest('.gf-nav-btn');
		if (navBtn) {
			var shell = navBtn.closest('.gf-carousel-shell');
			var track = shell ? shell.querySelector('.gf-track') : null;
			if (!track) {
				return;
			}
			var firstCard = track.querySelector('.gf-card');
			var step = firstCard ? (firstCard.getBoundingClientRect().width + 16) : 300;
			var dir = navBtn.classList.contains('gf-nav-prev') ? -1 : 1;
			track.scrollBy({ left: dir * step, behavior: scrollBehavior() });
			return;
		}

		// A dot scrolls the carousel to its group of cards.
		var dot = event.target.closest('.gf-dot');
		if (dot) {
			var dotWrap = dot.closest('.gf-wrap');
			var dotTrack = dotWrap ? dotWrap.querySelector('.gf-track') : null;
			var cards = dotTrack ? dotTrack.querySelectorAll('.gf-card') : [];
			var target = cards[parseInt(dot.getAttribute('data-index') || '0', 10)];
			if (dotTrack && target) {
				dotTrack.scrollTo({ left: target.offsetLeft - dotTrack.firstElementChild.offsetLeft, behavior: scrollBehavior() });
			}
			return;
		}

		var loadBtn = event.target.closest('.gf-load-more-btn');
		if (loadBtn) {
			handleLoadMore(loadBtn);
			return;
		}

		var pill = event.target.closest('.gf-floating-pill');
		if (pill) {
			var wrap = pill.closest('.gf-floating');
			var drawer = wrap ? wrap.querySelector('.gf-floating-drawer') : null;
			if (!drawer) {
				return;
			}
			var open = drawer.hidden;
			drawer.hidden = !open;
			pill.setAttribute('aria-expanded', open ? 'true' : 'false');
			// Move keyboard focus into the drawer when it opens, so Tab continues inside it.
			if (open) {
				var firstBtn = drawer.querySelector('.gf-floating-close');
				if (firstBtn) {
					firstBtn.focus();
				}
			}
			return;
		}

		var closeBtn = event.target.closest('.gf-floating-close');
		if (closeBtn) {
			var floatWrap = closeBtn.closest('.gf-floating');
			var floatDrawer = floatWrap ? floatWrap.querySelector('.gf-floating-drawer') : null;
			var floatPill = floatWrap ? floatWrap.querySelector('.gf-floating-pill') : null;
			if (floatDrawer) {
				floatDrawer.hidden = true;
			}
			if (floatPill) {
				floatPill.setAttribute('aria-expanded', 'false');
				floatPill.focus();
			}
		}
	});

	// Escape closes the floating reviews drawer and puts focus back on its button.
	document.addEventListener('keydown', function (event) {
		if (event.key !== 'Escape') {
			return;
		}
		var openDrawers = document.querySelectorAll('.gf-floating-drawer:not([hidden])');
		Array.prototype.forEach.call(openDrawers, function (drawer) {
			drawer.hidden = true;
			var wrap = drawer.closest('.gf-floating');
			var pill = wrap ? wrap.querySelector('.gf-floating-pill') : null;
			if (pill) {
				pill.setAttribute('aria-expanded', 'false');
				pill.focus();
			}
		});
	});

	// Smooth scrolling, unless the visitor asked their device for less motion.
	function scrollBehavior() {
		var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
		return reduce ? 'auto' : 'smooth';
	}

	// Fill in a placeholder label such as "Reviews %1$d to %2$d of %3$d".
	function fillLabel(label, values) {
		return String(label || '').replace(/%(\d)\$d/g, function (all, n) {
			return String(values[parseInt(n, 10) - 1]);
		});
	}

	// Work out how many cards fit, then update the arrows, dots and counter for one carousel.
	function updateCarousel(wrap, rebuild) {
		var track = wrap.querySelector('.gf-track');
		if (!track) {
			return;
		}
		var cards = track.querySelectorAll('.gf-card');
		var total = cards.length;
		if (!total) {
			return;
		}
		var cardWidth = cards[0].getBoundingClientRect().width + 16;
		var perView = Math.max(1, Math.round((track.clientWidth + 16) / cardWidth));
		var first = Math.min(total - 1, Math.max(0, Math.round(track.scrollLeft / cardWidth)));
		var atEnd = track.scrollLeft + track.clientWidth >= track.scrollWidth - 2;
		if (atEnd) {
			first = Math.max(0, total - perView);
		}
		var last = Math.min(total, first + perView);

		// Arrows are switched off at the first and last card.
		var prev = wrap.querySelector('.gf-nav-prev');
		var next = wrap.querySelector('.gf-nav-next');
		if (prev) {
			prev.disabled = track.scrollLeft <= 2;
		}
		if (next) {
			next.disabled = atEnd;
		}

		// One dot per group of cards that fit on screen; rebuilt when the size changes.
		var dots = wrap.querySelector('.gf-dots');
		if (dots) {
			var groups = Math.ceil(total / perView);
			if (rebuild || dots.children.length !== groups) {
				dots.innerHTML = '';
				if (groups > 1) {
					for (var g = 0; g < groups; g++) {
						var start = g * perView;
						var btn = document.createElement('button');
						btn.type = 'button';
						btn.className = 'gf-dot';
						btn.setAttribute('data-index', String(start));
						var text = document.createElement('span');
						// In bare markup the label is the visible button text; the styled version hides it from sight.
						text.className = 'gf-dot-label gf-sr-only';
						text.textContent = fillLabel(dots.getAttribute('data-label'), [start + 1, Math.min(total, start + perView)]);
						btn.appendChild(text);
						dots.appendChild(btn);
					}
				}
			}
			var active = Math.min(groups - 1, Math.floor((first + perView - 1) / perView));
			if (atEnd) {
				active = groups - 1;
			}
			Array.prototype.forEach.call(dots.children, function (d, i) {
				if (i === active) {
					d.setAttribute('aria-current', 'true');
				} else {
					d.removeAttribute('aria-current');
				}
			});
		}

		// The counter reads, for example, "Reviews 1 to 3 of 12".
		var counter = wrap.querySelector('.gf-counter');
		if (counter) {
			counter.textContent = total > perView ? fillLabel(counter.getAttribute('data-label'), [first + 1, last, total]) : '';
		}
	}

	// Set up every carousel on the page and keep it in step with scrolling and resizing.
	function initCarousels() {
		var wraps = document.querySelectorAll('.gf-layout-carousel');
		Array.prototype.forEach.call(wraps, function (wrap) {
			var track = wrap.querySelector('.gf-track');
			if (!track || track.getAttribute('data-gf-ready')) {
				return;
			}
			track.setAttribute('data-gf-ready', '1');
			var timer = null;
			track.addEventListener('scroll', function () {
				window.clearTimeout(timer);
				timer = window.setTimeout(function () { updateCarousel(wrap, false); }, 80);
			}, { passive: true });
			if (window.ResizeObserver) {
				new window.ResizeObserver(function () { updateCarousel(wrap, true); }).observe(track);
			} else {
				window.addEventListener('resize', function () { updateCarousel(wrap, true); });
			}
			updateCarousel(wrap, true);
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initCarousels);
	} else {
		initCarousels();
	}
	// Elementor's editor adds widgets after the page loads, so carousels are set up again there.
	if (window.jQuery) {
		window.jQuery(window).on('elementor/frontend/init', function () {
			if (window.elementorFrontend && window.elementorFrontend.hooks) {
				window.elementorFrontend.hooks.addAction('frontend/element_ready/gimmefive_google_reviews.default', initCarousels);
			}
		});
	}

	// Ask the server for the next page of review cards and add them under the current ones.
	function handleLoadMore(btn) {
		var cfg = window.gimmeFiveFrontend;
		if (!cfg || !cfg.ajaxUrl) {
			return;
		}

		var wrap = btn.closest('.gf-wrap');
		var itemsGrid = wrap ? wrap.querySelector('.gf-items') : null;
		if (!itemsGrid) {
			return;
		}

		var currentPage = parseInt(btn.getAttribute('data-page') || '1', 10);
		var nextPage = currentPage + 1;
		var i18n = cfg.i18n || {};

		// Disable the button while the request runs so one click loads one page.
		btn.disabled = true;
		btn.textContent = i18n.loading || 'Loading...';

		// No nonce is sent: the endpoint serves public, cached review data.
		var body = new URLSearchParams();
		body.append('action', 'gimmefive_load_more_reviews');
		body.append('page', String(nextPage));
		// Send the signed widget settings exactly as the page printed them; the server rejects anything else.
		body.append('args', btn.getAttribute('data-args') || '');
		body.append('sig', btn.getAttribute('data-sig') || '');

		fetch(cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		})
			.then(function (r) { return r.json(); })
			.then(function (res) {
				// On a failed response, show the short error text and re-enable the button so the reader can retry.
				if (!res || !res.success || !res.data) {
					showLoadMoreError(btn, i18n);
					return;
				}
				if (res.data.html) {
					var temp = document.createElement('div');
					temp.innerHTML = res.data.html;
					var frag = document.createDocumentFragment();
					while (temp.firstChild) {
						frag.appendChild(temp.firstChild);
					}
					itemsGrid.appendChild(frag);
				}
				btn.setAttribute('data-page', String(res.data.page || nextPage));
				if (!res.data.has_more) {
					var btnWrap = btn.closest('.gf-load-more-wrap');
					if (btnWrap && btnWrap.parentNode) {
						btnWrap.parentNode.removeChild(btnWrap);
					}
				} else {
					btn.disabled = false;
					btn.textContent = i18n.loadMore || 'Load More Reviews';
				}
			})
			.catch(function () {
				// A network or parse failure gets the same error text and re-enabled button.
				showLoadMoreError(btn, i18n);
			});
	}

	// Show the localized error text on the Load More button and make it clickable again.
	function showLoadMoreError(btn, i18n) {
		btn.textContent = i18n.error || 'Could not load more reviews.';
		btn.disabled = false;
	}
})();
