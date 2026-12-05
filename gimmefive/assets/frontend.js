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
			track.scrollBy({ left: dir * step, behavior: 'smooth' });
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
			}
		}
	});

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
		body.append('limit', btn.getAttribute('data-limit') || '9');
		body.append('min_rating', btn.getAttribute('data-min-rating') || '1');
		body.append('keyword', btn.getAttribute('data-keyword') || '');
		body.append('sort', btn.getAttribute('data-sort') || 'newest');
		body.append('show_avatars', btn.getAttribute('data-show-avatars') || '1');
		body.append('excerpt_limit', btn.getAttribute('data-excerpt-limit') || '160');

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
