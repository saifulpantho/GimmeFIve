(function () {
	'use strict';

	var cfg = window.gimmeFiveAdmin || {};
	var i18n = cfg.i18n || {};

	// 1. Sync Provider switcher (inline helper, key input row, history import box) + Setup Guide <dialog>.
	var providerSelect = document.getElementById('gf-sync-provider');
	var inlineSummary = document.getElementById('gf-provider-inline-summary');
	var historyBox = document.getElementById('gf-serpapi-history-box');
	var guideDialog = document.getElementById('gf-provider-guide-dialog');
	var openGuideBtn = document.getElementById('gf-open-guide-btn');
	var closeGuideBtn = document.getElementById('gf-close-guide-btn');

	// Show the help text and key field that match the chosen review provider.
	function syncProviderUI() {
		if (!providerSelect) {
			return;
		}
		var prov = providerSelect.value;
		if (inlineSummary) {
			var txt = inlineSummary.getAttribute('data-' + prov);
			if (txt) {
				inlineSummary.textContent = txt;
			}
		}
		document.querySelectorAll('.gf-provider-key-row').forEach(function (row) {
			row.style.display = row.getAttribute('data-provider-key') === prov ? '' : 'none';
		});
		if (historyBox) {
			historyBox.style.display = prov === 'serpapi' ? '' : 'none';
		}
	}

	if (providerSelect) {
		providerSelect.addEventListener('change', syncProviderUI);
		syncProviderUI();
	}

	// Show one panel of the setup guide dialog and highlight its tab.
	function setGuidePanel(target) {
		if (!guideDialog) {
			return;
		}
		guideDialog.querySelectorAll('.gf-guide-panel').forEach(function (panel) {
			panel.hidden = panel.getAttribute('data-guide-panel') !== target;
		});
		guideDialog.querySelectorAll('.gf-guide-tab').forEach(function (tab) {
			tab.classList.toggle('button-primary', tab.getAttribute('data-guide-target') === target);
		});
	}

	if (openGuideBtn && guideDialog) {
		openGuideBtn.addEventListener('click', function () {
			var current = providerSelect ? providerSelect.value : 'serpapi';
			setGuidePanel(current === 'places' ? 'places' : 'serpapi');
			if (typeof guideDialog.showModal === 'function') {
				guideDialog.showModal();
			} else {
				guideDialog.setAttribute('open', 'open');
			}
		});
	}

	if (closeGuideBtn && guideDialog) {
		closeGuideBtn.addEventListener('click', function () {
			if (typeof guideDialog.close === 'function') {
				guideDialog.close();
			} else {
				guideDialog.removeAttribute('open');
			}
		});
	}

	if (guideDialog) {
		guideDialog.addEventListener('click', function (event) {
			if (event.target === guideDialog && typeof guideDialog.close === 'function') {
				guideDialog.close();
			}
			var tabBtn = event.target.closest('.gf-guide-tab');
			if (tabBtn) {
				setGuidePanel(tabBtn.getAttribute('data-guide-target') || 'serpapi');
			}
		});
	}

	// Read the API key typed on the page for the chosen provider, so a search works before saving.
	function getTypedApiKeyForProvider(prov) {
		var el = document.getElementById(prov === 'places' ? 'gf-places-key' : 'gf-serpapi-key');
		return el ? el.value.trim() : '';
	}

	// 2. "Find Your Business" Search & "Select & Sync" on Connection & Sync tab.
	var searchInput = document.getElementById('gf-place-search-input');
	var searchBtn = document.getElementById('gf-place-search-btn');
	var searchFeedback = document.getElementById('gf-search-feedback');
	var searchResults = document.getElementById('gf-search-results');

	// Search Google for the business name typed in the box and show the matches.
	function runPlaceSearch() {
		if (!searchInput || !searchBtn) {
			return;
		}
		var query = searchInput.value.trim();
		var prov = providerSelect ? providerSelect.value : 'serpapi';
		var apiKey = getTypedApiKeyForProvider(prov);

		searchBtn.disabled = true;
		searchBtn.textContent = i18n.searching || 'Searching...';
		if (searchFeedback) {
			searchFeedback.textContent = '';
		}
		if (searchResults) {
			searchResults.innerHTML = '';
		}

		var body = new URLSearchParams();
		body.append('action', 'gimmefive_search_places');
		body.append('nonce', cfg.searchNonce || '');
		body.append('query', query);
		body.append('provider', prov);
		if (apiKey !== '') {
			body.append('api_key', apiKey);
		}

		fetch(cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		})
			.then(function (r) { return r.json(); })
			.then(function (res) {
				var data = res && res.data ? res.data : {};
				if (searchFeedback) {
					searchFeedback.textContent = data.message || (i18n.requestError || 'Error');
				}
				if (res && res.success && Array.isArray(data.results) && searchResults) {
					renderSearchResults(data.results);
				}
			})
			.catch(function () {
				if (searchFeedback) {
					searchFeedback.textContent = i18n.requestError || 'Request failed.';
				}
			})
			.finally(function () {
				searchBtn.disabled = false;
				searchBtn.textContent = i18n.searchBtn || 'Search';
			});
	}

	// Draw the list of matching businesses, each with a Select & Sync button.
	function renderSearchResults(items) {
		if (!searchResults) {
			return;
		}
		searchResults.innerHTML = '';
		items.forEach(function (item) {
			var card = document.createElement('div');
			card.className = 'gf-search-item';

			var meta = document.createElement('div');
			meta.className = 'gf-search-meta';

			var title = document.createElement('strong');
			title.textContent = item.name || item.place_id;
			meta.appendChild(title);

			if (item.address) {
				var addr = document.createElement('div');
				addr.className = 'description';
				addr.textContent = item.address;
				meta.appendChild(addr);
			}

			if (item.rating && item.reviews) {
				var stats = document.createElement('div');
				stats.className = 'description';
				stats.textContent = item.rating + ' ★ (' + item.reviews + ')';
				meta.appendChild(stats);
			}

			var listingName = item.name || item.place_id || '';
			var selectBtn = document.createElement('button');
			selectBtn.type = 'button';
			selectBtn.className = 'button button-primary button-small gf-select-place-btn';
			selectBtn.textContent = i18n.selectSync || 'Select & Sync';
			// Name the button for screen readers so it is clear which listing it syncs.
			selectBtn.setAttribute('aria-label', (i18n.selectAndSyncFor || 'Select and sync %s').replace('%s', function () { return listingName; }));
			selectBtn.addEventListener('click', function () {
				selectAndSyncPlace(item.place_id, selectBtn);
			});

			card.appendChild(meta);
			card.appendChild(selectBtn);
			searchResults.appendChild(card);
		});
	}

	// Save the chosen business and start the first review sync for it.
	function selectAndSyncPlace(placeId, btn) {
		var prov = providerSelect ? providerSelect.value : 'serpapi';
		var apiKey = getTypedApiKeyForProvider(prov);
		var placeIdField = document.getElementById('gf-place-id');
		var feedback = document.getElementById('gf-sync-feedback');

		if (placeIdField) {
			placeIdField.value = placeId;
		}

		btn.disabled = true;
		btn.textContent = i18n.syncing || 'Syncing...';
		if (feedback) {
			feedback.textContent = '';
		}

		var body = new URLSearchParams();
		body.append('action', 'gimmefive_select_place');
		body.append('nonce', cfg.selectNonce || '');
		body.append('place_id', placeId);
		body.append('provider', prov);
		if (apiKey !== '') {
			body.append('api_key', apiKey);
		}

		fetch(cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		})
			.then(function (r) { return r.json(); })
			.then(function (res) {
				var data = res && res.data ? res.data : {};
				if (feedback) {
					feedback.textContent = data.message || (i18n.requestError || 'Error');
				}
				if (res && res.success) {
					applySyncStats(data);
					// The business details forms on this page still hold the old values, so block their Save until a reload.
					document.querySelectorAll('form.gf-business-form').forEach(function (form) {
						form.setAttribute('data-gf-stale', '1');
					});
				}
				// Offer to hide reviews saved under the previous Place ID.
				showOtherPlaceNotice(data);
			})
			.catch(function () {
				if (feedback) {
					feedback.textContent = i18n.requestError || 'Request failed.';
				}
			})
			.finally(function () {
				btn.disabled = false;
				btn.textContent = i18n.selectSync || 'Select & Sync';
			});
	}

	// Stop a business details form from saving old values after Select & Sync, and ask for a reload instead.
	document.addEventListener('submit', function (event) {
		var form = event.target;
		if (!form || !form.matches || !form.matches('form.gf-business-form[data-gf-stale="1"]')) {
			return;
		}
		event.preventDefault();
		if (!form.querySelector('.gf-bd-stale')) {
			var note = document.createElement('p');
			note.className = 'gf-bd-stale notice notice-warning inline';
			note.textContent = i18n.businessStale || 'Reload this page before you edit your business details.';
			form.insertBefore(note, form.firstChild);
		}
	}, true);

	if (searchBtn) {
		searchBtn.addEventListener('click', runPlaceSearch);
	}
	if (searchInput) {
		searchInput.addEventListener('keydown', function (event) {
			if (event.key === 'Enter') {
				event.preventDefault();
				runPlaceSearch();
			}
		});
	}

	// 3. AJAX "Sync Now" & SerpApi "Import Full History" handlers on Connection & Sync tab.
	var syncBtn = document.getElementById('gf-sync-now-btn');
	if (syncBtn) {
		syncBtn.addEventListener('click', function () {
			var feedback = document.getElementById('gf-sync-feedback');
			syncBtn.disabled = true;
			syncBtn.textContent = i18n.syncing || 'Syncing...';
			if (feedback) {
				feedback.textContent = '';
			}

			var body = new URLSearchParams();
			body.append('action', 'gimmefive_sync_now');
			body.append('nonce', cfg.syncNonce || '');

			fetch(cfg.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: body.toString()
			})
				.then(function (r) { return r.json(); })
				.then(function (res) {
					var data = res && res.data ? res.data : {};
					if (feedback) {
						feedback.textContent = data.message || (i18n.requestError || 'Error');
					}
					if (res && res.success) {
						applySyncStats(data);
					}
				})
				.catch(function () {
					if (feedback) {
						feedback.textContent = i18n.requestError || 'Request failed.';
					}
				})
				.finally(function () {
					syncBtn.disabled = false;
					syncBtn.textContent = i18n.syncNow || 'Sync Now';
				});
		});
	}

	var importHistoryBtn = document.getElementById('gf-import-history-btn');
	if (importHistoryBtn) {
		importHistoryBtn.addEventListener('click', function () {
			var pagesEl = document.getElementById('gf-history-max-pages');
			var feedback = document.getElementById('gf-sync-feedback');
			importHistoryBtn.disabled = true;
			importHistoryBtn.textContent = i18n.importing || 'Importing history...';
			if (feedback) {
				feedback.textContent = '';
			}

			var body = new URLSearchParams();
			body.append('action', 'gimmefive_serpapi_import_history');
			body.append('nonce', cfg.syncNonce || '');
			body.append('max_pages', pagesEl ? pagesEl.value : '5');

			fetch(cfg.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: body.toString()
			})
				.then(function (r) { return r.json(); })
				.then(function (res) {
					var data = res && res.data ? res.data : {};
					if (feedback) {
						feedback.textContent = data.message || (i18n.requestError || 'Error');
					}
					if (res && res.success) {
						applySyncStats(data);
					}
				})
				.catch(function () {
					if (feedback) {
						feedback.textContent = i18n.requestError || 'Request failed.';
					}
				})
				.finally(function () {
					importHistoryBtn.disabled = false;
					importHistoryBtn.textContent = i18n.importHist || 'Import Full History';
				});
		});
	}

	// Fill the stats boxes on the Connection tab with the numbers from the last sync.
	function applySyncStats(data) {
		// A dash instead of 0.0 when no reviews are counted yet.
		setText('gf-stat-rating', (parseInt(data.total_count, 10) || 0) > 0 ? (data.avg_rating || '0.0') + ' ★' : '–');
		setText('gf-stat-google-total', String(data.total_count || 0));
		setText('gf-stat-stored', String(data.stored_count || 0));
		setText('gf-stat-last-sync', (data.last_sync_at || '') + ' UTC');
		if (data.place_name) {
			setText('gf-stat-place-name', data.place_name);
		}
		var badge = document.getElementById('gf-stat-badge');
		if (badge) {
			badge.className = 'gf-pill gf-pill-success';
			badge.textContent = i18n.success || 'Success';
		}
	}

	// Show a notice with a form that POSTs to admin-post to hide reviews from another Place ID (nothing is deleted).
	function showOtherPlaceNotice(data) {
		// Remove any notice left from an earlier Select & Sync.
		var old = document.getElementById('gf-other-place-notice');
		if (old && old.parentNode) {
			old.parentNode.removeChild(old);
		}

		var count = parseInt(data.other_place_count, 10) || 0;
		var feedback = document.getElementById('gf-sync-feedback');
		if (count < 1 || !data.hide_nonce || !feedback || !feedback.parentNode) {
			return;
		}

		var box = document.createElement('div');
		box.id = 'gf-other-place-notice';
		box.className = 'notice notice-warning inline';

		var text = document.createElement('p');
		text.textContent = (i18n.otherPlaceNotice || '{count} review(s) belong to a different Place ID.').replace('{count}', function () { return String(count); });

		// Form posts the nonce-protected action; the server hides the reviews and returns to the Reviews tab.
		var form = document.createElement('form');
		form.method = 'post';
		form.action = cfg.adminPostUrl || '';

		var actionInput = document.createElement('input');
		actionInput.type = 'hidden';
		actionInput.name = 'action';
		actionInput.value = cfg.hideOtherAction || 'gimmefive_hide_other_place';

		var nonceInput = document.createElement('input');
		nonceInput.type = 'hidden';
		nonceInput.name = '_wpnonce';
		nonceInput.value = data.hide_nonce;

		var hideBtn = document.createElement('button');
		hideBtn.type = 'submit';
		hideBtn.className = 'button button-secondary';
		hideBtn.textContent = i18n.hideOther || 'Hide other-place reviews';

		form.appendChild(actionInput);
		form.appendChild(nonceInput);
		form.appendChild(hideBtn);
		box.appendChild(text);
		box.appendChild(form);
		feedback.parentNode.insertBefore(box, feedback.nextSibling);
	}

	// 3b. Resumable CSV/JSON import on the Reviews tab: the form imports one batch per request until the server reports done.
	var importForm = document.getElementById('gf-run-import-form');
	if (importForm) {
		importForm.addEventListener('submit', function (event) {
			event.preventDefault();
			runImportBatch(importForm);
		});
	}

	// Send the mapping form one batch at a time, updating the progress line, until the server reports done or an error.
	function runImportBatch(form) {
		var submitBtn = form.querySelector('button[type="submit"]');
		var progress = document.getElementById('gf-import-progress');

		// Show the error text and re-enable the button so the owner can retry.
		var reportError = function (message) {
			if (progress) {
				progress.textContent = message;
			}
			if (submitBtn) {
				submitBtn.disabled = false;
			}
		};

		if (submitBtn) {
			submitBtn.disabled = true;
		}

		// Post the same form data each time; the server keeps the cursor and the staged file token.
		var sendBatch = function () {
			var body = new URLSearchParams(new FormData(form));
			body.set('action', 'gimmefive_run_import_batch');

			fetch(cfg.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: body.toString()
			})
				.then(function (r) { return r.json(); })
				.then(function (res) {
					var data = res && res.data ? res.data : {};
					// A failed batch (including a stale token) stops the loop and goes to the catch handler.
					if (!res || !res.success) {
						throw new Error(data.message || (i18n.requestError || 'Error'));
					}

					// Last batch: reload so the final summary notice and the stored-reviews table show.
					if (data.done) {
						if (progress) {
							progress.textContent = data.message || '';
						}
						window.location.reload();
						return;
					}

					// More rows remain: show progress and request the next batch.
					if (progress) {
						progress.textContent = (i18n.importProgress || 'Processed {done} of {total} rows...')
							.replace('{done}', function () { return String(data.processed); })
							.replace('{total}', function () { return String(data.total); });
					}
					sendBatch();
				})
				.catch(function (err) {
					reportError(err && err.message ? err.message : (i18n.requestError || 'Request failed. Please try again.'));
				});
		};

		sendBatch();
	}

	// 4. AJAX "Send Test Email" & "Run Audit Check Now" handlers on Alerts tab.
	var testEmailBtn = document.getElementById('gf-send-test-email-btn');
	if (testEmailBtn) {
		testEmailBtn.addEventListener('click', function () {
			var input = document.getElementById('gf-test-email-recipient');
			var feedback = document.getElementById('gf-test-email-feedback');
			testEmailBtn.disabled = true;
			testEmailBtn.textContent = i18n.sending || 'Sending...';
			if (feedback) {
				feedback.textContent = '';
			}

			var body = new URLSearchParams();
			body.append('action', 'gimmefive_send_test_email');
			body.append('nonce', cfg.emailNonce || '');
			body.append('recipient', input ? input.value : '');

			fetch(cfg.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: body.toString()
			})
				.then(function (r) { return r.json(); })
				.then(function (res) {
					if (feedback) {
						feedback.textContent = (res && res.data && res.data.message) ? res.data.message : (i18n.requestError || 'Error');
					}
				})
				.catch(function () {
					if (feedback) {
						feedback.textContent = i18n.requestError || 'Request failed.';
					}
				})
				.finally(function () {
					testEmailBtn.disabled = false;
					testEmailBtn.textContent = i18n.sendTest || 'Send Test Email';
				});
		});
	}

	var runAuditBtn = document.getElementById('gf-run-audit-now-btn');
	if (runAuditBtn) {
		runAuditBtn.addEventListener('click', function () {
			var feedback = document.getElementById('gf-run-audit-feedback');
			runAuditBtn.disabled = true;
			runAuditBtn.textContent = i18n.runningAudit || 'Checking...';
			if (feedback) {
				feedback.textContent = '';
			}

			var body = new URLSearchParams();
			body.append('action', 'gimmefive_run_audit_now');
			body.append('nonce', cfg.auditNonce || '');

			fetch(cfg.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: body.toString()
			})
				.then(function (r) { return r.json(); })
				.then(function (res) {
					var data = res && res.data ? res.data : {};
					if (feedback) {
						feedback.textContent = data.message || (i18n.requestError || 'Error');
					}
					if (data.last_audit_at) {
						setText('gf-audit-last-run', data.last_audit_at + ' UTC');
					}
					var gapBadge = document.getElementById('gf-audit-gap-badge');
					if (gapBadge && typeof data.missing === 'number') {
						gapBadge.textContent = data.missing + ' ' + (i18n.missing || 'missing');
						gapBadge.className = 'gf-pill ' + (data.missing > 0 ? 'gf-pill-warning' : 'gf-pill-success');
					}
				})
				.catch(function () {
					if (feedback) {
						feedback.textContent = i18n.requestError || 'Request failed.';
					}
				})
				.finally(function () {
					runAuditBtn.disabled = false;
					runAuditBtn.textContent = i18n.runAudit || 'Run Audit Check Now';
				});
		});
	}

	// 5. Generic 1-Click Copy buttons across Design and Growth tabs.
	document.addEventListener('click', function (event) {
		var copyBtn = event.target.closest('.gf-copy-btn');
		if (!copyBtn) {
			return;
		}
		var targetId = copyBtn.getAttribute('data-copy-target');
		var el = targetId ? document.getElementById(targetId) : null;
		if (!el) {
			return;
		}
		var text = el.value !== undefined ? el.value : el.textContent;
		copyText(text, copyBtn);
	});

	// 6. Live Design Preview updates on Tab 3.
	var designForm = document.getElementById('gf-design-form');
	var liveBox = document.getElementById('gf-live-preview');
	if (designForm && liveBox) {
		designForm.addEventListener('input', updateLivePreview);
		designForm.addEventListener('change', updateLivePreview);
		updateLivePreview();
	}

	// Copy the Design tab's current settings onto the live preview widget.
	function updateLivePreview() {
		var wrap = liveBox ? liveBox.querySelector('.gf-wrap') : null;
		if (!wrap || !designForm) {
			return;
		}

		var themeEl = designForm.querySelector('[data-preview-prop="theme"]');
		var theme = themeEl ? themeEl.value : 'light';
		var lightOnlyVars = ['--gf-bg', '--gf-card-bg', '--gf-text'];

		designForm.querySelectorAll('[data-preview-var]').forEach(function (inp) {
			var prop = inp.getAttribute('data-preview-var');
			var unit = inp.getAttribute('data-preview-unit') || '';
			if (!prop) {
				return;
			}
			// Keep dark-mode surface & text colors consistent with server renderer (Auto starts from the light colours).
			if (theme === 'dark' && lightOnlyVars.indexOf(prop) !== -1) {
				return;
			}
			wrap.style.setProperty(prop, inp.value + unit);
		});

		// Auto is removed too, or its dark-mode rule keeps overriding the Light and Dark previews.
		wrap.classList.remove('gf-theme-light', 'gf-theme-dark', 'gf-theme-auto');
		wrap.classList.add('gf-theme-' + theme);
		if (theme === 'dark') {
			wrap.style.setProperty('--gf-bg', '#111827');
			wrap.style.setProperty('--gf-card-bg', '#1f2937');
			wrap.style.setProperty('--gf-text', '#f3f4f6');
		}
		// Empty-star colour and the Auto theme's dark set, the same values the server uses.
		wrap.style.setProperty('--gf-star-off', theme === 'dark' ? '#4b5563' : '#d1d5db');
		if (theme === 'auto') {
			wrap.style.setProperty('--gf-bg-dark', '#111827');
			wrap.style.setProperty('--gf-card-bg-dark', '#1f2937');
			wrap.style.setProperty('--gf-text-dark', '#f3f4f6');
			wrap.style.setProperty('--gf-star-off-dark', '#4b5563');
		}

		var colsEl = designForm.querySelector('[data-preview-prop="columns"]');
		if (colsEl) {
			wrap.style.setProperty('--gf-cols', colsEl.value);
		}

		// Carousel and badge need the server-rendered shell (track, nav buttons, badge markup), so the class swap only covers grid and list.
		var layoutEl = designForm.querySelector('[data-preview-prop="layout"]');
		if (layoutEl && layoutEl.value !== 'carousel' && layoutEl.value !== 'badge') {
			wrap.classList.remove('gf-layout-grid', 'gf-layout-list', 'gf-layout-carousel');
			wrap.classList.add('gf-layout-' + layoutEl.value);
		}

		// Rating box alignment: the class puts the text and button in the middle.
		var barEl = designForm.querySelector('[data-preview-prop="bar_align"]');
		if (barEl) {
			wrap.classList.toggle('gf-bar-center', barEl.value === 'center');
		}

		// "View on Google Maps" link: shown or hidden as the box is ticked.
		var mapsEl = designForm.querySelector('[data-preview-toggle="maps"]');
		var mapsLine = wrap.querySelector('.gf-maps-credit');
		if (mapsEl && mapsLine) {
			mapsLine.hidden = !mapsEl.checked;
		}

		var shadowEl = designForm.querySelector('[data-preview-toggle="shadow"]');
		if (shadowEl) {
			wrap.classList.toggle('gf-has-shadow', shadowEl.checked);
			wrap.classList.toggle('gf-no-shadow', !shadowEl.checked);
		}
	}

	// 6b. Live preview refresh on Tab 3: the server redraws the cards for the chosen layout, columns and theme.
	var previewBtn = document.getElementById('gf-preview-refresh');
	var previewNote = document.getElementById('gf-preview-note');
	var previewSpinner = previewBtn ? previewBtn.querySelector('.gf-spinner') : null;
	var previewLabel = previewBtn ? previewBtn.querySelector('.gf-preview-refresh-label') : null;
	// Latest request wins: an older, slower response must never overwrite a newer preview.
	var previewRequestId = 0;

	// Show or clear the short note under the toolbar.
	function setPreviewNote(text) {
		if (!previewNote) {
			return;
		}
		previewNote.textContent = text || '';
		previewNote.hidden = !text;
	}

	// Ask the server for fresh preview markup using the control values that are on screen right now.
	function refreshPreview() {
		if (!liveBox || !cfg.ajaxUrl) {
			return;
		}
		previewRequestId += 1;
		var requestId = previewRequestId;

		var layoutEl = designForm ? designForm.querySelector('[data-preview-prop="layout"]') : null;
		var columnsEl = designForm ? designForm.querySelector('[data-preview-prop="columns"]') : null;
		var themeEl = designForm ? designForm.querySelector('[data-preview-prop="theme"]') : null;

		var body = new URLSearchParams();
		body.append('action', 'gimmefive_preview_layout');
		body.append('nonce', cfg.previewNonce || '');
		body.append('layout', layoutEl ? layoutEl.value : '');
		body.append('columns', columnsEl ? columnsEl.value : '');
		body.append('theme', themeEl ? themeEl.value : '');

		// While the request runs: dim the box, spin, and disable the button.
		liveBox.classList.add('gf-is-loading');
		liveBox.setAttribute('aria-busy', 'true');
		if (previewSpinner) {
			previewSpinner.hidden = false;
		}
		if (previewLabel) {
			previewLabel.textContent = i18n.refreshing || 'Refreshing...';
		}
		if (previewBtn) {
			previewBtn.disabled = true;
		}
		setPreviewNote('');

		fetch(cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		})
			.then(function (r) { return r.json(); })
			.then(function (res) {
				if (requestId !== previewRequestId) {
					return;
				}
				var data = res && res.data ? res.data : {};
				// On failure the old preview stays on screen and the note explains what happened.
				if (!res || !res.success || typeof data.html !== 'string') {
					setPreviewNote(i18n.error || 'Could not refresh the preview. Try again.');
					return;
				}
				liveBox.innerHTML = data.html;
				// Redraw the colour, radius and shadow variables on the fresh markup.
				updateLivePreview();
				setPreviewNote(data.enough ? '' : (i18n.fewReviews || ''));
			})
			.catch(function () {
				if (requestId !== previewRequestId) {
					return;
				}
				setPreviewNote(i18n.error || 'Could not refresh the preview. Try again.');
			})
			.finally(function () {
				// Only the newest request may restore the toolbar state.
				if (requestId !== previewRequestId) {
					return;
				}
				liveBox.classList.remove('gf-is-loading');
				liveBox.removeAttribute('aria-busy');
				if (previewSpinner) {
					previewSpinner.hidden = true;
				}
				if (previewLabel) {
					previewLabel.textContent = i18n.refresh || 'Refresh preview';
				}
				if (previewBtn) {
					previewBtn.disabled = false;
				}
			});
	}

	if (previewBtn) {
		previewBtn.addEventListener('click', refreshPreview);
	}
	// Layout and columns change the markup, so they refresh; the theme select keeps its instant update.
	if (designForm) {
		['layout', 'columns'].forEach(function (prop) {
			var ctrl = designForm.querySelector('[data-preview-prop="' + prop + '"]');
			if (ctrl) {
				ctrl.addEventListener('change', refreshPreview);
			}
		});
	}

	// 7. Shortcode Generator on Tab 3 ([gimmefive_reviews]).
	var scOutput = document.getElementById('gf-sc-output');
	if (scOutput) {
		['gf-sc-layout', 'gf-sc-rating', 'gf-sc-limit', 'gf-sc-cols', 'gf-sc-theme', 'gf-sc-sort', 'gf-sc-load-more', 'gf-sc-keyword', 'gf-sc-class', 'gf-sc-dates', 'gf-sc-hide-empty'].forEach(function (id) {
			var ctrl = document.getElementById(id);
			if (ctrl) {
				ctrl.addEventListener('input', buildShortcode);
				ctrl.addEventListener('change', buildShortcode);
			}
		});
		// Fill the output field on page load so it matches the controls.
		buildShortcode();
	}

	// Build the shortcode from the generator fields and show it ready to copy.
	function buildShortcode() {
		var layout = val('gf-sc-layout', 'grid');
		var rating = val('gf-sc-rating', '4');
		var limit = val('gf-sc-limit', '6');
		var cols = val('gf-sc-cols', '3');
		var theme = val('gf-sc-theme', 'light');
		var sort = val('gf-sc-sort', 'newest');
		var loadMore = val('gf-sc-load-more', '0');
		var kw = val('gf-sc-keyword', '').trim();
		// Keep only letters, digits, hyphens, underscores and spaces, and at most 3 classes.
		var extraClass = val('gf-sc-class', '').trim().replace(/[^A-Za-z0-9_\- ]/g, '').split(/\s+/).filter(function (part) { return part !== ''; }).slice(0, 3).join(' ');
		var dates = val('gf-sc-dates', '');

		var parts = [
			'layout="' + layout + '"',
			'min_rating="' + rating + '"',
			'limit="' + limit + '"',
			'columns="' + cols + '"',
			'theme="' + theme + '"',
			'sort="' + sort + '"'
		];
		if (loadMore === '1' && (layout === 'grid' || layout === 'list') && sort !== 'random') {
			parts.push('load_more="1"');
		}
		if (kw !== '') {
			parts.push('keyword="' + kw.replace(/"/g, '') + '"');
		}
		if (extraClass !== '') {
			parts.push('class="' + extraClass + '"');
		}
		if (dates !== '') {
			parts.push('dates="' + dates + '"');
		}
		// Only add hide_empty when it differs from the Design tab setting.
		var hideEmpty = val('gf-sc-hide-empty', '');
		if (hideEmpty === '1' || hideEmpty === '0') {
			parts.push('hide_empty="' + hideEmpty + '"');
		}
		scOutput.value = '[gimmefive_reviews ' + parts.join(' ') + ']';
	}

	// 8. Media Uploader for Gateway Logo on Tab 5.
	var chooseLogoBtn = document.getElementById('gf-choose-logo-btn');
	var clearLogoBtn = document.getElementById('gf-clear-logo-btn');
	if (chooseLogoBtn && window.wp && window.wp.media) {
		var frame;
		chooseLogoBtn.addEventListener('click', function () {
			if (frame) {
				frame.open();
				return;
			}
			frame = window.wp.media({
				title: i18n.chooseLogo || 'Select Logo',
				button: { text: i18n.useLogo || 'Use Logo' },
				multiple: false,
				library: { type: 'image' }
			});
			frame.on('select', function () {
				var att = frame.state().get('selection').first().toJSON();
				var idInput = document.getElementById('gf-logo-id');
				var wrap = document.getElementById('gf-logo-preview-wrap');
				if (idInput) {
					idInput.value = att.id;
				}
				if (wrap) {
					wrap.innerHTML = '';
					var img = document.createElement('img');
					img.src = (att.sizes && att.sizes.medium) ? att.sizes.medium.url : att.url;
					img.style.maxHeight = '60px';
					wrap.appendChild(img);
				}
				if (clearLogoBtn) {
					clearLogoBtn.style.display = 'inline-block';
				}
			});
			frame.open();
		});
	}

	if (clearLogoBtn) {
		clearLogoBtn.addEventListener('click', function () {
			var idInput = document.getElementById('gf-logo-id');
			var wrap = document.getElementById('gf-logo-preview-wrap');
			if (idInput) {
				idInput.value = '0';
			}
			if (wrap) {
				wrap.innerHTML = '';
			}
			clearLogoBtn.style.display = 'none';
		});
	}

	// 9. Client-side SVG-to-PNG QR Download & Printable Counter Card on Tab 5.
	var pngBtn = document.getElementById('gf-download-qr-png');
	if (pngBtn) {
		pngBtn.addEventListener('click', function () {
			var svgEl = document.querySelector('#gf-qr-container svg');
			if (!svgEl) {
				// No QR image yet: say so on the button instead of doing nothing.
				flashButtonText(pngBtn, i18n.noSvg || 'The QR code is not ready yet.');
				return;
			}
			var serializer = new XMLSerializer();
			var svgStr = serializer.serializeToString(svgEl);
			var blob = new Blob([svgStr], { type: 'image/svg+xml;charset=utf-8' });
			var url = URL.createObjectURL(blob);
			var img = new Image();
			img.onload = function () {
				var size = 600;
				var canvas = document.createElement('canvas');
				canvas.width = size;
				canvas.height = size;
				var ctx = canvas.getContext('2d');
				ctx.fillStyle = '#ffffff';
				ctx.fillRect(0, 0, size, size);
				ctx.drawImage(img, 0, 0, size, size);
				URL.revokeObjectURL(url);

				var a = document.createElement('a');
				a.download = 'google-review-qr.png';
				a.href = canvas.toDataURL('image/png');
				document.body.appendChild(a);
				a.click();
				document.body.removeChild(a);
			};
			img.src = url;
		});
	}

	var printCardBtn = document.getElementById('gf-print-counter-card');
	if (printCardBtn) {
		printCardBtn.addEventListener('click', function () {
			var svgEl = document.querySelector('#gf-qr-container svg');
			if (!svgEl) {
				// No QR image yet: say so on the button instead of doing nothing.
				flashButtonText(printCardBtn, i18n.noSvg || 'The QR code is not ready yet.');
				return;
			}
			var svgMarkup = new XMLSerializer().serializeToString(svgEl);
			var bizInput = document.getElementById('gf-gw-biz');
			var shareNameEl = document.getElementById('gf-share-customer-name');
			var bizName = (bizInput && bizInput.value.trim())
				? bizInput.value.trim()
				: (shareNameEl ? (shareNameEl.getAttribute('data-business') || '') : '');
			var logoImg = document.querySelector('#gf-logo-preview-wrap img');
			var logoUrl = logoImg ? logoImg.getAttribute('src') : '';
			var gwUrl = printCardBtn.getAttribute('data-gateway-url') || '';
			var promptText = i18n.scanPrompt || 'Scan to Review Us on Google';

			// Read the real rating from the button and draw that many filled stars; no reviews yet means no stars.
			var rating = parseFloat(printCardBtn.getAttribute('data-rating') || '');
			var reviewCount = parseInt(printCardBtn.getAttribute('data-total-count') || '0', 10) || 0;
			var filledStars = Math.max(0, Math.min(5, Math.round(isNaN(rating) ? 0 : rating)));
			var starsHtml = '';
			var starIdx;
			for (starIdx = 0; starIdx < 5; starIdx++) {
				starsHtml += starIdx < filledStars ? '&#9733;' : '&#9734;';
			}

			var win = window.open('', '_blank', 'width=720,height=860');
			if (!win) {
				// Pop-up blocked: tell the owner in the nearest feedback line, or on the button.
				showMessageNear(printCardBtn, i18n.popupBlocked || 'Allow pop-ups for this site to print the card.');
				return;
			}

			var logoHtml = logoUrl
				? '<img class="card-logo" src="' + escapeHtml(logoUrl) + '" alt="" />'
				: '';

			var docHtml = '<!DOCTYPE html><html><head><meta charset="utf-8" />'
				+ '<title>' + escapeHtml(bizName || 'Google Review Counter Card') + '</title>'
				+ '<style>'
				+ '@page{size:auto;margin:15mm;}'
				+ 'body{margin:0;padding:32px;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;background:#f8fafc;color:#0f172a;display:flex;align-items:center;justify-content:center;min-height:100vh;box-sizing:border-box;-webkit-print-color-adjust:exact;print-color-adjust:exact;}'
				+ '.counter-card{width:100%;max-width:460px;background:#ffffff;border:2px solid #e2e8f0;border-radius:20px;padding:36px 28px;text-align:center;box-shadow:0 10px 30px rgba(0,0,0,0.08);}'
				+ '.card-logo{max-height:76px;max-width:220px;object-fit:contain;margin-bottom:14px;}'
				+ '.biz-name{margin:0 0 8px;font-size:24px;font-weight:800;}'
				+ '.scan-title{margin:0 0 6px;font-size:18px;font-weight:600;color:#1e293b;}'
				+ '.stars{font-size:26px;letter-spacing:4px;color:#f59e0b;margin-bottom:20px;}'
				+ '.qr-box{display:inline-block;padding:16px;border:1px solid #e2e8f0;border-radius:14px;background:#ffffff;}'
				+ '.qr-box svg{width:260px;height:260px;display:block;}'
				+ '.gw-url{margin:16px 0 0;font-size:13px;color:#475569;word-break:break-all;}'
				+ '@media print{body{background:#ffffff;padding:0;min-height:auto;}.counter-card{box-shadow:none;border-color:#cbd5e1;}}'
				+ '</style></head><body>'
				+ '<div class="counter-card">'
				+ logoHtml
				+ (bizName ? '<h1 class="biz-name">' + escapeHtml(bizName) + '</h1>' : '')
				+ '<p class="scan-title">' + escapeHtml(promptText) + '</p>'
				+ (reviewCount > 0 ? '<div class="stars" aria-label="' + filledStars + ' out of 5 stars">' + starsHtml + '</div>' : '')
				+ '<div class="qr-box">' + svgMarkup + '</div>'
				+ (gwUrl ? '<p class="gw-url">' + escapeHtml(gwUrl) + '</p>' : '')
				+ '</div>'
				+ '</body></html>';

			win.document.open();
			win.document.write(docHtml);
			win.document.close();
			win.focus();
			setTimeout(function () {
				win.print();
			}, 250);
		});
	}

	// 10. 1-Click Share Templates live formatter on Tab 5.
	var nameInput = document.getElementById('gf-share-customer-name');
	if (nameInput) {
		['gf-share-customer-name', 'gf-tpl-wa', 'gf-tpl-sms', 'gf-tpl-esub', 'gf-tpl-ebody', 'gf-gw-biz'].forEach(function (id) {
			var el = document.getElementById(id);
			if (el) {
				el.addEventListener('input', updateShareTemplates);
			}
		});
		updateShareTemplates();
	}

	// Fill the customer's name, business name and review link into the share message templates.
	function updateShareTemplates() {
		if (!nameInput) {
			return;
		}
		var customer = nameInput.value.trim() || 'there';
		var bizField = document.getElementById('gf-gw-biz');
		var business = (bizField && bizField.value.trim()) ? bizField.value.trim() : (nameInput.getAttribute('data-business') || '');
		var link = nameInput.getAttribute('data-link') || '';

		// Fill the template placeholders; function replacers keep $& and $1 in user text literal.
		function formatTpl(raw) {
			return raw
				.replace(/\{name\}/g, function () { return customer; })
				.replace(/\{business\}/g, function () { return business; })
				.replace(/\{link\}/g, function () { return link; });
		}

		var waMsg = formatTpl(val('gf-tpl-wa', ''));
		var smsMsg = formatTpl(val('gf-tpl-sms', ''));
		var emailSub = formatTpl(val('gf-tpl-esub', ''));
		var emailBody = formatTpl(val('gf-tpl-ebody', ''));

		var waOut = document.getElementById('gf-share-wa-out');
		var smsOut = document.getElementById('gf-share-sms-out');
		var emailOut = document.getElementById('gf-share-email-out');
		var waLaunch = document.getElementById('gf-wa-launch');

		if (waOut) {
			waOut.value = waMsg;
		}
		if (smsOut) {
			smsOut.value = smsMsg;
		}
		if (emailOut) {
			emailOut.value = 'Subject: ' + emailSub + '\n\n' + emailBody;
		}
		if (waLaunch) {
			waLaunch.href = 'https://wa.me/?text=' + encodeURIComponent(waMsg);
		}
	}

	// Copy text to the clipboard and show Copied or Copy failed on the button.
	function copyText(text, btn) {
		var orig = btn.textContent;
		// Show Copied on the button for a moment, then put its label back.
		var done = function () {
			btn.textContent = i18n.copied || 'Copied!';
			setTimeout(function () { btn.textContent = orig; }, 1600);
		};
		// Say plainly on the button that the copy did not work, then put the label back.
		var failed = function () {
			btn.textContent = i18n.copyFailed || 'Copy failed. Please copy by hand.';
			setTimeout(function () { btn.textContent = orig; }, 3000);
		};
		if (navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(text).then(done, failed);
		} else {
			var copied = false;
			var tmp = document.createElement('textarea');
			tmp.value = text;
			document.body.appendChild(tmp);
			tmp.select();
			try {
				copied = document.execCommand('copy');
			} catch (err) {
				copied = false;
			}
			document.body.removeChild(tmp);
			if (copied) {
				done();
			} else {
				failed();
			}
		}
	}

	// Escape text so it can go safely into HTML.
	function escapeHtml(str) {
		return String(str)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#039;');
	}

	// Set the text of the element with this id, if it exists.
	function setText(id, txt) {
		var el = document.getElementById(id);
		if (el) {
			el.textContent = txt;
		}
	}

	// Read the value of the field with this id, or the fallback when it is missing.
	function val(id, fallback) {
		var el = document.getElementById(id);
		return el ? el.value : fallback;
	}

	// 9. "Copy prompt" button on Tab 1: copies the read-only AI prompt and shows a short confirmation label.
	var aiCopyBtn = document.getElementById('gf-ai-copy-prompt-btn');
	var aiPromptBox = document.getElementById('gf-ai-prompt');
	if (aiCopyBtn && aiPromptBox) {
		aiCopyBtn.addEventListener('click', function () {
			copyPromptText(aiPromptBox.value, aiCopyBtn, aiPromptBox);
		});
	}

	// Copy text with the Clipboard API; if that is missing or fails, select the textarea and use execCommand.
	function copyPromptText(text, btn, box) {
		var orig = btn.textContent;
		var copiedLabel = btn.getAttribute('data-copied') || 'Copied';

		// Swap the button label to the translated "copied" text, then restore it after a short delay.
		var done = function () {
			btn.textContent = copiedLabel;
			setTimeout(function () { btn.textContent = orig; }, 1600);
		};

		// Fallback: select the whole textarea and run the legacy copy command.
		var fallback = function () {
			box.focus();
			box.select();
			var copied = false;
			try {
				copied = document.execCommand('copy');
			} catch (err) {
				copied = false;
			}
			if (copied) {
				done();
				return;
			}
			// Say plainly on the button that the copy did not work, then restore the label.
			btn.textContent = i18n.copyFailed || 'Copy failed. Please copy by hand.';
			setTimeout(function () { btn.textContent = orig; }, 3000);
		};

		if (navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(text).then(done, fallback);
		} else {
			fallback();
		}
	}

	// 10. Reviewer photo on the Reviews tab: pick from the Media Library, preview it, or remove it.
	var avatarChooseBtn = document.getElementById('gf-avatar-choose');
	var avatarRemoveBtn = document.getElementById('gf-avatar-remove');
	var avatarUrlInput = document.getElementById('gf-avatar-url');
	var avatarPreview = document.getElementById('gf-avatar-preview');
	var avatarFrame = null;

	// Show the given photo URL in the preview, or hide the preview when the URL is empty.
	function setAvatarPreview(url) {
		if (!avatarPreview) {
			return;
		}
		if (url) {
			avatarPreview.src = url;
			avatarPreview.hidden = false;
		} else {
			avatarPreview.removeAttribute('src');
			avatarPreview.hidden = true;
		}
	}

	// Open the Media Library picker (one frame, created on first click) and store the chosen image URL.
	if (avatarChooseBtn && window.wp && window.wp.media) {
		avatarChooseBtn.addEventListener('click', function () {
			if (!avatarFrame) {
				avatarFrame = window.wp.media({
					title: i18n.chooseAvatar || 'Choose reviewer photo',
					library: { type: 'image' },
					multiple: false
				});
				// On select: prefer the thumbnail size when WordPress made one, otherwise use the full URL.
				avatarFrame.on('select', function () {
					var att = avatarFrame.state().get('selection').first().toJSON();
					var url = (att.sizes && att.sizes.thumbnail) ? att.sizes.thumbnail.url : att.url;
					if (avatarUrlInput) {
						avatarUrlInput.value = url;
					}
					setAvatarPreview(url);
				});
			}
			avatarFrame.open();
		});
	}

	// Clear the stored photo URL and hide the preview when the Remove button is clicked.
	if (avatarRemoveBtn) {
		avatarRemoveBtn.addEventListener('click', function () {
			if (avatarUrlInput) {
				avatarUrlInput.value = '';
			}
			setAvatarPreview('');
		});
	}

	// 11. Type-to-confirm forms: the submit button stays disabled until the typed word matches exactly.
	document.querySelectorAll('form[data-gf-confirm-word]').forEach(function (form) {
		var word = form.getAttribute('data-gf-confirm-word') || '';
		var input = form.querySelector('.gf-confirm-input');
		var submit = form.querySelector('.gf-confirm-submit');
		if (!input || !submit) {
			return;
		}
		// Keep the button in step with the typed text (the word must match letter for letter).
		var syncConfirmState = function () {
			submit.disabled = input.value.trim() !== word;
		};
		input.addEventListener('input', syncConfirmState);
		input.addEventListener('change', syncConfirmState);
		form.addEventListener('submit', function (event) {
			if (input.value.trim() !== word) {
				event.preventDefault();
				submit.title = i18n.confirmWordMismatch || 'Type the word exactly to continue.';
				return;
			}
			submit.removeAttribute('title');
		});
		syncConfirmState();
	});

	// 11b. The hex code shown next to each colour picker follows the picker (Reset fires input too).
	document.addEventListener('input', function (event) {
		var picker = event.target;
		if (!picker || !picker.matches || !picker.matches('.gf-color-row input[type=color]')) {
			return;
		}
		var box = picker.closest('.gf-color-row > div');
		var code = box ? box.querySelector('code') : null;
		if (code) {
			code.textContent = picker.value;
		}
	});

	// 12. Colour reset buttons put the saved default colour back and redraw the live preview.
	document.addEventListener('click', function (event) {
		var resetBtn = event.target.closest('.gf-color-reset');
		if (!resetBtn) {
			return;
		}
		event.preventDefault();
		var box = resetBtn.closest('label') || resetBtn.closest('td, div');
		var colorInput = box ? box.querySelector('input[type=color], input.wp-color-picker, input[type=text]') : null;
		if (!colorInput) {
			return;
		}
		colorInput.value = resetBtn.getAttribute('data-reset-color') || '';
		// Fire both events so the design live preview picks the default colour up.
		colorInput.dispatchEvent(new Event('input', { bubbles: true }));
		colorInput.dispatchEvent(new Event('change', { bubbles: true }));
	});

	// Show a short plain-text message on a button, then put its own label back after 3 seconds.
	function flashButtonText(btn, message) {
		if (!btn) {
			return;
		}
		var orig = btn.getAttribute('data-gf-orig-label') || btn.textContent;
		btn.setAttribute('data-gf-orig-label', orig);
		btn.textContent = message;
		setTimeout(function () { btn.textContent = orig; }, 3000);
	}

	// Show the message in the nearest feedback line, or on the button when there is none.
	function showMessageNear(btn, message) {
		var panel = btn.closest('.gf-qr-panel, .gf-card-box');
		var line = panel ? panel.querySelector('.gf-qr-feedback, .gf-sync-feedback, .gf-feedback') : null;
		if (line) {
			line.textContent = message;
			setTimeout(function () { line.textContent = ''; }, 3000);
			return;
		}
		flashButtonText(btn, message);
	}

	// 13. Collapsible sections: open the one the URL hash or an in-page "#gf-section-" link points at.
	function openSectionFromHash() {
		var hash = window.location.hash || '';
		if (hash.indexOf('#gf-section-') !== 0) {
			return;
		}
		var el = document.getElementById(hash.slice(1));
		if (!el || el.tagName.toLowerCase() !== 'details') {
			return;
		}
		el.open = true;
		el.scrollIntoView(true);
	}

	// Run on page load (a redirect can carry the hash) and whenever the address hash changes.
	window.addEventListener('DOMContentLoaded', openSectionFromHash);
	window.addEventListener('hashchange', openSectionFromHash);

	// A link such as "Change business" (#gf-section-fix) opens the target section; the browser still scrolls.
	document.addEventListener('click', function (event) {
		var link = event.target.closest('a[href^="#gf-section-"]');
		if (!link) {
			return;
		}
		var hash = link.getAttribute('href') || '';
		var el = document.getElementById(hash.slice(1));
		if (el && el.tagName.toLowerCase() === 'details') {
			el.open = true;
		}
	});
	// Business details list: the pen opens one row for editing, Cancel or Escape puts the saved value back.
	function gfInitBusinessList() {
		var forms = document.querySelectorAll('.gf-bd');
		Array.prototype.forEach.call(forms, function (form) {
			form.classList.add('gf-bd-js');
		});
	}
	// Closes a row's edit box and restores the value the page was loaded with.
	function gfCloseBusinessRow(row) {
		var input = row.querySelector('.gf-bd-edit input');
		if (input) {
			input.value = input.defaultValue;
		}
		row.classList.remove('is-editing');
	}
	gfInitBusinessList();
	document.addEventListener('DOMContentLoaded', gfInitBusinessList);
	document.addEventListener('click', function (event) {
		var pen = event.target.closest('[data-gf-bd-edit]');
		var cancel = event.target.closest('[data-gf-bd-cancel]');
		if (pen) {
			var row = pen.closest('[data-gf-bd-row]');
			var input = row ? row.querySelector('.gf-bd-edit input') : null;
			if (row) {
				row.classList.add('is-editing');
			}
			if (input) {
				input.focus();
				input.select();
			}
		} else if (cancel) {
			var openRow = cancel.closest('[data-gf-bd-row]');
			if (openRow) {
				gfCloseBusinessRow(openRow);
			}
		}
	});
	document.addEventListener('keydown', function (event) {
		if ('Escape' !== event.key) {
			return;
		}
		var openRow = event.target.closest ? event.target.closest('[data-gf-bd-row].is-editing') : null;
		if (openRow) {
			gfCloseBusinessRow(openRow);
		}
	});

	// Tiny copy buttons: copy the value saved in the button's data-gf-copy attribute and show a short tick.
	document.addEventListener('click', function (event) {
		var btn = event.target.closest('.gf-copy-btn');
		if (!btn) {
			return;
		}
		var text = btn.getAttribute('data-gf-copy') || '';
		if (!text) {
			return;
		}

		// Show the green tick for a moment so the click feels answered.
		function showCopied() {
			btn.classList.add('gf-copied');
			window.setTimeout(function () {
				btn.classList.remove('gf-copied');
			}, 1500);
		}

		// Older browsers and non-secure pages: copy through a hidden text box instead.
		function fallbackCopy() {
			var box = document.createElement('textarea');
			box.value = text;
			box.setAttribute('readonly', '');
			box.style.position = 'fixed';
			box.style.opacity = '0';
			document.body.appendChild(box);
			box.select();
			try {
				if (document.execCommand('copy')) {
					showCopied();
				}
			} catch (e) {
				// Nothing else to try; the value can still be selected by hand.
			}
			document.body.removeChild(box);
		}

		if (navigator.clipboard && window.isSecureContext) {
			navigator.clipboard.writeText(text).then(showCopied, fallbackCopy);
		} else {
			fallbackCopy();
		}
	});

	// Reviews tab: the Add and Import buttons open their section below the list and scroll to it.
	function openSection(id) {
		var box = document.getElementById(id);
		if (box && box.tagName === 'DETAILS') {
			box.open = true;
			box.scrollIntoView({ block: 'start' });
		}
	}
	document.addEventListener('click', function (e) {
		var link = e.target.closest ? e.target.closest('[data-gf-open]') : null;
		if (!link) {
			return;
		}
		e.preventDefault();
		openSection(link.getAttribute('data-gf-open'));
	});
	// Opening the page with #gf-section-add (the Edit link) or #gf-section-import opens that section.
	if (window.location.hash && /^#gf-section-[a-z-]+$/.test(window.location.hash)) {
		openSection(window.location.hash.slice(1));
	}

	// Reviews tab bulk actions: select-all box, a ticked count, and a check before removing.
	var bulkForm = document.getElementById('gf-bulk-form');
	var checkAll = document.getElementById('gf-check-all');
	var rowChecks = document.querySelectorAll('.gf-row-check');
	var bulkCount = bulkForm ? bulkForm.querySelector('.gf-bulk-count') : null;

	// Show how many reviews are ticked and keep the select-all box in step.
	function updateBulkCount() {
		var ticked = 0;
		for (var i = 0; i < rowChecks.length; i++) {
			if (rowChecks[i].checked) {
				ticked++;
			}
		}
		if (bulkCount) {
			bulkCount.textContent = ticked > 0 ? ticked + ' ' + (ticked === 1 ? 'review ticked' : 'reviews ticked') : '';
		}
		if (checkAll) {
			checkAll.checked = ticked > 0 && ticked === rowChecks.length;
			checkAll.indeterminate = ticked > 0 && ticked < rowChecks.length;
		}
		return ticked;
	}
	if (checkAll) {
		checkAll.addEventListener('change', function () {
			for (var i = 0; i < rowChecks.length; i++) {
				rowChecks[i].checked = checkAll.checked;
			}
			updateBulkCount();
		});
	}
	for (var rc = 0; rc < rowChecks.length; rc++) {
		rowChecks[rc].addEventListener('change', updateBulkCount);
	}
	if (bulkForm) {
		bulkForm.addEventListener('submit', function (e) {
			var action = bulkForm.querySelector('[name="bulk_do"]');
			// Nothing ticked or no action chosen: do nothing.
			if (!action || !action.value || updateBulkCount() === 0) {
				e.preventDefault();
				return;
			}
			// Removing asks first, like the single Remove link.
			if (action.value === 'remove' && !window.confirm(bulkForm.getAttribute('data-gf-confirm-remove') || 'Remove the ticked reviews?')) {
				e.preventDefault();
			}
		});
	}
})();
