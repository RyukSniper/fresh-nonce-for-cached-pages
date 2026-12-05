/**
 * Fresh Nonce for Cached Pages - client.
 *
 * Listens in the capture phase, so it runs before the original plugin/theme handlers
 * (usually jQuery delegated handlers, bubbling phase). If no recent nonce is available,
 * the click is held, a fresh nonce is fetched, written into the form/button and the click
 * is replayed. If the fetch fails, the original click goes ahead with the page nonce,
 * so the site never behaves worse than without this plugin.
 */
(function () {
	'use strict';
	var C = window.FNCP;
	if (!C || !C.profiles || !C.profiles.length || !window.fetch || !Element.prototype.closest) return;

	var state = {};
	C.profiles.forEach(function (p) { state[p.id] = { nonce: null, at: 0, pending: null }; });

	function isFresh(p) {
		var s = state[p.id];
		return !!s.nonce && (Date.now() - s.at) < C.maxAge;
	}

	function fetchNonce(p) {
		var s = state[p.id];
		if (s.pending) return s.pending;
		var body = new URLSearchParams();
		body.append('action', C.action);
		body.append('profile', p.id);
		s.pending = fetch(C.ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin', cache: 'no-store' })
			.then(function (r) { return r.json(); })
			.then(function (j) {
				if (j && j.success && j.data && j.data.nonce) { s.nonce = j.data.nonce; s.at = Date.now(); }
				return s.nonce;
			})
			.catch(function () { return null; })
			.then(function (n) { s.pending = null; return n; });
		return s.pending;
	}

	function apply(p, el) {
		var nonce = state[p.id].nonce;
		if (!nonce) return;
		var t = p.target;
		if (t.type === 'attr') {
			el.setAttribute(t.name, nonce);
			if (t.jquery_data && window.jQuery) window.jQuery(el).data(t.jquery_data, nonce);
		} else if (t.type === 'input') {
			var scope = el.closest('form') || document;
			var inputs = scope.querySelectorAll(t.selector);
			for (var i = 0; i < inputs.length; i++) inputs[i].value = nonce;
		}
	}

	// Fetch in advance when the visitor approaches the form, so the click is not delayed.
	function warm(e) {
		var t = e.target;
		if (!t || !t.closest) return;
		C.profiles.forEach(function (p) {
			if (p.warm && !isFresh(p) && t.closest(p.warm)) fetchNonce(p);
		});
	}
	['focusin', 'pointerdown', 'mouseover', 'touchstart'].forEach(function (ev) {
		document.addEventListener(ev, warm, { capture: true, passive: true });
	});

	// Pressing Enter in a form is turned by the browser into a click on its submit button,
	// so a click listener covers keyboard submits too.
	var replaying = false;
	document.addEventListener('click', function (e) {
		if (replaying || !e.target || !e.target.closest) return;
		for (var i = 0; i < C.profiles.length; i++) {
			var p = C.profiles[i];
			var el = e.target.closest(p.trigger);
			if (!el) continue;
			if (isFresh(p)) { apply(p, el); return; } // let the click through
			e.preventDefault();
			e.stopImmediatePropagation();
			fetchNonce(p).then(function () {
				apply(p, el); // no-op if the fetch failed: the page nonce is used, as before
				replaying = true;
				try { el.click(); } finally { replaying = false; }
			});
			return;
		}
	}, true);
})();
