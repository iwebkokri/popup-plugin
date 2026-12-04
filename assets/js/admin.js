/*!
 * MCC Popup - admin screen: tabs, conditional rows, media picker, content picker, colour pickers.
 */
(function ($) {
	'use strict';

	var cfg = window.mccPopupAdmin || { i18n: {} };
	var i18n = cfg.i18n || {};

	/* "Copy" fields in the side box (works even if the main box is missing). */
	$(document).on('focus click', '.mcc-copy', function () { this.select(); });

	/* On / off switches in the Popups list: save instantly. */
	$(document).on('click', '.mcc-switch', function () {
		var btn = this;
		if (btn.classList.contains('is-busy')) { return; }
		var on = btn.getAttribute('aria-checked') !== 'true';
		var set = function (state) {
			btn.setAttribute('aria-checked', state ? 'true' : 'false');
			btn.querySelector('.mcc-switch__text').textContent = state ? (i18n.on || 'On') : (i18n.off || 'Off');
		};

		set(on);
		btn.classList.add('is-busy');
		$.post(cfg.ajaxUrl, { action: 'mcc_popup_toggle', nonce: cfg.nonce, id: btn.getAttribute('data-id'), enabled: on ? 1 : 0 })
			.done(function (res) {
				if (!res || !res.success) { set(!on); window.alert(i18n.saveFailed); }
			})
			.fail(function () { set(!on); window.alert(i18n.saveFailed); })
			.always(function () { btn.classList.remove('is-busy'); });
	});

	var box = document.getElementById('mcc-box');
	if (!box) { return; }

	/* ------------------------------------------------------------------ tabs */

	var tabs = Array.prototype.slice.call(box.querySelectorAll('.mcc-tab'));
	var panels = Array.prototype.slice.call(box.querySelectorAll('.mcc-panel'));

	function activate(id, focus) {
		tabs.forEach(function (tab) {
			var on = tab.getAttribute('data-tab') === id;
			tab.classList.toggle('is-active', on);
			tab.setAttribute('aria-selected', on ? 'true' : 'false');
			tab.tabIndex = on ? 0 : -1;
			if (on && focus) { tab.focus(); }
		});
		panels.forEach(function (panel) {
			panel.hidden = panel.id !== 'mcc-panel-' + id;
		});
		try { window.sessionStorage.setItem('mccPopupTab', id); } catch (e) { /* ignore */ }
	}

	tabs.forEach(function (tab, index) {
		tab.addEventListener('click', function () { activate(tab.getAttribute('data-tab')); });
		tab.addEventListener('keydown', function (e) {
			var next = null;
			if (e.key === 'ArrowRight') { next = tabs[(index + 1) % tabs.length]; }
			if (e.key === 'ArrowLeft') { next = tabs[(index - 1 + tabs.length) % tabs.length]; }
			if (next) { e.preventDefault(); activate(next.getAttribute('data-tab'), true); }
		});
	});

	var saved = null;
	try { saved = window.sessionStorage.getItem('mccPopupTab'); } catch (e) { /* ignore */ }
	activate(saved && box.querySelector('#mcc-panel-' + saved) ? saved : tabs[0].getAttribute('data-tab'));

	/* ------------------------------------------------- conditional show / hide
	 * data-mcc-show="a=x|y;b=z,c=w"
	 *   ";" = AND between groups      "," = OR inside a group      "|" = any of these values
	 */

	function valueOf(field) {
		var els = box.querySelectorAll('[name="mcc_popup[' + field + ']"]');
		var value = '';
		Array.prototype.forEach.call(els, function (el) {
			if (el.type === 'radio') {
				if (el.checked) { value = el.value; }
			} else if (el.type === 'checkbox') {
				value = el.checked ? el.value : (value || '0');
			} else {
				value = el.value;
			}
		});
		return value;
	}

	function passes(expression) {
		return expression.split(';').every(function (group) {
			return group.split(',').some(function (condition) {
				var parts = condition.split('=');
				if (parts.length < 2) { return true; }
				return parts[1].split('|').indexOf(valueOf(parts[0].trim())) !== -1;
			});
		});
	}

	function refresh() {
		Array.prototype.forEach.call(box.querySelectorAll('[data-mcc-show]'), function (el) {
			el.hidden = !passes(el.getAttribute('data-mcc-show'));
		});
	}

	box.addEventListener('change', refresh);
	box.addEventListener('input', refresh);
	refresh();

	/* ----------------------------------------------------------- media picker */

	$(box).on('click', '.mcc-media__select', function (e) {
		e.preventDefault();
		var $wrap = $(this).closest('.mcc-media');
		var frame = $wrap.data('frame');

		if (!frame) {
			frame = wp.media({
				title: i18n.chooseImage,
				button: { text: i18n.useImage },
				library: { type: 'image' },
				multiple: false
			});
			frame.on('select', function () {
				var attachment = frame.state().get('selection').first().toJSON();
				var url = attachment.sizes && attachment.sizes.medium ? attachment.sizes.medium.url : attachment.url;
				$wrap.find('.mcc-media__id').val(attachment.id);
				$wrap.find('.mcc-media__preview').empty().append($('<img>', { src: url, alt: '' }));
				$wrap.addClass('has-image');
			});
			$wrap.data('frame', frame);
		}
		frame.open();
	});

	$(box).on('click', '.mcc-media__remove', function (e) {
		e.preventDefault();
		var $wrap = $(this).closest('.mcc-media');
		$wrap.find('.mcc-media__id').val('0');
		$wrap.find('.mcc-media__preview').empty();
		$wrap.removeClass('has-image');
	});

	/* --------------------------------------------------------- colour pickers */

	if ($.fn.wpColorPicker) { $(box).find('.mcc-color').wpColorPicker(); }

	/* -------------------------------------------- template quick-insert (Bricks / Elementor) */

	$(box).on('change', '.mcc-quick__select', function () {
		var snippet = this.value;
		var area = box.querySelector('.mcc-shortcode');
		if (!snippet || !area) { return; }
		var current = area.value.replace(/\s+$/, '');
		area.value = current ? current + '\n' + snippet : snippet;
		this.value = '';
		area.focus();
	});

	/* ---------------------------------------------------------- content picker */

	function initPicker(root) {
		var hidden = root.querySelector('.mcc-picker__value');
		var chips = root.querySelector('.mcc-picker__chips');
		var search = root.querySelector('.mcc-picker__search');
		var results = root.querySelector('.mcc-picker__results');
		var timer = 0;
		var ticket = 0;

		function selected() {
			return Array.prototype.map.call(chips.children, function (li) { return li.getAttribute('data-id'); });
		}

		function sync() { hidden.value = selected().join(','); }

		function addChip(item) {
			if (selected().indexOf(String(item.id)) !== -1) { return; }
			var li = document.createElement('li');
			li.setAttribute('data-id', item.id);

			var label = document.createElement('span');
			label.textContent = item.title + ' ';
			var type = document.createElement('em');
			type.textContent = item.type;
			label.appendChild(type);

			var remove = document.createElement('button');
			remove.type = 'button';
			remove.className = 'mcc-picker__remove';
			remove.setAttribute('aria-label', i18n.remove || 'Remove');
			remove.innerHTML = '&times;';

			li.appendChild(label);
			li.appendChild(remove);
			chips.appendChild(li);
			sync();
		}

		function showResults(items) {
			results.innerHTML = '';
			if (!items.length) {
				var none = document.createElement('li');
				none.className = 'is-empty';
				none.textContent = i18n.noResults || 'Nothing found.';
				results.appendChild(none);
			}
			items.forEach(function (item) {
				var li = document.createElement('li');
				var button = document.createElement('button');
				button.type = 'button';
				button.textContent = item.title + ' (' + item.type + ')';
				button.addEventListener('click', function () {
					addChip(item);
					results.hidden = true;
					search.value = '';
					search.focus();
				});
				li.appendChild(button);
				results.appendChild(li);
			});
			results.hidden = false;
		}

		function query(term) {
			var mine = ++ticket;
			var url = cfg.ajaxUrl + '?' + new URLSearchParams({ action: 'mcc_popup_search', nonce: cfg.nonce, term: term }).toString();
			fetch(url, { credentials: 'same-origin' })
				.then(function (r) { return r.json(); })
				.then(function (json) {
					if (mine === ticket && json && json.success) { showResults(json.data); }
				})
				.catch(function () { /* network error: stay silent */ });
		}

		chips.addEventListener('click', function (e) {
			var btn = e.target.closest('.mcc-picker__remove');
			if (btn) { btn.closest('li').remove(); sync(); }
		});

		search.addEventListener('input', function () {
			clearTimeout(timer);
			var term = search.value.trim();
			if (term.length < 2) { results.hidden = true; return; }
			timer = setTimeout(function () { query(term); }, 250);
		});

		search.addEventListener('keydown', function (e) {
			if (e.key === 'Enter') { e.preventDefault(); } // Do not submit the post form.
			if (e.key === 'Escape') { results.hidden = true; }
		});

		document.addEventListener('click', function (e) {
			if (!root.contains(e.target)) { results.hidden = true; }
		});
	}

	Array.prototype.forEach.call(box.querySelectorAll('.mcc-picker'), initPicker);
})(jQuery);
