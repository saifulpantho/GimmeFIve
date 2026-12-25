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
			// The owner's reply opens and closes together with the full text.
			var card = readBtn.closest('.gf-card');
			var replyEl = card ? card.querySelector('.gf-owner-reply[data-gf-fold]') : null;
			var hasFull = !!(shortEl && fullEl);
			if (!hasFull && !replyEl) {
				return;
			}
			var isExpanded = hasFull ? !fullEl.hidden : !replyEl.hidden;
			// Before a card opens, the other cards keep the height they have now.
			var cardBox = card ? card.closest('.gf-wrap:not(.gf-bare) .gf-items, .gf-wrap:not(.gf-bare) .gf-track') : null;
			if (cardBox && !isExpanded) {
				holdCardHeights(cardBox);
			}
			if (hasFull) {
				shortEl.hidden = !isExpanded;
				fullEl.hidden = isExpanded;
			}
			if (replyEl) {
				replyEl.hidden = isExpanded;
			}
			// Tell screen readers whether the rest is open.
			readBtn.setAttribute('aria-expanded', isExpanded ? 'false' : 'true');
			readBtn.textContent = isExpanded
				? (readBtn.getAttribute('data-more') || 'Read more')
				: (readBtn.getAttribute('data-less') || 'Show less');
			if (cardBox && !cardBox.querySelector('.gf-read-more[aria-expanded="true"]')) {
				releaseCardHeights(cardBox);
			}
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
			var step = firstCard ? (firstCard.getBoundingClientRect().width + trackGap(track)) : 300;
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

	// Keep every card at its current height, so opening one card does not stretch the cards beside it.
	function holdCardHeights(box) {
		if (box.style.alignItems === 'start') {
			return;
		}
		var cards = Array.prototype.slice.call(box.querySelectorAll('.gf-card'));
		// Measure all cards first, then change them, so one change cannot affect the next measurement.
		var heights = cards.map(function (c) { return c.getBoundingClientRect().height; });
		cards.forEach(function (c, i) { c.style.minHeight = heights[i] + 'px'; });
		box.style.alignItems = 'start';
	}

	// All cards are closed again: back to the normal equal heights.
	function releaseCardHeights(box) {
		Array.prototype.forEach.call(box.querySelectorAll('.gf-card'), function (c) { c.style.minHeight = ''; });
		box.style.alignItems = '';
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
		var gap = trackGap(track);
		var cardWidth = cards[0].getBoundingClientRect().width + gap;
		// Hidden carousels have no width yet; the resize observer runs this again once they are shown.
		if (!(cardWidth > 0)) {
			return;
		}
		// Tell the rating bar how far the cards sit from the edge, so both have the same width (2 is the track's side padding).
		var shell = track.closest('.gf-carousel-shell');
		if (shell) {
			var rail = Math.max(0, track.getBoundingClientRect().left - shell.getBoundingClientRect().left) + 2;
			wrap.style.setProperty('--gf-rail', rail + 'px');
		}
		var perView = Math.max(1, Math.round((track.clientWidth + gap) / cardWidth));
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

	// Rewrite "3 days ago" style dates when the page came from a cache that is more than a day old.
	function refreshDates(root) {
		var words = window.gimmeFiveDates || {};
		var now = Math.floor(Date.now() / 1000);
		var times = (root || document).querySelectorAll('time[data-gf-ts][data-gf-built]');
		var rtf = null;
		if (window.Intl && window.Intl.RelativeTimeFormat) {
			try {
				rtf = new window.Intl.RelativeTimeFormat(words.lang || document.documentElement.lang || undefined, { numeric: 'always' });
			} catch (e) {
				rtf = null;
			}
		}
		Array.prototype.forEach.call(times, function (el) {
			var built = parseInt(el.getAttribute('data-gf-built') || '0', 10);
			var ts = parseInt(el.getAttribute('data-gf-ts') || '0', 10);
			// Fresh pages already show the right words, so only pages built over a day ago are changed.
			if (!ts || !built || now - built < 86400) {
				return;
			}
			var text = relativeText(Math.max(0, Math.floor((now - ts) / 86400)), words, rtf);
			if (text) {
				el.textContent = text;
			}
		});
	}

	// Same steps as the plugin's PHP: today, a day ago, N days, a week ago, N weeks, a month ago, N months, a year ago, N years.
	function relativeText(days, words, rtf) {
		var count = function (n, unit) { return rtf ? rtf.format(-n, unit) : ''; };
		if (days < 1) { return words.today || ''; }
		if (days === 1) { return words.day || count(1, 'day'); }
		if (days < 7) { return count(days, 'day'); }
		if (days < 14) { return words.week || count(1, 'week'); }
		if (days < 30) { return count(Math.floor(days / 7), 'week'); }
		if (days < 60) { return words.month || count(1, 'month'); }
		if (days < 365) { return count(Math.floor(days / 30.44), 'month'); }
		if (days < 730) { return words.year || count(1, 'year'); }
		return count(Math.floor(days / 365.25), 'year');
	}

	// Run the page set-up once the page is ready: carousels, then cached dates.
	function initPage() {
		initCarousels();
		refreshDates(document);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initPage);
	} else {
		initPage();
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
		// Grey placeholder cards show where the new reviews will appear (hidden from screen readers).
		var skeletons = addSkeletons(itemsGrid, wrap);
		itemsGrid.setAttribute('aria-busy', 'true');
		var done = function () {
			removeSkeletons(skeletons);
			itemsGrid.removeAttribute('aria-busy');
		};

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
				done();
				if (!res || !res.success || !res.data) {
					showLoadMoreError(btn, i18n);
					return;
				}
				var firstNew = null;
				var added = 0;
				if (res.data.html) {
					var temp = document.createElement('div');
					temp.innerHTML = res.data.html;
					var frag = document.createDocumentFragment();
					while (temp.firstChild) {
						if (temp.firstChild.nodeType === 1 && temp.firstChild.classList.contains('gf-card')) {
							firstNew = firstNew || temp.firstChild;
							added++;
						}
						frag.appendChild(temp.firstChild);
					}
					itemsGrid.appendChild(frag);
					refreshDates(itemsGrid);
				}
				announce(wrap, added, i18n);
				// Move keyboard focus to the first new review so the reader carries on from there.
				if (firstNew) {
					firstNew.setAttribute('tabindex', '-1');
					firstNew.focus({ preventScroll: false });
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
				done();
				showLoadMoreError(btn, i18n);
			});
	}

	// Add up to three grey placeholder cards to the end of the list while the next page loads.
	function addSkeletons(itemsGrid, wrap) {
		var list = [];
		var styled = !(wrap && wrap.classList.contains('gf-bare'));
		if (!styled) {
			return list;
		}
		for (var i = 0; i < 3; i++) {
			var sk = document.createElement('div');
			sk.className = 'gf-card gf-card-skeleton';
			sk.setAttribute('aria-hidden', 'true');
			sk.innerHTML = '<span class="gf-sk-line gf-sk-line-short"></span><span class="gf-sk-line"></span><span class="gf-sk-line"></span>';
			itemsGrid.appendChild(sk);
			list.push(sk);
		}
		return list;
	}

	// Take the placeholder cards away again.
	function removeSkeletons(list) {
		list.forEach(function (sk) {
			if (sk.parentNode) {
				sk.parentNode.removeChild(sk);
			}
		});
	}

	// Tell screen reader users how many reviews were added, through a polite live region inside the widget.
	function announce(wrap, count, i18n) {
		if (!wrap || count < 1) {
			return;
		}
		var live = wrap.querySelector('.gf-live');
		if (!live) {
			live = document.createElement('span');
			live.className = 'gf-live gf-sr-only';
			live.setAttribute('role', 'status');
			live.setAttribute('aria-live', 'polite');
			// Hidden inline too, so it stays out of sight in bare markup mode without the plugin stylesheet.
			live.style.cssText = 'position:absolute;width:1px;height:1px;margin:-1px;padding:0;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0;';
			wrap.appendChild(live);
		}
		var tpl = count === 1 ? (i18n.loadedOne || '%d more review loaded.') : (i18n.loadedMany || '%d more reviews loaded.');
		live.textContent = tpl.replace('%d', String(count));
	}

	// The real gap between carousel cards (Elementor can change it); 16px when the browser cannot tell.
	function trackGap(track) {
		var gap = parseFloat(window.getComputedStyle(track).columnGap);
		return isNaN(gap) ? 16 : gap;
	}

	// Show the localized error text on the Load More button and make it clickable again.
	function showLoadMoreError(btn, i18n) {
		btn.textContent = i18n.error || 'Could not load more reviews.';
		btn.disabled = false;
	}
})();
