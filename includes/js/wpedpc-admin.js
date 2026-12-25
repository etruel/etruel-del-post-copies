/**
 * WP Delete Post Copies: rule editor (3 steps + History), Rules list and History page.
 * Every text coming from posts is inserted with .text() (never as HTML).
 */
/* global jQuery, wpedpcEditor, wp */
(function ($) {
	'use strict';

	var cfg = window.wpedpcEditor || {};
	var t = cfg.i18n || {};

	/* ---------- helpers ---------- */
	function fmt(str) {
		var args = Array.prototype.slice.call(arguments, 1), i = 0;
		return String(str).replace(/%(\d+)\$s|%s/g, function (m, n) {
			var v = n ? args[parseInt(n, 10) - 1] : args[i++];
			return v === undefined ? '' : v;
		});
	}
	function num(n) {
		return (Number(n) || 0).toLocaleString();
	}
	// Plural form of each number, as the language of the plugin counts (see plural_map() in PHP).
	var plurals = String(cfg.plurals || '1,0,1').split(',');
	function pl(text, n) {
		if (!text || typeof text !== 'object') { return text; }
		n = Math.abs(Number(n)) || 0;
		return text[plurals[n < 200 ? n : 100 + n % 100]] || text[0];
	}
	function fmtn(text, n) {
		return fmt(pl(text, n), num(n));
	}
	function el(tag, attrs, kids) {
		var $e = $('<' + tag + '>');
		$.each(attrs || {}, function (k, v) {
			if (v === null || v === undefined || v === false) { return; }
			if (k === 'text') { $e.text(v); } else if (k === 'class') { $e.addClass(v); } else { $e.attr(k, v === true ? '' : v); }
		});
		$.each(kids || [], function (_, k) { if (k !== null && k !== undefined) { $e.append(k); } });
		return $e;
	}
	function speak(msg) {
		if (window.wp && wp.a11y && wp.a11y.speak) { wp.a11y.speak(msg); }
	}
	function ajax(action, data) {
		return $.ajax({
			url: cfg.ajaxurl,
			method: 'POST',
			dataType: 'json',
			data: $.extend({ action: action, nonce: cfg.nonce }, data || {})
		});
	}
	function errorText(xhr) {
		var r = xhr && xhr.responseJSON;
		return (r && r.data && r.data.message) ? r.data.message : t.requestFailed;
	}
	function notice(type, text, actions) {
		return el('div', { 'class': 'notice notice-' + type + ' inline wpedpc-notice', role: type === 'error' ? 'alert' : null }, [
			el('p', { text: text }), actions ? el('p', {}, actions) : null
		]);
	}

	/* Post search (protected posts), admin only, with nonce. */
	function initSearch() {
		if (!$.fn.select2) { return; }
		$('#excluded_posts').select2({
			width: '100%',
			minimumInputLength: 2,
			ajax: {
				url: cfg.ajaxurl, dataType: 'json', delay: 250,
				data: function (p) { return { q: p.term, action: 'request_excluded_posts', nonce: cfg.select2Nonce }; },
				processResults: function (data) {
					return { results: $.map(data || [], function (row) { return { id: row[0], text: '#' + row[0] + ' ' + row[1] }; }) };
				},
				cache: true
			}
		});
	}

	/* ---------- History (rule tab and global page) ---------- */
	var History = {
		resultChip: function (run) {
			var map = { ok: ['is-ok', t.resultOk], empty: ['is-idle', t.resultEmpty], stopped: ['is-warn', t.resultStopped], error: ['is-error', fmtn(t.resultErrors, run.errors)] };
			var m = map[run.result] || map.ok;
			return el('span', { 'class': 'wpedpc-chip ' + m[0], text: m[1] });
		},
		stateCell: function (item) {
			var map = { trash: ['is-ok', t.inTrash], restored: ['is-idle', t.restored], emptied: ['is-idle', t.emptied], deleted: ['is-error', t.deleted], error: ['is-error', t.error], skipped: ['is-idle', t.skipped] };
			var m = map[item.state] || ['is-idle', item.state];
			return [el('span', { 'class': 'wpedpc-chip ' + m[0], text: m[1] })];
		},
		// One post of a run: title | state | action (Restore), in three columns.
		itemRow: function (item) {
			return el('li', { 'class': 'wpedpc-item' }, [
				el('span', { 'class': 'wpedpc-item-title' }, [el('span', { 'class': 'wpedpc-muted', text: '#' + item.id + ' ' }), document.createTextNode(item.title), item.kept ? el('span', { 'class': 'wpedpc-muted', text: ' ' + fmt(t.duplicateOf, item.kept) }) : null, History.filesLine(item)]),
				el('span', { 'class': 'wpedpc-item-state' }, History.stateCell(item)),
				el('span', { 'class': 'wpedpc-item-action' }, [item.state === 'trash' ? el('button', { type: 'button', 'class': 'button button-small wpedpc-restore', 'data-id': item.id, text: t.restore }) : null])
			]);
		},
		// "2 files deleted: a.jpg, b.pdf · 1 file kept (another post uses it): c.jpg"
		filesLine: function (item) {
			var parts = [];
			var names = function (list, n) { return list.length ? ': ' + list.join(', ') + (n > list.length ? ', …' : '') : ''; };
			if (item.files_deleted) { parts.push(fmtn(t.filesDeletedN, item.files_deleted) + names(item.names_deleted, item.files_deleted)); }
			if (item.files_kept) { parts.push(fmtn(t.filesKeptN, item.files_kept) + names(item.names_kept, item.files_kept)); }
			return parts.length ? el('span', { 'class': 'wpedpc-sub wpedpc-item-files', text: parts.join(' · ') }) : null;
		},
		render: function ($box, runs, withRule) {
			$box.empty();
			if (!runs.length) {
				$box.append(el('div', { 'class': 'wpedpc-card wpedpc-empty' }, [el('p', { text: t.historyEmpty })]));
				return;
			}
				var head = [t.when];
				if (withRule) { head.push(t.rule); }
				head = head.concat([t.startedBy, t.result, t.removed, t.took]);
				// One <tbody> per run: its row, then a hidden <tbody> with one row per post,
				// whose state sits under "Result" and whose action (Restore) under "Removed".
				var parts = [];
				$.each(runs, function (i, run) {
					var id = 'wpedpc-run-' + run.campaign_id + '-' + run.index;
					var canOpen = run.listed > 0 || !run.has_items;
					var whenCell = canOpen
						? el('button', { type: 'button', 'class': 'wpedpc-disclosure', 'aria-expanded': 'false', 'aria-controls': id, text: run.when })
						: el('span', { 'class': 'wpedpc-disclosure-pad', text: run.when });
					var cells = [el('td', {}, [whenCell])];
					if (withRule) { cells.push(el('td', {}, [el('a', { href: 'post.php?post=' + run.campaign_id + '&action=edit', text: run.campaign })])); }
					cells.push(el('td', { text: run.trigger }));
					cells.push(el('td', {}, [History.resultChip(run)]));
					cells.push(el('td', {}, [num(run.removed) + ' ', el('span', { 'class': 'wpedpc-muted', text: run.removed ? (run.action === 'delete' ? t.deletedWord : t.toTrash) : '' }),
						run.files ? el('span', { 'class': 'wpedpc-sub', text: fmtn(t.filesDeletedN, run.files) }) : null]));
					cells.push(el('td', { text: run.took + ' ' + t.seconds }));
					parts.push(el('tbody', { 'class': 'wpedpc-run' + (i % 2 ? '' : ' is-odd') }, [el('tr', { 'class': 'wpedpc-run-row' }, cells)]));

					var rows = [];
					if (!run.has_items) {
						rows.push(el('tr', { 'class': 'wpedpc-run-item' }, [el('td', { colspan: head.length, 'class': 'wpedpc-item-title', text: t.noItems })]));
					}
					parts.push(el('tbody', { 'class': 'wpedpc-run-detail', id: id, hidden: true, 'data-campaign': run.campaign_id, 'data-run': run.listed ? run.index : null }, rows));
				});
				var $thead = el('thead', {}, [el('tr', {}, $.map(head, function (h) { return el('th', { scope: 'col', text: h }); }))]);
				$box.append(el('div', { 'class': 'wpedpc-history-scroll' }, [el('table', { 'class': 'widefat wpedpc-history-table' }, [$thead].concat(parts))]));
			},
		// The posts of a run, asked for the first time it is opened.
		loadItems: function ($detail) {
			var campaign = $detail.data('campaign'), run = $detail.data('run');
			if (!run || $detail.data('loaded')) { return; }
			$detail.data('loaded', true);
			var columns = $detail.closest('table').find('thead th').length, span = columns - 3; // Columns before "Result".
			$detail.append(el('tr', { 'class': 'wpedpc-run-item' }, [el('td', { colspan: columns, text: '…' })]));
			ajax('wpedpc_history', { campaign_ID: campaign, run: run }).done(function (r) {
				if (!r || !r.success) { $detail.data('loaded', false).empty().append(el('tr', {}, [el('td', { colspan: columns }, [notice('error', t.requestFailed)])])); return; }
				var rows = [];
				$.each(r.data.items, function (_, item) {
						rows.push(el('tr', { 'class': 'wpedpc-run-item wpedpc-item' }, [
							el('td', { colspan: span, 'class': 'wpedpc-item-title' }, [el('span', { 'class': 'wpedpc-muted', text: '#' + item.id + ' ' }), document.createTextNode(item.title), item.kept ? el('span', { 'class': 'wpedpc-muted', text: ' ' + fmt(t.duplicateOf, item.kept) }) : null, History.filesLine(item)]),
							el('td', { 'class': 'wpedpc-item-state' }, History.stateCell(item)),
							el('td', { colspan: 2, 'class': 'wpedpc-item-action' }, [item.state === 'trash' ? el('button', { type: 'button', 'class': 'button button-small wpedpc-restore', 'data-id': item.id, text: t.restore }) : null])
						]));
					});
					var csv = String(cfg.csvRunUrl || '').replace(/campaign=\d+/, 'campaign=' + campaign).replace(/run=\d+/, 'run=' + run);
					if (rows.length && csv) {
						rows.push(el('tr', { 'class': 'wpedpc-run-item wpedpc-run-foot' }, [el('td', { colspan: columns }, [el('a', { href: csv, text: t.csv })])]));
					}
				$detail.empty().append(rows);
			}).fail(function (xhr) { $detail.data('loaded', false).empty().append(el('tr', {}, [el('td', { colspan: columns }, [notice('error', errorText(xhr))])])); });
		},
		load: function ($box, campaignId, withRule) {
			$box.empty().append(el('p', { 'class': 'wpedpc-loading', text: '…' }));
			ajax('wpedpc_history', { campaign_ID: campaignId }).done(function (r) {
				if (!r || !r.success) { $box.empty().append(notice('error', t.requestFailed)); return; }
				History.runs = r.data.runs;
				History.render($box, History.filter(r.data.runs), withRule);
			}).fail(function (xhr) { $box.empty().append(notice('error', errorText(xhr))); });
		},
		filter: function (runs) {
			var rule = $('#wpedpc-hf-rule').val(), res = $('#wpedpc-hf-result').val();
			return $.grep(runs, function (r) {
				return (!rule || String(r.campaign_id) === String(rule)) && (!res || r.result === res);
			});
		},
		bind: function () {
			$(document).on('click', '.wpedpc-disclosure', function () {
				var open = $(this).attr('aria-expanded') !== 'true';
				$(this).attr('aria-expanded', open ? 'true' : 'false');
				var $detail = $('#' + $(this).attr('aria-controls')).prop('hidden', !open);
				if (open) { History.loadItems($detail); }
			});
			$(document).on('click', '.wpedpc-restore', function () {
				var $b = $(this), id = $b.data('id');
				$b.prop('disabled', true);
				ajax('wpedpc_restore', { post_id: id }).done(function (r) {
					if (r && r.success) {
						$b.closest('.wpedpc-item').find('.wpedpc-item-state').empty().append(el('span', { 'class': 'wpedpc-chip is-idle', text: t.restored }));
						$b.remove();
						speak(r.data.message);
					} else { $b.prop('disabled', false); }
				}).fail(function (xhr) { $b.prop('disabled', false); window.alert(errorText(xhr)); });
			});
		}
	};

	/* ---------- Rule editor ---------- */
	var Editor = {
		step: 1,
		dirty: false,
		scan: null,      // last scan response
		state: null,     // { keep: {g: id}, skip: {id: true}, off: {g: true}, flatOff: {id: true}, open: {g: true} }
		page: 1,
		query: '',
		running: false,
		stopRequested: false,

		/* ----- Rule type ("duplicates" or an add-on type, like the Pro "Old posts") ----- */
		ruleType: function () {
			if (this.scan && this.scan.type) { return this.scan.type; }
			var $r = $('input[name="rule_type"]');
			return $r.filter(':checked').val() || $r.filter('[type="hidden"]').val() || 'duplicates';
		},
		isDup: function () {
			return this.ruleType() === 'duplicates';
		},
		// Text for the current type: rules that are not about duplicates use the "...Posts" variant.
		T: function (key) {
			return (!this.isDup() && t[key + 'Posts'] !== undefined) ? t[key + 'Posts'] : t[key];
		},
		applyRuleType: function () {
			var $r = $('input[name="rule_type"]');
			var type = $r.filter(':checked').val() || $r.filter('[type="hidden"]').val() || 'duplicates';
			$('[data-rule-type]').each(function () {
				var want = $(this).attr('data-rule-type');
				$(this).prop('hidden', !(want === type || (want === 'other' && type !== 'duplicates')));
			});
		},

		init: function () {
			var self = this;
			this.$root = $('.wpedpc-head').closest('form');
			this.$review = $('.wpedpc-review');
			this.$run = $('.wpedpc-run');

			// The native title field goes into the "Rule name" card.
			// Its floating hint is positioned for #titlediv: shown as a placeholder instead.
			$('#titlewrap').appendTo('.wpedpc-title-slot');
			$('#title').attr('aria-describedby', null).attr('placeholder', $.trim($('#title-prompt-text').text()));
			// Add-on boxes (the Pro "Delete by date") go into their own card in step 1.
			// Core boxes hidden by Screen Options (slug, author...) stay where they are.
			var $boxes = $('#normal-sortables > .postbox, #advanced-sortables > .postbox').not('#slugdiv, #authordiv, #postcustom, #revisionsdiv, .hide-if-js').filter(function () { return $(this).css('display') !== 'none'; });
			if ($boxes.length) {
				$boxes.appendTo('.wpedpc-pro-boxes');
				$('.wpedpc-pro-slot').prop('hidden', false);
			}

			this.bindForm();
			this.bindSteps();
			History.bind();

			initSearch();

			var params = new URLSearchParams(window.location.search);
			if (params.get('wpedpc_step') === 'review' && !cfg.isNew) {
				params.delete('wpedpc_step');
				params.delete('message');
				window.history.replaceState({}, '', window.location.pathname + '?' + params.toString());
				$('#message.updated, #message.notice-success').remove();
				self.goStep(2);
				self.runScan();
			}
			if (window.location.hash === '#history' && !cfg.isNew) { self.showTab('history'); }
		},

		bindForm: function () {
			var self = this;
			$('#title').on('input', function () {
				var v = $(this).val() || '';
				$('.wpedpc-rule-title, .wpedpc-crumb-name').text(v);
			});
			$('#post').on('change input', '.wpedpc-step[data-step="1"] :input, #titlewrap :input, .wpedpc-pro-boxes :input', function () {
				self.setDirty(true);
			});
			$('input[name="rule_type"]').on('change', function () { self.applyRuleType(); });
			this.applyRuleType();
			$('input[name="allcat"]').on('change', function () {
				$('.wpedpc-cat-list').prop('hidden', $('input[name="allcat"]:checked').val() === '1');
			});
			$('input[name="active"]').on('change', function () {
				$('.wpedpc-schedule').prop('hidden', !this.checked);
			});
			$('#wpedpc-sched-mode').on('change', function () { self.schedParts(); });
			this.schedParts();
			this.bindSchedule();
			$('input[name="movetotrash"]').on('change', function () { self.filesState(); });
			this.filesState();

			$(document).on('click', '[data-action="save"]', function () { self.submit(''); });
			$(document).on('click', '[data-action="save-scan"]', function () {
				if (self.dirty || cfg.isNew) { self.submit('review'); } else { self.goStep(2); self.runScan(); }
			});
			window.addEventListener('beforeunload', function (e) {
				if (self.running) { e.preventDefault(); e.returnValue = t.leaveRunning; return t.leaveRunning; }
			});
		},

		schedParts: function () {
			var mode = $('#wpedpc-sched-mode').val();
			$('.wpedpc-sched-part').each(function () {
				$(this).prop('hidden', String($(this).data('modes')).split(' ').indexOf(mode) < 0);
			});
		},

		/* Schedule: day presets, list of times and the live preview (text + next runs). */
		bindSchedule: function () {
			var self = this, timer = null, $box = $('.wpedpc-schedule');
			if (!$box.length) { return; }
			this.schedValid = !$box.find('.wpedpc-sched-error').length;
			this.schedSeq = 0;
			var refresh = function () {
				clearTimeout(timer);
				timer = setTimeout(function () { self.schedPreview(); }, 300);
			};
			$box.on('change input', ':input', refresh);
			$box.on('click', '[data-days]', function () {
				var days = String($(this).data('days')).split(',');
				$box.find('input[name="sched_days[]"]').each(function () { this.checked = days.indexOf(this.value) >= 0; });
				$box.find('input[name="sched_days[]"]').first().trigger('change');
			});
			$box.on('click', '[data-action="add-time"]', function () {
				var $last = $box.find('.wpedpc-time').last(), $new = $last.clone();
				var v = ($last.find('input').val() || '03:00').split(':');
				var h = (parseInt(v[0], 10) + 1) % 24;
				// Same minutes as the others: one cron expression has one list of minutes.
				$new.find('input').val((h < 10 ? '0' : '') + h + ':' + (v[1] || '00'));
				$last.after($new);
				self.schedTimes();
				$new.find('input').trigger('focus').trigger('change');
			});
			$box.on('click', '.wpedpc-time-remove', function () {
				var $prev = $(this).closest('.wpedpc-time').prev('.wpedpc-time');
				$(this).closest('.wpedpc-time').remove();
				self.schedTimes();
				($prev.length ? $prev : $box.find('.wpedpc-time').first()).find('input').trigger('focus').trigger('change');
			});
			this.schedTimes();
		},

		schedTimes: function () {
			var $times = $('.wpedpc-schedule .wpedpc-time');
			$times.each(function (i) { $(this).find('input').attr('aria-label', fmt(t.timeN, i + 1)); });
			$times.find('.wpedpc-time-remove').prop('hidden', $times.length < 2);
			$('.wpedpc-schedule [data-action="add-time"]').prop('hidden', $times.length >= (cfg.maxTimes || 4));
		},

		schedPreview: function () {
			var self = this, seq = ++this.schedSeq;
			var data = $('.wpedpc-schedule :input').serialize() + '&' + $.param({ action: 'wpedpc_schedule_preview', nonce: cfg.nonce });
			$.ajax({ url: cfg.ajaxurl, method: 'POST', dataType: 'json', data: data }).done(function (r) {
				if (seq !== self.schedSeq || !r || !r.success) { return; }
				var d = r.data;
				self.schedValid = !!d.valid;
				if (d.valid && $('#wpedpc-sched-mode').val() !== 'custom') {
					// The advanced field always holds the current schedule, ready to fine-tune.
					$('#wpedpc-period').val(d.period);
				}
				self.renderSchedPreview(d);
			});
		},

		renderSchedPreview: function (d) {
			var $p = $('#wpedpc-sched-preview').empty();
			if (!d.valid) {
				$p.append(el('p', { 'class': 'wpedpc-sched-error', text: d.message }));
				return;
			}
			$p.append(el('p', { 'class': 'wpedpc-sched-summary', text: d.summary }));
			if (d.next && d.next.length) {
				$p.append(el('p', { 'class': 'wpedpc-sched-next-title', text: t.nextRuns }));
				$p.append(el('ul', { 'class': 'wpedpc-sched-next' }, $.map(d.next, function (w) { return el('li', { text: w }); })));
			}
			$.each(d.notes || [], function (_, n) { $p.append(el('p', { 'class': 'wpedpc-sched-note', text: n })); });
		},

		filesState: function () {
			var trash = $('input[name="movetotrash"]:checked').val() === '1';
			var $del = $('input[name="deletemedia"][value="1"]');
			$del.prop('disabled', trash);
			$('input[name="delimgcontent"]').prop('disabled', trash);
			if (trash) {
				$('input[name="deletemedia"][value="0"]').prop('checked', true);
				$('input[name="delimgcontent"]').prop('checked', false);
			}
			$('.wpedpc-files').toggleClass('is-disabled', trash);
			$('[data-action="clean"]').toggleClass('wpedpc-button-danger', !trash).toggleClass('button-primary', trash);
		},

		setDirty: function (on) {
			this.dirty = on;
			$('.wpedpc-save-state').toggleClass('is-dirty', on);
			$('.wpedpc-save-text').text(on ? t.unsaved : t.saved);
		},

		submit: function (next) {
			if (this.schedValid === false && $('input[name="active"]').is(':checked')) {
				// Do not save a schedule that does not work: show the error instead.
				this.goStep(1);
				$('.wpedpc-schedule').find(':input:visible').first().trigger('focus');
				$('#wpedpc-sched-preview')[0].scrollIntoView({ block: 'center' });
				speak(t.schedInvalid + ' ' + $('#wpedpc-sched-preview').text());
				return;
			}
			// The browser refuses to save, without a word, while a hidden field is out of range.
			var step1 = false;
			$('#post').find('input[type="number"], input[type="date"]').not(':visible').each(function () {
				if (this.validity.valid) { return; }
				if ($(this).closest('[hidden]').is('.wpedpc-step')) { step1 = true; } else { this.value = this.defaultValue; }
			});
			if (step1) { this.goStep(1); }
			$('#wpedpc_next').val(next);
			var $publish = $('#publish');
			if ($publish.length) { $publish.trigger('click'); } else { $('#post').trigger('submit'); }
		},

		bindSteps: function () {
			var self = this;
			$('.wpedpc-tabs').on('click', 'a', function (e) {
				e.preventDefault();
				self.showTab($(this).data('tab'));
			});
			$(document).on('click', '[data-action="back-review"]', function () { self.goStep(2); });
			$(document).on('click', '[data-action="change-cleanup"]', function () {
				self.goStep(1);
				var $card = $('#wpedpc-cleanup-card');
				window.scrollTo(0, $card.offset().top - 60);
				$card.find('input[name="movetotrash"]:checked').trigger('focus');
			});
			$(document).on('click', '[data-action="back-clean"]', function () { self.goStep(3); });
			$(document).on('click', '[data-action="clean"]', function () { self.confirmClean(); });
			$(document).on('click', '[data-action="save-close"]', function () { self.saveClose(this); });
			$(document).on('click', '[data-action="modal-cancel"]', function () { self.closeModal(); });
			$(document).on('click', '[data-action="modal-ok"]', function () { self.closeModal(true); self.startClean(); });
			$('#wpedpc-confirm').on('input', function () {
				$('[data-action="modal-ok"]').prop('disabled', $(this).val().replace(/\D/g, '') !== String(self.selection().copies));
			});
			$('.wpedpc-modal').on('keydown', function (e) {
				if (e.key === 'Escape') { self.closeModal(); }
				if (e.key === 'Tab') {
					var $f = $(this).find('button:not(:disabled), input'), first = $f.first()[0], last = $f.last()[0];
					if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
					else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
				}
			});
			// Stepper: completed steps can be revisited.
			$('.wpedpc-stepper').on('click', 'li.is-done', function () {
				var n = $(this).data('step');
				if (!self.running) { self.goStep(n); }
			});
		},

		showTab: function (tab) {
			$('.wpedpc-tabs a').each(function () {
				var on = $(this).data('tab') === tab;
				$(this).toggleClass('nav-tab-active', on).attr('aria-current', on ? 'page' : null);
			});
			$('.wpedpc-tab-panel').each(function () { $(this).prop('hidden', $(this).data('panel') !== tab); });
			if (tab === 'history') { History.load($('.wpedpc-history'), cfg.campaignId, false); }
		},

		goStep: function (n) {
			this.step = n;
			$('.wpedpc-stepper li').each(function () {
				var s = $(this).data('step');
				$(this).toggleClass('is-current', s === n).toggleClass('is-done', s < n)
					.attr('aria-current', s === n ? 'step' : null)
					.attr('tabindex', s < n ? '0' : null).attr('role', s < n ? 'button' : null);
			});
			$('.wpedpc-step').each(function () { $(this).prop('hidden', $(this).data('step') !== n); });
			$('#normal-sortables, #advanced-sortables').closest('#postbox-container-2').toggle(n === 1);
			if (n === 3) { this.renderCleanupIntro(); }
			// After a scan, step 1 offers a way back to the clean-up (for "Change").
			$('.wpedpc-back-clean').prop('hidden', !(n === 1 && this.scan && this.selection().copies));
			window.scrollTo(0, $('.wpedpc-stepper').offset().top - 60);
		},

		/* ----- Scan ----- */
		matchLabel: function () {
			var m = $('input[name="wpedpc_match"]:checked').val();
			return m === 'both' ? t.byBoth : (m === 'content' ? t.byContent : t.byTitle);
		},

		runScan: function () {
			var self = this;
			this.$review.empty().append(
				el('div', { 'class': 'wpedpc-card wpedpc-scanning', role: 'status' }, [
					el('span', { 'class': 'spinner is-active' }), el('p', { text: fmt(t.scanning, '…') }),
					el('div', { 'class': 'wpedpc-skeleton' }, [el('span'), el('span'), el('span'), el('span')])
				])
			);
			speak(fmt(t.scanning, ''));
			ajax('wpedpc_scan', { campaign_ID: cfg.campaignId }).done(function (r) {
				if (!r || !r.success) { self.scanError(t.scanFailed); return; }
				self.scan = r.data;
				self.scanKeep = $('#wpedpc-keeprule').val(); // Keep rule the scan (and the saved rule) used.
				self.state = { keep: {}, skip: {}, off: {}, flatOff: {}, open: {} };
				$.each(r.data.groups, function (g, group) {
					self.state.keep[g] = group.keep;
					if (g < 3) { self.state.open[g] = true; }
				});
				self.page = 1;
				self.query = '';
				self.renderReview();
				speak(self.isDup()
					? fmt('%1$s %2$s, %3$s %4$s', num(r.data.totals.groups), pl(t.groups, r.data.totals.groups), num(r.data.totals.copies), pl(t.copies, r.data.totals.copies))
					: num(r.data.totals.copies) + ' ' + pl(t.copiesPosts, r.data.totals.copies));
			}).fail(function (xhr) { self.scanError(errorText(xhr)); });
		},

		scanError: function (msg) {
			var self = this;
			this.$review.empty().append(notice('error', t.scanFailed + ' ' + msg, [
				el('button', { type: 'button', 'class': 'button', text: t.tryAgain }).on('click', function () { self.runScan(); }),
				' ',
				el('button', { type: 'button', 'class': 'button-link', text: t.changeSettings }).on('click', function () { self.goStep(1); })
			]));
		},

		keepFor: function (group, rule) {
			var posts = group.posts, best = posts[0];
			$.each(posts, function (_, p) {
				if (rule === 'newest' && (p.time > best.time || (p.time === best.time && p.id > best.id))) { best = p; }
				if (rule === 'modified' && p.modified > best.modified) { best = p; }
				if (rule === 'comments' && p.comments > best.comments) { best = p; }
			});
			if (rule === 'featured') {
				var f = $.grep(posts, function (p) { return p.featured; });
				best = f.length ? f[0] : posts[0];
			}
			if (rule === 'MAX') { $.each(posts, function (_, p) { if (p.id > best.id) { best = p; } }); }
			if (rule === 'MIN') { $.each(posts, function (_, p) { if (p.id < best.id) { best = p; } }); }
			return best.id;
		},

		selection: function () {
			var s = this.state, d = this.scan, copies = 0, groups = 0, files = 0, plan = [], flat = [];
			if (!d) { return { copies: 0, groups: 0, files: 0, plan: plan, flat: flat }; }
			$.each(d.groups, function (g, group) {
				if (s.off[g]) { return; }
				var keep = s.keep[g], remove = [];
				$.each(group.posts, function (_, p) {
					if (p.id !== keep && !s.skip[p.id]) { remove.push(p.id); files += p.files; }
				});
				if (remove.length) { plan.push({ keep: keep, remove: remove }); copies += remove.length; groups++; }
			});
			$.each(d.flat, function (_, p) {
				if (!s.flatOff[p.id]) { flat.push(p.id); copies++; files += p.files; }
			});
			return { copies: copies, groups: groups, files: files, plan: plan, flat: flat };
		},

		renderReview: function () {
			var self = this, d = this.scan, s = this.state;
			this.$review.empty();
			if (!d.groups.length && !d.flat.length) {
				this.$review.append(el('div', { 'class': 'wpedpc-card wpedpc-empty' }, [
					el('h3', { text: this.T('noDupes') }), el('p', { text: this.T('noDupesHelp') }),
					el('button', { type: 'button', 'class': 'button', text: t.changeSettings }).on('click', function () { self.goStep(1); }),
					' ',
					el('button', { type: 'button', 'class': 'button', 'data-action': 'save-close', text: t.saveClose })
				]));
				return;
			}

			// Summary.
			this.$review.append(el('div', { 'class': 'wpedpc-card wpedpc-summary' }, [
				el('div', { 'class': 'wpedpc-numbers' }, [
					this.isDup() ? el('span', {}, [el('strong', { text: num(d.totals.groups) }), ' ' + pl(t.groups, d.totals.groups)]) : null,
					el('span', {}, [el('strong', { text: num(d.totals.copies) }), ' ' + pl(this.T('copies'), d.totals.copies)]),
					el('span', {}, [el('strong', { text: num(d.totals.files) }), ' ' + pl(t.files, d.totals.files)])
				]),
				el('p', {}, [
					fmt(this.T('scannedLine'), num(d.totals.scanned), this.matchLabel(), d.took) + ' ',
					el('button', { type: 'button', 'class': 'button-link', text: t.scanAgain }).on('click', function () { self.runScan(); })
				]),
				d.truncated ? el('p', { 'class': 'wpedpc-warn', text: t.truncated }) : null,
				// Scheduled rule: cleaning up now is optional.
				$('input[name="active"]').is(':checked') ? el('p', { 'class': 'description wpedpc-sched-hint', text: this.T('schedHint') }) : null
			]));

			// Toolbar.
			var sel = this.selection();
			var allOn = sel.copies === d.totals.copies;
			var $keep = el('select', { id: 'wpedpc-review-keep' });
			$.each(cfg.keepRules, function (v, label) { $keep.append(el('option', { value: v, text: label })); });
			var formKeep = $('#wpedpc-keeprule').val();
			$keep.val(formKeep);
			this.$review.append(el('div', { 'class': 'wpedpc-toolbar' }, [
				el('label', { 'class': 'wpedpc-check' }, [el('input', { type: 'checkbox', id: 'wpedpc-all', checked: allOn }), ' ' + t.selectAll]),
				this.isDup() ? el('label', { 'for': 'wpedpc-review-keep', 'class': 'wpedpc-toolbar-label', text: t.keep }) : null,
				this.isDup() ? $keep : null,
				el('input', { type: 'search', id: 'wpedpc-filter', placeholder: t.filter, 'aria-label': t.filter, value: this.query }),
				this.isDup() ? el('span', { 'class': 'wpedpc-toolbar-right' }, [
					el('button', { type: 'button', 'class': 'button-link', 'data-expand': '1', text: t.expandAll }),
					el('button', { type: 'button', 'class': 'button-link', 'data-expand': '0', text: t.collapseAll })
				]) : null
			]));
			$('#wpedpc-all').on('change', function () {
				var on = this.checked;
				$.each(d.groups, function (g) { s.off[g] = !on; });
				$.each(d.flat, function (_, p) { s.flatOff[p.id] = !on; });
				s.skip = {};
				self.renderReview();
			});
			$keep.on('change', function () {
				var rule = $(this).val();
				$('#wpedpc-keeprule').val(rule);
				self.setDirty(true); // The rule's keep setting changed: "Save and close" saves it.
				$.each(d.groups, function (g, group) { s.keep[g] = self.keepFor(group, rule); });
				self.renderReview();
				$('#wpedpc-review-keep').trigger('focus');
			});
			$('#wpedpc-filter').on('input', function () {
				self.query = $(this).val();
				self.page = 1;
				self.renderGroups();
				$('#wpedpc-filter').trigger('focus');
			});
			this.$review.find('[data-expand]').on('click', function () {
				var on = $(this).data('expand') === 1;
				$.each(d.groups, function (g) { s.open[g] = on; });
				self.renderGroups();
			});

			this.$review.append(el('div', { 'class': 'wpedpc-groups' }));
			this.$review.append(el('div', { 'class': 'wpedpc-footer wpedpc-review-footer' }, [
				el('button', { type: 'button', 'class': 'button', text: '←' }).text($('[data-action="back-review"]').first().text()).on('click', function () { self.goStep(1); }),
				el('span', { 'class': 'wpedpc-selected' }),
				el('span', { 'class': 'wpedpc-footer-actions' }, [
					el('button', { type: 'button', 'class': 'button', 'data-action': 'save-close', text: t.saveClose }),
					el('button', { type: 'button', 'class': 'button button-primary wpedpc-next' }).on('click', function () { self.goStep(3); })
				])
			]));
			this.renderGroups();
		},

		visibleGroups: function () {
			var q = this.query.toLowerCase(), out = [];
			$.each(this.scan.groups, function (g, group) {
				if (!q || group.posts[0].title.toLowerCase().indexOf(q) >= 0 || $.grep(group.posts, function (p) { return String(p.id) === q; }).length) {
					out.push(g);
				}
			});
			return out;
		},

		renderGroups: function () {
			var self = this, d = this.scan, s = this.state, per = cfg.perPage || 25;
			if (!this.isDup()) { this.renderFlatList(); return; }
			var $box = this.$review.find('.wpedpc-groups').empty();
			var list = this.visibleGroups();
			var pages = Math.max(1, Math.ceil(list.length / per));
			if (this.page > pages) { this.page = pages; }

			if (!list.length && !d.flat.length) {
				$box.append(el('p', { 'class': 'wpedpc-empty', text: t.noMatch }));
			}
			$.each(list.slice((this.page - 1) * per, this.page * per), function (_, g) {
				$box.append(self.groupCard(g));
			});

			if (d.flat.length && this.page === pages) {
				$box.append(this.flatCard(d.flat, t.byDate, t.byDateHelp));
			}

			if (pages > 1) {
				$box.append(el('div', { 'class': 'wpedpc-pager' }, [
					el('button', { type: 'button', 'class': 'button', 'aria-label': t.prev, disabled: this.page <= 1, text: '‹' }).on('click', function () { self.page--; self.renderGroups(); }),
					el('span', { text: t.page + ' ' + this.page + ' ' + t.of + ' ' + pages }),
					el('button', { type: 'button', 'class': 'button', 'aria-label': t.next, disabled: this.page >= pages, text: '›' }).on('click', function () { self.page++; self.renderGroups(); })
				]));
			}
			this.updateFooter();
		},

		groupCard: function (g) {
			var self = this, d = this.scan, s = this.state, group = d.groups[g];
			var keep = s.keep[g], removeN = 0, files = 0;
			$.each(group.posts, function (_, p) { if (p.id !== keep && !s.skip[p.id]) { removeN++; files += p.files; } });
			var bodyId = 'wpedpc-group-' + g;
			var title = group.posts[0].title;
			var $card = el('div', { 'class': 'wpedpc-group' + (s.off[g] ? ' is-off' : '') });
			var $cb = el('input', { type: 'checkbox', checked: !s.off[g], 'aria-label': title }).on('change', function () {
				s.off[g] = !this.checked;
				self.renderGroups();
			});
			$card.append(el('div', { 'class': 'wpedpc-group-head' }, [
				$cb,
				el('button', { type: 'button', 'class': 'wpedpc-disclosure', 'aria-expanded': s.open[g] ? 'true' : 'false', 'aria-controls': bodyId, text: title }).on('click', function () {
					s.open[g] = !s.open[g];
					self.renderGroups();
					$('[aria-controls="' + bodyId + '"]').trigger('focus');
				}),
				el('span', { 'class': 'wpedpc-group-meta' }, [
					el('span', { 'class': 'wpedpc-pill', text: fmtn(t.nCopies, group.posts.length) }),
					el('span', { text: fmt(t.keepRemove, 1, s.off[g] ? 0 : removeN) }),
					files ? el('span', { 'class': 'wpedpc-files-count', text: num(files) + ' ' + pl(t.files, files) }) : null
				])
			]));
			if (s.open[g]) {
				var $rows = el('div', { 'class': 'wpedpc-group-body', id: bodyId });
				$.each(group.posts, function (_, p) { $rows.append(self.postRow(g, p, p.id === keep)); });
				$card.append($rows);
			}
			return $card;
		},

		postRow: function (g, p, isKeep) {
			var self = this, s = this.state, skipped = !!s.skip[p.id];
			var chip = isKeep ? el('span', { 'class': 'wpedpc-tag is-keep', text: '✓ ' + t.keep })
				: el('span', { 'class': 'wpedpc-tag ' + (skipped ? 'is-skip' : 'is-remove'), text: skipped ? t.skipped : t.remove });
			var actions = [el('a', { href: p.view, target: '_blank', rel: 'noopener', text: t.view })];
			if (!isKeep) {
				actions.push(el('button', { type: 'button', 'class': 'button-link', text: t.keepThis }).on('click', function () {
					s.keep[g] = p.id;
					delete s.skip[p.id];
					self.renderGroups();
				}));
				actions.push(el('button', { type: 'button', 'class': 'button button-small', text: skipped ? t.unskip : t.skip }).on('click', function () {
					if (skipped) { delete s.skip[p.id]; } else { s.skip[p.id] = true; }
					self.renderGroups();
				}));
			}
			return el('div', { 'class': 'wpedpc-post' + (isKeep ? ' is-keep' : '') + (skipped ? ' is-skip' : '') }, [
				chip,
				el('span', { 'class': 'wpedpc-post-id', text: 'ID ' + p.id }),
				el('span', { 'class': 'wpedpc-post-date', text: p.date }),
				el('span', { 'class': 'wpedpc-post-author', text: p.author }),
				el('span', { 'class': 'wpedpc-post-status', text: p.status + (p.files ? ', ' + fmt(p.files === 1 ? t.oneFile : t.nFiles, p.files) : '') }),
				el('span', { 'class': 'wpedpc-post-actions' }, actions)
			]);
		},

		/* Rules of other types: one list of posts, filtered and paginated. */
		renderFlatList: function () {
			var self = this, d = this.scan, per = cfg.perPage || 25;
			var q = this.query.toLowerCase();
			var list = $.grep(d.flat, function (p) { return !q || p.title.toLowerCase().indexOf(q) >= 0 || String(p.id) === q; });
			var pages = Math.max(1, Math.ceil(list.length / per));
			if (this.page > pages) { this.page = pages; }
			var $box = this.$review.find('.wpedpc-groups').empty();
			var type = cfg.ruleTypes && cfg.ruleTypes[d.type] ? cfg.ruleTypes[d.type].label : '';
			if (!list.length) {
				$box.append(el('p', { 'class': 'wpedpc-empty', text: t.noMatch }));
			} else {
				$box.append(this.flatCard(list.slice((this.page - 1) * per, this.page * per), type, d.typeNote));
			}
			if (pages > 1) {
				$box.append(el('div', { 'class': 'wpedpc-pager' }, [
					el('button', { type: 'button', 'class': 'button', 'aria-label': t.prev, disabled: this.page <= 1, text: '‹' }).on('click', function () { self.page--; self.renderGroups(); }),
					el('span', { text: t.page + ' ' + this.page + ' ' + t.of + ' ' + pages }),
					el('button', { type: 'button', 'class': 'button', 'aria-label': t.next, disabled: this.page >= pages, text: '›' }).on('click', function () { self.page++; self.renderGroups(); })
				]));
			}
			this.updateFooter();
		},

		flatCard: function (posts, title, note) {
			var self = this, s = this.state;
			var $card = el('div', { 'class': 'wpedpc-group wpedpc-flat' }, [
				el('div', { 'class': 'wpedpc-group-head' }, [el('strong', { text: title }), note ? el('span', { 'class': 'wpedpc-group-meta', text: note }) : null])
			]);
			var $rows = el('div', { 'class': 'wpedpc-group-body' });
			$.each(posts, function (_, p) {
				var off = !!s.flatOff[p.id];
				$rows.append(el('div', { 'class': 'wpedpc-post' + (off ? ' is-skip' : '') }, [
					el('input', { type: 'checkbox', checked: !off, 'aria-label': p.title }).on('change', function () { s.flatOff[p.id] = !this.checked; self.renderGroups(); }),
					el('span', { 'class': 'wpedpc-post-id', text: 'ID ' + p.id }),
					el('span', { 'class': 'wpedpc-post-title', text: p.title }),
					el('span', { 'class': 'wpedpc-post-date', text: p.date }),
					el('span', { 'class': 'wpedpc-post-status', text: p.status + (p.files ? ', ' + fmt(p.files === 1 ? t.oneFile : t.nFiles, p.files) : '') }),
					el('span', { 'class': 'wpedpc-post-actions' }, [el('a', { href: p.view, target: '_blank', rel: 'noopener', text: t.view })])
				]));
			});
			return $card.append($rows);
		},

		updateFooter: function () {
			var sel = this.selection();
			this.$review.find('.wpedpc-selected').empty().append(el('strong', { text: num(sel.copies) }), ' ' + pl(this.T('copiesSelected'), sel.copies) + (this.isDup() ? ' ' + fmtn(t.fromGroups, sel.groups) : ''));
			this.$review.find('.wpedpc-next').text(fmtn(this.T('cleanUpN'), sel.copies)).prop('disabled', !sel.copies);
			$('#wpedpc-all').prop('checked', sel.copies === this.scan.totals.copies).prop('indeterminate', sel.copies > 0 && sel.copies < this.scan.totals.copies);
		},

		/* ----- Save and close (leave the clean-up to the schedule) ----- */

		// Posts the user chose to keep in this review that the rule itself would remove.
		// Automatic runs follow the saved rule, not the choices made here.
		protectList: function () {
			var s = this.state, d = this.scan, out = [], seen = {};
			if (!d || !s) { return out; }
			var add = function (p) { if (!seen[p.id]) { seen[p.id] = true; out.push(p); } };
			var formKeep = $('#wpedpc-keeprule').val(), self = this;
			$.each(d.groups, function (g, group) {
				var base = formKeep === self.scanKeep ? group.keep : self.keepFor(group, formKeep);
				$.each(group.posts, function (_, p) {
					if (p.id === base) { return; } // The rule keeps it anyway.
					if (s.off[g] || s.skip[p.id] || p.id === s.keep[g]) { add(p); }
				});
			});
			$.each(d.flat, function (_, p) { if (s.flatOff[p.id]) { add(p); } });
			return out;
		},

		saveClose: function (btn) {
			var self = this, keepPosts = this.protectList();
			$('.wpedpc-leave').remove();
			if (!$('input[name="active"]').is(':checked') || !keepPosts.length) { this.leave([]); return; }
			// Scheduled rule with posts unticked here: offer to protect them before leaving.
			var $cb = el('input', { type: 'checkbox', id: 'wpedpc-leave-protect', checked: true });
			var $box = el('div', { 'class': 'wpedpc-card wpedpc-leave', role: 'region', 'aria-labelledby': 'wpedpc-leave-title' }, [
				el('h3', { id: 'wpedpc-leave-title', text: t.leaveTitle }),
				el('p', { text: fmtn(t.leaveText, keepPosts.length) }),
				el('label', { 'class': 'wpedpc-check' }, [$cb, ' ' + fmtn(t.leaveProtect, keepPosts.length)]),
				el('p', { 'class': 'wpedpc-leave-actions' }, [
					el('button', { type: 'button', 'class': 'button button-primary', text: t.saveClose }).on('click', function () {
						self.leave($cb.is(':checked') ? keepPosts : []);
					}),
					' ',
					el('button', { type: 'button', 'class': 'button', text: t.cancel }).on('click', function () {
						$box.remove();
						$(btn).trigger('focus');
					})
				])
			]);
			$(btn).closest('.wpedpc-footer, .wpedpc-empty').before($box);
			$cb.trigger('focus');
		},

		leave: function (protect) {
			if (protect.length) {
				var $ex = $('#excluded_posts');
				$.each(protect, function (_, p) {
					if (!$ex.find('option[value="' + p.id + '"]').length) {
						$ex.append(new Option('#' + p.id + ' ' + p.title, p.id, true, true));
					} else {
						$ex.find('option[value="' + p.id + '"]').prop('selected', true);
					}
				});
				$ex.trigger('change');
				this.setDirty(true);
			}
			if (!this.dirty) { window.location.href = cfg.listUrl + '&wpedpc_saved=' + cfg.campaignId; return; }
			this.submit('list');
		},

		/* ----- Step 3 ----- */
		renderCleanupIntro: function () {
			var sel = this.selection();
			$('.wpedpc-cleanup-options').prop('hidden', false);
			this.$run.prop('hidden', true).empty();
			var stat = function (n, text) { return el('span', {}, [el('strong', { text: num(n) }), ' ' + pl(text, n)]); };
			$('.wpedpc-cleanup-numbers').empty().append(
				stat(sel.copies, this.T('toRemove')),
				this.isDup() ? stat(sel.groups, t.groups) : null,
				this.isDup() ? stat(sel.groups, t.keptWord) : null,
				!this.isDup() && this.scan.typeNote ? el('span', { 'class': 'wpedpc-type-note', text: this.scan.typeNote }) : null
			);
			$('[data-action="clean"]').prop('disabled', !sel.copies);
			this.cleanupSummary();
		},

		/* What the clean-up does, as chosen in step 1. */
		cleanupSummary: function () {
			var trash = $('input[name="movetotrash"]:checked').val() === '1';
			var parts = [trash ? t.modeTrash : t.modePermanent];
			if (!trash && $('input[name="deletemedia"]:checked').val() === '1') { parts.push(t.modeFiles); }
			if (!trash && $('input[name="delimgcontent"]').is(':checked')) { parts.push(t.modeImages); }
			$('.wpedpc-cleanup-mode-box').toggleClass('is-danger', !trash);
			$('.wpedpc-cleanup-mode').text(this.T(trash ? 'modeTrashTitle' : 'modePermTitle'));
			$('.wpedpc-cleanup-mode-desc').text(parts.join(' '));
			// The button says what it does: "Move 12 copies to Trash" / "Delete 12 copies permanently".
			var copies = this.scan ? this.selection().copies : 0;
			$('[data-action="clean"]').text(fmtn(this.T(trash ? 'trashN' : 'deleteN'), copies))
				.toggleClass('wpedpc-button-danger', !trash).toggleClass('button-primary', trash);
		},

		confirmClean: function () {
			var sel = this.selection();
			if (!sel.copies) { return; }
			if ($('input[name="movetotrash"]:checked').val() === '1') { this.startClean(); return; }
			var deleteFiles = $('input[name="deletemedia"]:checked').val() === '1';
			$('#wpedpc-modal-title').text(this.T('confirmTitle'));
			$('.wpedpc-modal-body').empty().append(
				el('p', { text: fmtn(t.confirmText, sel.copies) }),
				deleteFiles && sel.files ? el('p', { 'class': 'wpedpc-warn', text: fmtn(t.confirmFiles, sel.files) }) : null
			);
			$('.wpedpc-confirm-label').text(fmt(t.confirmType, sel.copies));
			$('[data-action="modal-ok"]').text(fmtn(this.T('deleteN'), sel.copies)).prop('disabled', true);
			$('#wpedpc-confirm').val('');
			this.lastFocus = document.activeElement;
			$('.wpedpc-modal').prop('hidden', false);
			$('#wpedpc-confirm').trigger('focus');
		},

		closeModal: function (keepFocus) {
			$('.wpedpc-modal').prop('hidden', true);
			if (!keepFocus && this.lastFocus) { this.lastFocus.focus(); }
		},

		startClean: function () {
			var self = this, sel = this.selection();
			var trash = $('input[name="movetotrash"]:checked').val() === '1';
			this.running = true;
			this.stopRequested = false;
			this.result = { done: 0, total: sel.copies, removed: 0, errors: 0, trash: trash, kept: sel.groups, started: Date.now(), stopped: false, files: 0 };
			$('.wpedpc-cleanup-options').prop('hidden', true);
			this.$run.prop('hidden', false).empty().append(
				el('div', { 'class': 'wpedpc-card wpedpc-progress-card' }, [
					el('p', { 'class': 'wpedpc-progress-label', role: 'status', text: trash ? t.movingToTrash : t.deleting }),
					el('div', { 'class': 'wpedpc-progress', role: 'progressbar', 'aria-valuemin': 0, 'aria-valuemax': sel.copies, 'aria-valuenow': 0 }, [el('span', { 'class': 'wpedpc-progress-bar' + (trash ? '' : ' is-danger') })]),
					el('p', { 'class': 'wpedpc-progress-count', text: fmt(t.progress, 0, num(sel.copies)) }),
					el('ul', { 'class': 'wpedpc-recent', 'aria-hidden': 'true' }),
					el('button', { type: 'button', 'class': 'button', text: t.stop }).on('click', function () {
						self.stopRequested = true;
						$(this).prop('disabled', true).text(t.stopping);
					})
				])
			);
			ajax('wpedpc_clean_start', {
				token: this.scan.token,
				plan: JSON.stringify(sel.plan),
				flat: JSON.stringify(sel.flat),
				keeprule: $('#wpedpc-keeprule').val(),
				movetotrash: trash ? 1 : 0,
				deletemedia: $('input[name="deletemedia"]:checked').val() === '1' ? 1 : 0,
				delimgcontent: $('input[name="delimgcontent"]').is(':checked') ? 1 : 0
			}).done(function (r) {
				if (!r || !r.success) { self.runError(t.requestFailed); return; }
				self.result.total = r.data.total;
				self.batch();
			}).fail(function (xhr) { self.runError(errorText(xhr)); });
		},

		batch: function () {
			var self = this;
			if (this.stopRequested) {
				ajax('wpedpc_clean_stop', { token: this.scan.token }).always(function () { self.result.stopped = true; self.finish(); });
				return;
			}
			ajax('wpedpc_clean_batch', { token: this.scan.token }).done(function (r) {
				if (!r || !r.success) { self.runError(t.requestFailed); return; }
				var d = r.data, res = self.result;
				res.done = d.done; res.removed = d.removed; res.errors = d.errors; res.run = d.run;
				$.each(d.items, function (_, item) { res.files += item.files_deleted || 0; });
				var pct = d.total ? Math.round(d.done / d.total * 100) : 100;
				self.$run.find('.wpedpc-progress').attr('aria-valuenow', d.done);
				self.$run.find('.wpedpc-progress-bar').css('width', pct + '%');
				self.$run.find('.wpedpc-progress-count').text(d.checking ? t.checkingFiles : fmt(t.progress, num(d.done), num(d.total)));
				var $recent = self.$run.find('.wpedpc-recent');
				$.each(d.items, function (_, item) {
					$recent.prepend(el('li', { text: (item.result === 'error' ? '✕ ' : '✓ ') + item.title }));
				});
				$recent.children().slice(6).remove();
				if (d.finished) { self.finish(); } else { self.batch(); }
			}).fail(function (xhr) {
				var r = xhr.responseJSON;
				if (xhr.status === 423 && r && r.data && r.data.retry) { setTimeout(function () { self.batch(); }, 2000); return; }
				self.runError(errorText(xhr));
			});
		},

		runError: function (msg) {
			var self = this;
			this.$run.find('.wpedpc-notice').remove();
			this.$run.prepend(notice('error', msg, [
				el('button', { type: 'button', 'class': 'button', text: t.tryAgain }).on('click', function () { $(this).closest('.wpedpc-notice').remove(); self.batch(); })
			]));
		},

		finish: function () {
			var self = this, res = this.result;
			this.running = false;
			var secs = Math.max(1, Math.round((Date.now() - res.started) / 1000));
			var headline = res.stopped ? fmtn(this.T('doneStopped'), res.removed) : fmtn(this.T(res.trash ? 'doneTrash' : 'doneDelete'), res.removed);
			var buttons = [];
			if (res.trash) { buttons.push(el('a', { 'class': 'button', href: cfg.trashUrl, text: t.viewTrash })); }
			if (res.run !== undefined) {
				buttons.push(el('a', { 'class': 'button', href: String(cfg.csvRunUrl).replace(/run=\d+/, 'run=' + res.run), text: t.csv }));
			}
			buttons.push(el('button', { type: 'button', 'class': 'button-link', text: t.seeHistory }).on('click', function () { self.showTab('history'); }));
			buttons.push(el('a', { 'class': 'button button-primary', href: cfg.listUrl, text: t.backToRules }));
			this.$run.empty().append(
				el('div', { 'class': 'wpedpc-card wpedpc-done' + (res.errors || res.stopped ? ' has-issues' : '') }, [
					el('span', { 'class': 'wpedpc-done-icon', 'aria-hidden': 'true', text: res.errors ? '!' : '✓' }),
					el('div', {}, [
						el('h3', { text: headline }),
						el('p', { text: [fmtn(t.errorsN, res.errors)].concat(res.kept ? [fmtn(t.keptN, res.kept)] : []).concat(res.files ? [fmtn(t.filesDeletedN, res.files)] : []).concat([fmtn(t.tookN, secs)]).join(' · ') }),
						el('p', { 'class': 'wpedpc-done-actions' }, buttons)
					])
				])
			);
			speak(headline);
			this.scan = null; // The token is used up: a new clean-up needs a new scan.
			$('.wpedpc-stepper li[data-step="2"]').removeClass('is-done').attr('tabindex', null).attr('role', null);
		}
	};

	/* ---------- Rules list: "Scan" in a row under the rule, "Last run" summary ---------- */
	var List = {
		running: 0,
		queue: [],
		$modal: null,

		// Texts of rules that are not about duplicates use the "...Posts" variant.
		Tt: function (key, dup) {
			return (!dup && t[key + 'Posts'] !== undefined) ? t[key + 'Posts'] : t[key];
		},

		init: function () {
			var self = this;
			this.cols = $('.wp-list-table thead tr').first().children(':visible').length;
			$('#the-list').on('click', '.wpedpc-row-scan', function (e) {
				e.preventDefault();
				self.open($(this).closest('tr'));
			});
			$('#the-list').on('click', '.wpedpc-last-run', function (e) {
				e.preventDefault();
				self.lastRun($(this).data('id'), this);
			});
			// Bulk "Scan": each selected rule opens its row, one after the other.
			$('#doaction, #doaction2').on('click', function (e) {
				var $select = $(this).siblings('select');
				if ($select.val() !== 'wpedpc_scan') { return; }
				e.preventDefault();
				self.queue = $('#the-list input[name="post[]"]:checked').closest('tr').toArray();
				self.next();
			});
			History.bind();
			window.addEventListener('beforeunload', function (e) {
				if (self.running) { e.preventDefault(); e.returnValue = t.leaveRunning; return t.leaveRunning; }
			});
		},

		next: function () {
			var self = this, tr = this.queue.shift();
			if (!tr) { return; }
			this.open($(tr)).always(function () { self.next(); });
		},

		open: function ($tr) {
			var rule = $tr.find('.wpedpc-row-scan').data('rule');
			if (!rule) { return $.Deferred().resolve().promise(); }
			var id = 'wpedpc-listrun-' + rule.id, $row = $('#' + id);
			if ($row.length && $row.data('busy')) { return $.Deferred().resolve().promise(); }
			$row.remove();
			var $box = el('div', { 'class': 'wpedpc-listrun', role: 'region', 'aria-label': rule.name });
			$row = el('tr', { id: id, 'class': 'wpedpc-listrun-row' }, [el('td', { colspan: this.cols, 'class': 'colspanchange' }, [$box])]);
			$tr.addClass('wpedpc-has-inline').after($row);
			if ($tr.hasClass('alternate')) { $row.addClass('alternate'); }
			$tr.find('.wpedpc-row-scan').attr('aria-expanded', 'true').attr('aria-controls', id);
			return this.scan(rule, $box, $row);
		},

		close: function ($row) {
			if ($row.data('busy')) { return; }
			var $tr = $row.prev('tr').removeClass('wpedpc-has-inline');
			$row.remove();
			$tr.find('.wpedpc-row-scan').attr('aria-expanded', 'false').trigger('focus');
		},

		head: function (rule, $row) {
			var self = this;
			return el('div', { 'class': 'wpedpc-listrun-head' }, [
				el('strong', { text: rule.name }),
				el('button', { type: 'button', 'class': 'button-link wpedpc-listrun-close', 'aria-label': t.close, title: t.close, text: '✕' }).on('click', function () { self.close($row); })
			]);
		},

		reviewUrl: function (rule) {
			return rule.edit + (rule.edit.indexOf('?') < 0 ? '?' : '&') + 'wpedpc_step=review';
		},

		csvUrl: function (id, run) {
			return String(cfg.csvRunUrl || '').replace(/campaign=\d+/, 'campaign=' + id).replace(/run=\d+/, 'run=' + run);
		},

		// Runs fn at least 1 second after start, so a fast answer does not just flash by.
		later: function (start, fn) {
			setTimeout(fn, Math.max(0, 1000 - (Date.now() - start)));
		},

		scan: function (rule, $box, $row) {
			var self = this, start = Date.now(), done = $.Deferred();
			$box.empty().append(el('p', { 'class': 'wpedpc-listrun-status', role: 'status' }, [el('span', { 'class': 'spinner is-active' }), t.checkingRule]));
			$row.prev('tr').find('.wpedpc-row-scan').addClass('is-busy').attr('aria-busy', 'true');
			var settle = function (fn) {
				self.later(start, function () {
					$row.prev('tr').find('.wpedpc-row-scan').removeClass('is-busy').removeAttr('aria-busy');
					fn();
					done.resolve();
				});
			};
			ajax('wpedpc_scan', { campaign_ID: rule.id }).done(function (r) {
				settle(function () {
					if (!r || !r.success) { self.fail(rule, $box, $row, t.scanFailed); return; }
					self.result(rule, $box, $row, r.data);
				});
			}).fail(function (xhr) { settle(function () { self.fail(rule, $box, $row, t.scanFailed + ' ' + errorText(xhr)); }); });
			return done.promise();
		},

		fail: function (rule, $box, $row, msg) {
			var self = this;
			$box.empty().append(this.head(rule, $row), notice('error', msg, [
				el('button', { type: 'button', 'class': 'button', text: t.tryAgain }).on('click', function () { self.scan(rule, $box, $row); })
			]));
		},

		// Everything the rule finds, with the copy the rule keeps in each group.
		selection: function (d) {
			var plan = [], flat = [], copies = 0;
			$.each(d.groups, function (_, g) {
				var remove = [];
				$.each(g.posts, function (_, p) { if (p.id !== g.keep) { remove.push(p.id); } });
				if (remove.length) { plan.push({ keep: g.keep, remove: remove }); copies += remove.length; }
			});
			$.each(d.flat, function (_, p) { flat.push(p.id); copies++; });
			return { plan: plan, flat: flat, copies: copies, groups: plan.length };
		},

		result: function (rule, $box, $row, d) {
			var self = this, dup = d.type === 'duplicates', sel = this.selection(d), trash = !!rule.trash;
			$box.empty().append(this.head(rule, $row));
			if (d.typeNote) { $box.append(el('p', { 'class': 'wpedpc-sub', text: d.typeNote })); }
			if (!sel.copies) {
				$box.append(el('p', { 'class': 'wpedpc-listrun-line', text: this.Tt('nothingToRemove', dup) }));
				speak(this.Tt('nothingToRemove', dup));
				return;
			}
			var line = fmtn(this.Tt('wouldRemoveN', dup), sel.copies) + (dup ? ' ' + fmtn(t.fromGroups, sel.groups) : '') + '. ' + this.Tt(trash ? 'modeTrashTitle' : 'modePermTitle', dup) + '.';
			$box.append(el('p', { 'class': 'wpedpc-listrun-line' + (trash ? '' : ' is-danger') }, [el('strong', { text: line })]));
			if (!trash && rule.media && d.totals.files) { $box.append(el('p', { 'class': 'wpedpc-warn', text: fmtn(t.confirmFiles, d.totals.files) })); }
			if (d.truncated) { $box.append(el('p', { 'class': 'wpedpc-warn', text: t.truncated })); }
			$box.append(el('p', { 'class': 'wpedpc-listrun-actions' }, [
				el('button', { type: 'button', 'class': 'button ' + (trash ? 'button-primary' : 'wpedpc-button-danger'), text: fmtn(this.Tt(trash ? 'trashN' : 'deleteN', dup), sel.copies) })
					.on('click', function () { self.confirm(rule, $box, $row, d, sel, dup, this); }),
				el('button', { type: 'button', 'class': 'button', 'aria-haspopup': 'dialog', text: t.seeList }).on('click', function () { self.showList(rule, d, dup, this); }),
				el('a', { 'class': 'button-link', href: this.reviewUrl(rule), text: t.reviewInEditor })
			]));
			speak(line);
		},

		/* A dialog of the list (one at a time). */
		modal: function (title, body, buttons, opener, danger) {
			var self = this;
			this.closeModal(true);
			var $box = el('div', { 'class': 'wpedpc-modal-box' + (danger ? '' : ' is-info'), role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': 'wpedpc-lm-title' }, [
				el('div', { 'class': 'wpedpc-modal-head' }, [danger ? el('span', { 'class': 'wpedpc-modal-icon', 'aria-hidden': 'true', text: '!' }) : null, el('h2', { id: 'wpedpc-lm-title', text: title })]),
				el('div', { 'class': 'wpedpc-modal-body' }, body),
				el('div', { 'class': 'wpedpc-modal-actions' }, [el('button', { type: 'button', 'class': 'button', text: danger ? t.cancel : t.close }).on('click', function () { self.closeModal(); })].concat(buttons || []))
			]);
			this.opener = opener;
			this.$modal = el('div', { 'class': 'wpedpc-modal wpedpc-list-modal' }, [$box]).appendTo('body');
			this.$modal.on('mousedown', function (e) { if (e.target === this) { self.closeModal(); } });
			this.$modal.on('keydown', function (e) {
				if (e.key === 'Escape') { self.closeModal(); }
				if (e.key === 'Tab') {
					var $f = $box.find('a[href], button:not(:disabled), input'), first = $f.first()[0], last = $f.last()[0];
					if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
					else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
				}
			});
			$box.find('.wpedpc-modal-actions button').first().trigger('focus');
			return $box;
		},

		closeModal: function (silent) {
			if (!this.$modal) { return; }
			this.$modal.remove();
			this.$modal = null;
			if (!silent && this.opener) { $(this.opener).trigger('focus'); }
		},

		showList: function (rule, d, dup, opener) {
			var max = 300, n = 0, $ul = el('ul', { 'class': 'wpedpc-items wpedpc-list-preview' });
			$.each(d.groups, function (_, g) {
				if (n >= max) { return false; }
				var remove = [];
				$.each(g.posts, function (_, p) { if (p.id !== g.keep) { remove.push('#' + p.id); } });
				$ul.append(el('li', {}, [el('span', { 'class': 'wpedpc-item-title' }, [
					document.createTextNode(g.posts[0].title),
					el('span', { 'class': 'wpedpc-sub', text: fmt(t.groupLine, g.keep, remove.join(', ')) })
				])]));
				n++;
			});
			$.each(d.flat, function (_, p) {
				if (n >= max) { return false; }
				$ul.append(el('li', {}, [el('span', { 'class': 'wpedpc-item-title' }, [
					el('span', { 'class': 'wpedpc-muted', text: '#' + p.id + ' ' }), document.createTextNode(p.title),
					el('span', { 'class': 'wpedpc-sub', text: p.date + ' · ' + p.status + (p.files ? ' · ' + fmt(p.files === 1 ? t.oneFile : t.nFiles, p.files) : '') })
				])]));
				n++;
			});
			var total = d.groups.length + d.flat.length;
			this.modal(fmt(t.listTitle, rule.name), [
				dup ? el('p', { 'class': 'wpedpc-sub', text: t.listHelp }) : null,
				$ul,
				total > n ? el('p', { 'class': 'wpedpc-sub', text: fmt(t.andMore, num(total - n)) }) : null
			], [el('a', { 'class': 'button button-primary', href: this.reviewUrl(rule), text: t.reviewInEditor })], opener, false).addClass('is-wide');
		},

		confirm: function (rule, $box, $row, d, sel, dup, opener) {
			var self = this;
			if (rule.trash) { this.run(rule, $box, $row, d, sel, dup); return; }
			var $input = el('input', { type: 'text', id: 'wpedpc-list-confirm', inputmode: 'numeric', autocomplete: 'off' });
			var $ok = el('button', { type: 'button', 'class': 'button wpedpc-button-danger', disabled: true, text: fmtn(this.Tt('deleteN', dup), sel.copies) });
			this.modal(this.Tt('confirmTitle', dup), [
				el('p', { text: fmtn(t.confirmText, sel.copies) }),
				rule.media && d.totals.files ? el('p', { 'class': 'wpedpc-warn', text: fmtn(t.confirmFiles, d.totals.files) }) : null,
				el('p', { 'class': 'wpedpc-confirm-field' }, [el('label', { 'for': 'wpedpc-list-confirm', 'class': 'wpedpc-confirm-label', text: fmt(t.confirmType, sel.copies) }), $input])
			], [$ok], opener, true);
			$input.on('input', function () { $ok.prop('disabled', $(this).val().replace(/\D/g, '') !== String(sel.copies)); }).trigger('focus');
			$ok.on('click', function () { self.closeModal(true); self.run(rule, $box, $row, d, sel, dup); });
		},

		run: function (rule, $box, $row, d, sel, dup) {
			var self = this, trash = !!rule.trash, stop = false;
			var res = { removed: 0, errors: 0, files: 0, run: undefined, stopped: false, started: Date.now() };
			$row.data('busy', true);
			this.running++;
			var $bar = el('span', { 'class': 'wpedpc-progress-bar' + (trash ? '' : ' is-danger') });
			var $progress = el('div', { 'class': 'wpedpc-progress', role: 'progressbar', 'aria-valuemin': 0, 'aria-valuemax': sel.copies, 'aria-valuenow': 0 }, [$bar]);
			var $count = el('p', { 'class': 'wpedpc-sub', text: fmt(t.progress, 0, num(sel.copies)) });
			var $stop = el('button', { type: 'button', 'class': 'button', text: t.stop }).on('click', function () {
				stop = true;
				$(this).prop('disabled', true).text(t.stopping);
			});
			$box.empty().append(el('p', { 'class': 'wpedpc-progress-label', role: 'status', text: this.Tt(trash ? 'movingToTrash' : 'deleting', dup) }), $progress, $count, $stop);
			var release = function () { $row.data('busy', false); self.running--; };
			var error = function (msg, retry) {
				$box.find('.wpedpc-notice').remove();
				$box.prepend(notice('error', msg, [el('button', { type: 'button', 'class': 'button', text: t.tryAgain }).on('click', function () {
					$(this).closest('.wpedpc-notice').remove();
					retry();
				})]));
			};
			var batch = function () {
				if (stop) {
					ajax('wpedpc_clean_stop', { token: d.token }).always(function () { res.stopped = true; self.later(res.started, function () { release(); self.finish(rule, $box, $row, res, trash, dup); }); });
					return;
				}
				ajax('wpedpc_clean_batch', { token: d.token }).done(function (r) {
					if (!r || !r.success) { error(t.requestFailed, batch); return; }
					var b = r.data;
					res.removed = b.removed; res.errors = b.errors; res.run = b.run;
					$.each(b.items, function (_, item) { res.files += item.files_deleted || 0; });
					$bar.css('width', (b.total ? Math.round(b.done / b.total * 100) : 100) + '%');
					$progress.attr('aria-valuenow', b.done);
					$count.text(b.checking ? t.checkingFiles : fmt(t.progress, num(b.done), num(b.total)));
					if (b.finished) { self.later(res.started, function () { release(); self.finish(rule, $box, $row, res, trash, dup); }); } else { batch(); }
				}).fail(function (xhr) {
					var r = xhr.responseJSON;
					if (xhr.status === 423 && r && r.data && r.data.retry) { setTimeout(batch, 2000); return; }
					error(errorText(xhr), batch);
				});
			};
			// The rule's own settings: the clean-up does what the rule says.
			ajax('wpedpc_clean_start', {
				token: d.token,
				plan: JSON.stringify(sel.plan),
				flat: JSON.stringify(sel.flat),
				keeprule: rule.keep,
				movetotrash: trash ? 1 : 0,
				deletemedia: rule.media ? 1 : 0,
				delimgcontent: rule.images ? 1 : 0
			}).done(function (r) {
				if (!r || !r.success) { release(); self.fail(rule, $box, $row, t.requestFailed); return; }
				batch();
			}).fail(function (xhr) { release(); self.fail(rule, $box, $row, errorText(xhr)); });
		},

		finish: function (rule, $box, $row, res, trash, dup) {
			var secs = Math.max(1, Math.round((Date.now() - res.started) / 1000));
			var headline = res.stopped ? fmtn(this.Tt('doneStopped', dup), res.removed) : fmtn(this.Tt(trash ? 'doneTrash' : 'doneDelete', dup), res.removed);
			var bits = [fmtn(t.errorsN, res.errors)];
			if (res.files) { bits.push(fmtn(t.filesDeletedN, res.files)); }
			bits.push(fmtn(t.tookN, secs));
			var links = [];
			if (trash) { links.push(el('a', { 'class': 'button', href: cfg.trashUrl, text: t.viewTrash })); }
			if (res.run !== undefined) { links.push(el('a', { 'class': 'button', href: this.csvUrl(rule.id, res.run), text: t.csv })); }
			links.push(el('a', { 'class': 'button-link', href: rule.edit + '#history', text: t.seeHistory }));
			$box.empty().append(this.head(rule, $row), el('div', { 'class': 'wpedpc-done' + (res.errors || res.stopped ? ' has-issues' : '') }, [
				el('span', { 'class': 'wpedpc-done-icon', 'aria-hidden': 'true', text: res.errors ? '!' : '✓' }),
				el('div', {}, [el('h3', { text: headline }), el('p', { text: bits.join(' · ') }), el('p', { 'class': 'wpedpc-done-actions' }, links)])
			]));
			speak(headline);
			// "Last run" of the rule, without reloading the page.
			var chip = res.errors ? ['is-error', fmtn(t.resultErrors, res.errors)] : (res.stopped ? ['is-warn', t.resultStopped] : ['is-ok', t.resultOk]);
			$row.prev('tr').find('td.column-wpedpc_lastrun').empty().append(
				el('a', { href: rule.edit + '#history', 'class': 'wpedpc-last-run', 'data-id': rule.id, 'aria-haspopup': 'dialog' }, [el('span', { 'class': 'wpedpc-chip ' + chip[0], text: chip[1] })]),
				el('span', { 'class': 'wpedpc-sub', text: fmtn(t.removedJustNow, res.removed) })
			);
		},

		lastRun: function (id, opener) {
			var self = this;
			ajax('wpedpc_history', { campaign_ID: id }).done(function (r) {
				if (!r || !r.success || !r.data.runs.length) { window.location.href = 'post.php?post=' + id + '&action=edit#history'; return; }
				var run = r.data.runs[0], max = 100;
				ajax('wpedpc_history', { campaign_ID: id, run: run.index }).done(function (r2) {
				run.items = r2 && r2.success ? r2.data.items : [];
				var $ul = el('ul', { 'class': 'wpedpc-items' });
				if (!run.has_items) { $ul.append(el('li', { text: t.noItems })); }
				$.each(run.items.slice(0, max), function (_, item) {
					$ul.append(History.itemRow(item));
				});
				var facts = [run.when, run.trigger, num(run.removed) + ' ' + (run.action === 'delete' ? t.deletedWord : t.toTrash)];
				if (run.files) { facts.push(fmtn(t.filesDeletedN, run.files)); }
				facts.push(run.took + ' ' + t.seconds);
				var buttons = [];
				if (run.items.length) { buttons.push(el('a', { 'class': 'button', href: self.csvUrl(id, run.index), text: t.csv })); }
				buttons.push(el('a', { 'class': 'button button-primary', href: 'post.php?post=' + id + '&action=edit#history', text: t.openHistory }));
				self.modal(fmt(t.lastRunTitle, run.campaign), [
					el('p', { 'class': 'wpedpc-lastrun-facts' }, [History.resultChip(run), ' ' + facts.join(' · ')]),
					$ul,
					run.items.length > max ? el('p', { 'class': 'wpedpc-sub', text: fmt(t.andMore, num(run.items.length - max)) }) : null
				], buttons, opener, false).addClass('is-wide');
				}).fail(function () { window.location.href = 'post.php?post=' + id + '&action=edit#history'; });
			}).fail(function () { window.location.href = 'post.php?post=' + id + '&action=edit#history'; });
		}
	};

	$(function () {
		if ($('body').hasClass('wpedpc-rule-editor') && $('.wpedpc-head').length) {
			Editor.init();
		}
		// Rules list.
		if ($('body').hasClass('edit-php') && $('body').hasClass('post-type-wpedpcampaign') && $('#the-list').length && cfg.nonce) {
			List.init();
		}
		// Settings page.
		if ($('#edpcsettings').length) { initSearch(); }
		// Global History page.
		var $global = $('#wpedpc-global-history');
		if ($global.length) {
			History.bind();
			History.load($global, 0, true);
			$('#wpedpc-hf-rule, #wpedpc-hf-result').on('change', function () {
				History.render($global, History.filter(History.runs || []), true);
			});
		}
	});
}(jQuery));
