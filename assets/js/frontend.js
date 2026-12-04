/*!
 * MCC Popup - front end.
 * Plain JavaScript, no dependencies (Bricks does not ship jQuery on the front end).
 *
 * Public API:  window.MCCPopup.open( id ) / .close( id )
 * Events:      document "mcc-popup:open" and "mcc-popup:close" ( detail: { id } )
 * Open from:   <a href="#mcc-popup-ID">, class "mcc-popup-open-ID", [data-mcc-popup-open="ID"],
 *              the popup's own "extra CSS selector", or a URL ending in #mcc-popup-ID.
 * Close from:  any element with class "mcc-popup-close" / [data-mcc-close] / href="#mcc-popup-close".
 */
(function (win, doc) {
	'use strict';

	var popups = {};        // id => state
	var order = [];         // states in DOM order
	var queue = [];         // popups waiting for the open one to close
	var current = null;     // the open popup
	var memory = {};        // fallback when web storage is blocked
	var CLOSE_MS = 300;

	var FOCUSABLE = 'a[href],button:not([disabled]),input:not([disabled]):not([type="hidden"]),select:not([disabled]),textarea:not([disabled]),[tabindex]:not([tabindex="-1"])';

	/* ---------------------------------------------------------------- storage */

	function getStore(kind) {
		try {
			var s = kind === 'session' ? win.sessionStorage : win.localStorage;
			s.setItem('__mcc__', '1');
			s.removeItem('__mcc__');
			return s;
		} catch (e) {
			return null;
		}
	}

	var ls = getStore('local');
	var ss = getStore('session');

	function read(store, key) {
		try {
			if (store) { return store.getItem(key); }
		} catch (e) { /* ignore */ }
		return Object.prototype.hasOwnProperty.call(memory, key) ? memory[key] : null;
	}

	function write(store, key, value) {
		try {
			if (store) { store.setItem(key, value); return; }
		} catch (e) { /* ignore */ }
		memory[key] = value;
	}

	function key(cfg) { return 'mcc_popup_' + cfg.id; }

	/* "version:timestamp". The version is the popup's last-saved time, so editing a popup resets its history. */
	function lastShown(cfg) {
		var raw = read(cfg.freq === 'session' ? ss : ls, key(cfg));
		if (!raw) { return null; }
		var parts = String(raw).split(':');
		if (parseInt(parts[0], 10) !== cfg.ver) { return null; }
		return parseInt(parts[1], 10) || 0;
	}

	function remember(cfg) {
		if (cfg.freq === 'always') { return; }
		write(cfg.freq === 'session' ? ss : ls, key(cfg), cfg.ver + ':' + Date.now());
	}

	/* ------------------------------------------------------------------ rules */

	function expired(cfg) {
		return !cfg.preview && cfg.end > 0 && (Date.now() / 1000) > cfg.end;
	}

	function isMobile() {
		return !!(win.matchMedia && win.matchMedia('(max-width: 767px)').matches);
	}

	/* May this popup open on its own (delay / scroll / exit intent)? */
	function mayAutoOpen(p) {
		var c = p.cfg;
		if (c.preview) { return true; }
		if (expired(c)) { return false; }
		if (c.device === 'desktop' && isMobile()) { return false; }
		if (c.device === 'mobile' && !isMobile()) { return false; }
		if (c.stopClick && read(ls, key(c) + '_c') === String(c.ver)) { return false; }
		if (c.freq === 'always') { return true; }

		var t = lastShown(c);
		if (t === null) { return true; }
		if (c.freq === 'days') { return (Date.now() - t) > c.days * 864e5; }
		return false; // "session" and "once": already shown.
	}

	/* ------------------------------------------------------------ open / close */

	function lockScroll() {
		var root = doc.documentElement;
		var bar = win.innerWidth - root.clientWidth;
		root.style.setProperty('--mcc-sbw', (bar > 0 ? bar : 0) + 'px');
		root.classList.add('mcc-popup-lock');
	}

	function unlockScroll() {
		var root = doc.documentElement;
		root.classList.remove('mcc-popup-lock');
		root.style.removeProperty('--mcc-sbw');
	}

	function primeImages(p) {
		var imgs = p.el.querySelectorAll('img[loading="lazy"]');
		for (var i = 0; i < imgs.length; i++) { imgs[i].loading = 'eager'; }
	}

	function animMs(p) {
		var reduced = win.matchMedia && win.matchMedia('(prefers-reduced-motion: reduce)').matches;
		return (p.cfg.anim === 'none' || reduced) ? 0 : CLOSE_MS;
	}

	function show(p, manual) {
		if (!p || p.open) { return; }
		if (!p.cfg.preview && expired(p.cfg)) { return; }

		if (current && current !== p) {
			if (queue.indexOf(p) === -1) { queue.push(p); }
			return;
		}

		var qi = queue.indexOf(p);
		if (qi > -1) { queue.splice(qi, 1); }

		current = p;
		p.open = true;
		clearTimeout(p.timer);
		p.prevFocus = doc.activeElement;

		primeImages(p);
		p.el.hidden = false;
		p.el.setAttribute('aria-hidden', 'false');
		void p.el.offsetWidth; // Reflow so the CSS transition runs.
		p.el.classList.add('is-open');

		if (p.cfg.modal) {
			lockScroll();
			try { p.dialog.focus({ preventScroll: true }); } catch (e) { p.dialog.focus(); }
		}

		if (!manual && !p.cfg.preview) { remember(p.cfg); }

		// Sliders / galleries inside Bricks or Elementor templates measure themselves while hidden: nudge them.
		win.requestAnimationFrame(function () { win.dispatchEvent(new Event('resize')); });

		fire('mcc-popup:open', p);
	}

	function close(p) {
		if (!p || !p.open) { return; }
		p.open = false;
		p.el.classList.remove('is-open');
		p.el.setAttribute('aria-hidden', 'true');

		p.timer = setTimeout(function () { p.el.hidden = true; }, animMs(p));

		if (p.cfg.modal) {
			unlockScroll();
			if (p.prevFocus && typeof p.prevFocus.focus === 'function' && doc.body.contains(p.prevFocus)) {
				try { p.prevFocus.focus({ preventScroll: true }); } catch (e) { /* ignore */ }
			}
		}

		current = null;
		fire('mcc-popup:close', p);

		var next = queue.shift();
		if (next) { setTimeout(function () { show(next, true); }, animMs(p) + 50); }
	}

	function fire(name, p) {
		try { doc.dispatchEvent(new CustomEvent(name, { detail: { id: p.id } })); } catch (e) { /* old browsers */ }
	}

	/* --------------------------------------------------------------- triggers */

	function auto(p) {
		if (p.fired) { return; }
		p.fired = true;
		show(p, false);
	}

	function bindExit(p) {
		var canHover = win.matchMedia && win.matchMedia('(hover: hover) and (pointer: fine)').matches;

		if (!canHover) { // Touch devices cannot "leave" the page: optional timed fallback.
			if (p.cfg.exitFallback > 0) {
				setTimeout(function () { auto(p); }, p.cfg.exitFallback * 1000);
			}
			return;
		}

		// Arm after a second so a quick mouse flick on arrival does not fire it.
		setTimeout(function () {
			doc.addEventListener('mouseout', function onOut(e) {
				if (!e.relatedTarget && e.clientY <= 0) {
					doc.removeEventListener('mouseout', onOut);
					auto(p);
				}
			});
		}, 1000);
	}

	function bindScroll(p) {
		function check() {
			var h = Math.max(doc.documentElement.scrollHeight, doc.body ? doc.body.scrollHeight : 0, 1);
			var seen = (win.pageYOffset || doc.documentElement.scrollTop || 0) + win.innerHeight;
			if ((seen / h) * 100 >= p.cfg.scroll) {
				win.removeEventListener('scroll', check);
				auto(p);
			}
		}
		win.addEventListener('scroll', check, { passive: true });
	}

	function setup(p) {
		var c = p.cfg;

		if (c.preview) { // Admin preview: show quickly, ignore every rule.
			setTimeout(function () { show(p, true); }, 400);
			return;
		}
		if (c.trigger === 'click') { return; } // Opened by links only.
		if (!mayAutoOpen(p)) { return; }

		primeImages(p); // Start downloading now so it is ready when the trigger fires.

		if (c.trigger === 'scroll') { bindScroll(p); }
		else if (c.trigger === 'exit') { bindExit(p); }
		else { setTimeout(function () { auto(p); }, Math.max(0, c.delay) * 1000); }
	}

	/* ----------------------------------------------------------------- events */

	function byEl(el) {
		if (!el) { return null; }
		var m = /^mcc-popup-(\d+)$/.exec(el.id || '');
		return m ? (popups[m[1]] || null) : null;
	}

	function samePage(a) {
		var href = a.getAttribute('href') || '';
		if (href.charAt(0) === '#') { return true; }
		var strip = function (s) { return String(s).replace(/\/+$/, ''); };
		return a.host === win.location.host && strip(a.pathname) === strip(win.location.pathname);
	}

	doc.addEventListener('click', function (e) {
		var t = e.target;
		if (!t || !t.closest) { return; }
		var el, p, m;

		// Close controls.
		el = t.closest('[data-mcc-close], .mcc-popup-close, a[href="#mcc-popup-close"]');
		if (el) {
			p = byEl(el.closest('.mcc-popup')) || current;
			if (p) {
				if (el.tagName === 'A') { e.preventDefault(); }
				close(p);
			}
			return;
		}

		// The popup's image link: remember the click, close for new tabs / #anchors.
		el = t.closest('[data-mcc-link]');
		if (el) {
			p = byEl(el.closest('.mcc-popup'));
			if (p) {
				if (p.cfg.stopClick) { write(ls, key(p.cfg) + '_c', String(p.cfg.ver)); }
				var href = el.getAttribute('href') || '';
				if (el.getAttribute('target') === '_blank' || href.charAt(0) === '#') { close(p); }
			}
			return;
		}

		// Open controls.
		el = t.closest('[data-mcc-popup-open]');
		if (el) {
			p = popups[parseInt(el.getAttribute('data-mcc-popup-open'), 10)];
			if (p) { e.preventDefault(); show(p, true); }
			return;
		}

		el = t.closest('a[href*="#mcc-popup-"]');
		if (el) {
			m = /#mcc-popup-(\d+)$/.exec(el.getAttribute('href') || '');
			if (m && popups[m[1]] && samePage(el)) {
				e.preventDefault();
				show(popups[m[1]], true);
				return;
			}
		}

		el = t.closest('[class*="mcc-popup-open-"]');
		if (el) {
			m = /(?:^|\s)mcc-popup-open-(\d+)(?:\s|$)/.exec(el.getAttribute('class') || '');
			if (m && popups[m[1]]) {
				e.preventDefault();
				show(popups[m[1]], true);
				return;
			}
		}

		// Per-popup custom selectors.
		for (var i = 0; i < order.length; i++) {
			var sel = order[i].cfg.selector;
			if (!sel) { continue; }
			try {
				if (t.closest(sel)) {
					e.preventDefault();
					show(order[i], true);
					return;
				}
			} catch (err) { /* invalid selector: ignore */ }
		}
	});

	doc.addEventListener('keydown', function (e) {
		if (!current) { return; }

		if (e.key === 'Escape' || e.key === 'Esc') {
			if (current.cfg.esc) { close(current); }
			return;
		}

		if (e.key !== 'Tab' || !current.cfg.modal) { return; }

		// Keep keyboard focus inside the dialog.
		var nodes = current.dialog.querySelectorAll(FOCUSABLE);
		var items = [];
		for (var i = 0; i < nodes.length; i++) {
			if (nodes[i].offsetParent !== null) { items.push(nodes[i]); }
		}
		if (!items.length) { e.preventDefault(); current.dialog.focus(); return; }

		var first = items[0];
		var last = items[items.length - 1];
		var active = doc.activeElement;

		if (!current.dialog.contains(active) || (active === current.dialog && !e.shiftKey)) {
			e.preventDefault();
			first.focus();
		} else if (e.shiftKey && (active === first || active === current.dialog)) {
			e.preventDefault();
			last.focus();
		} else if (!e.shiftKey && active === last) {
			e.preventDefault();
			first.focus();
		}
	});

	function openFromHash() {
		var m = /^#mcc-popup-(\d+)$/.exec(win.location.hash || '');
		if (m && popups[m[1]]) { show(popups[m[1]], true); }
	}

	/* ------------------------------------------------------------------- init */

	function init() {
		var nodes = doc.querySelectorAll('.mcc-popup[data-mcc]');

		for (var i = 0; i < nodes.length; i++) {
			var el = nodes[i];
			var cfg;
			try { cfg = JSON.parse(el.getAttribute('data-mcc')); } catch (e) { continue; }
			if (!cfg || !cfg.id) { continue; }

			// A themed wrapper with transforms would break position:fixed: keep popups as direct children of <body>.
			if (el.parentNode !== doc.body) { doc.body.appendChild(el); }

			var p = {
				id: cfg.id,
				el: el,
				cfg: cfg,
				dialog: el.querySelector('.mcc-popup__dialog'),
				open: false,
				fired: false,
				timer: 0,
				prevFocus: null
			};
			popups[cfg.id] = p;
			order.push(p);
		}

		for (var j = 0; j < order.length; j++) { setup(order[j]); }

		openFromHash();
		win.addEventListener('hashchange', openFromHash);
	}

	win.MCCPopup = {
		open: function (id) { show(popups[id], true); },
		close: function (id) { close(popups[id]); },
		isOpen: function (id) { return !!(popups[id] && popups[id].open); }
	};

	if (doc.readyState === 'loading') {
		doc.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})(window, document);
