/* AT Captcha Guard – frontend */
(function () {
	'use strict';

	var cfg = window.atcaptchaConfig || {};
	var isV3 = cfg.version === 'v3';

	function each(list, fn) {
		Array.prototype.forEach.call(list || [], fn);
	}
	function scopeOf(node) {
		return node && typeof node.querySelectorAll === 'function' ? node : document;
	}
	// Wait for the Google script, but give up after ~30 seconds (e.g. script blocked)
	// instead of polling forever.
	function whenReady(cb, onFail, tries) {
		tries = tries || 0;
		if (window.grecaptcha && typeof window.grecaptcha.ready === 'function') {
			window.grecaptcha.ready(cb);
		} else if (tries < 300) {
			setTimeout(function () { whenReady(cb, onFail, tries + 1); }, 100);
		} else if (typeof onFail === 'function') {
			onFail();
		}
	}

	/* ---------------- Inline error messages ---------------- */
	function wrapOf(el) {
		return el && el.closest ? el.closest('.atcaptcha-wrap') : null;
	}
	function errorBox(wrap) {
		if (!wrap) { return null; }
		var box = wrap.querySelector('.atcaptcha-error');
		if (!box) {
			box = document.createElement(wrap.tagName === 'SPAN' ? 'span' : 'div');
			box.className = 'atcaptcha-error';
			box.setAttribute('role', 'alert');
			box.setAttribute('aria-live', 'assertive');
			wrap.insertBefore(box, wrap.firstChild);
		}
		return box;
	}
	function showError(el, msg) {
		var wrap = wrapOf(el);
		var box = errorBox(wrap);
		if (!box) { return; }
		box.textContent = msg || cfg.msgMissing || 'Please confirm you are not a robot.';
		box.hidden = false;
		wrap.classList.add('atcaptcha-has-error');
		if (typeof wrap.scrollIntoView === 'function') {
			try { wrap.scrollIntoView({ behavior: 'smooth', block: 'center' }); } catch (e) { wrap.scrollIntoView(); }
		}
	}
	function hideError(el) {
		var wrap = wrapOf(el);
		if (!wrap) { return; }
		var box = wrap.querySelector('.atcaptcha-error');
		if (box) { box.hidden = true; box.textContent = ''; }
		wrap.classList.remove('atcaptcha-has-error');
	}

	/* ---------------- v2: checkbox ---------------- */
	function renderV2(scope) {
		if (!window.grecaptcha || typeof window.grecaptcha.render !== 'function') { return; }
		each(scopeOf(scope).querySelectorAll('.atcaptcha-v2'), function (el) {
			if (el.getAttribute('data-atcaptcha-id') !== null) { return; }
			try {
				var id = window.grecaptcha.render(el, {
					sitekey: cfg.siteKey,
					theme: cfg.theme || 'light',
					size: cfg.size || 'normal',
					// Hide the error once ticked.
					callback: function () { hideError(el); }
				});
				el.setAttribute('data-atcaptcha-id', String(id));
			} catch (e) {
				if (window.console) { window.console.warn('[AT Captcha Guard]', e); }
			}
		});
	}
	function resetV2(scope) {
		if (!window.grecaptcha) { return; }
		each(scopeOf(scope).querySelectorAll('.atcaptcha-v2[data-atcaptcha-id]'), function (el) {
			try { window.grecaptcha.reset(parseInt(el.getAttribute('data-atcaptcha-id'), 10)); } catch (e) { /* noop */ }
		});
	}
	// Google calls this once api.js has loaded (render=explicit).
	window.atcaptchaV2Onload = function () { renderV2(document); };

	/* ---------------- v3: hidden token ---------------- */
	function refreshV3(field) {
		return new Promise(function (resolve) {
			whenReady(function () {
				try {
					window.grecaptcha.execute(cfg.siteKey, { action: field.getAttribute('data-action') || 'submit' }).then(function (token) {
						var input = field.querySelector('input[name="atcaptcha_token"]');
						if (input) { input.value = token; }
						resolve(token);
					}, function () { resolve(''); });
				} catch (e) {
					if (window.console) { window.console.warn('[AT Captcha Guard]', e); }
					resolve('');
				}
			}, function () { resolve(''); });
		});
	}
	function refreshAllV3(scope) {
		var jobs = [];
		each(scopeOf(scope).querySelectorAll('.atcaptcha-v3'), function (f) { jobs.push(refreshV3(f)); });
		return Promise.all(jobs);
	}

	// Regular forms (comments, login...): block submit when not ticked and show the error in the form,
	// instead of WordPress' error page.
	if (!isV3) {
		document.addEventListener('submit', function (e) {
			var form = e.target;
			if (!form || form.tagName !== 'FORM' || form.classList.contains('wpcf7-form')) { return; }
			var el = form.querySelector('.atcaptcha-v2[data-atcaptcha-id]');
			if (!el || !window.grecaptcha || typeof window.grecaptcha.getResponse !== 'function') { return; }
			var token = '';
			try { token = window.grecaptcha.getResponse(parseInt(el.getAttribute('data-atcaptcha-id'), 10)); } catch (err) { /* noop */ }
			if (token) { hideError(el); return; }
			e.preventDefault();
			e.stopImmediatePropagation();
			showError(el);
		}, true);
	}

	if (isV3) {
		var start = function () {
			refreshAllV3(document);
			// Tokens live only 2 minutes -> refresh periodically (needed for AJAX forms such as CF7).
			setInterval(function () { refreshAllV3(document); }, cfg.refresh || 100000);
		};
		if (document.readyState === 'loading') {
			document.addEventListener('DOMContentLoaded', start);
		} else {
			start();
		}

		// Regular forms (comments, login...): get a fresh token right on submit.
		document.addEventListener('submit', function (e) {
			var form = e.target;
			if (!form || form.tagName !== 'FORM' || form.classList.contains('wpcf7-form')) { return; }
			var field = form.querySelector('.atcaptcha-v3');
			if (!field) { return; }
			if (form.getAttribute('data-atcaptcha-ok') === '1') {
				form.removeAttribute('data-atcaptcha-ok');
				return;
			}
			e.preventDefault();
			e.stopImmediatePropagation();
			var submitter = e.submitter;
			refreshV3(field).then(function () {
				form.setAttribute('data-atcaptcha-ok', '1');
				if (typeof form.requestSubmit === 'function') {
					try {
						form.requestSubmit(submitter && submitter.form === form ? submitter : undefined);
						return;
					} catch (err) { /* fallback below */ }
				}
				HTMLFormElement.prototype.submit.call(form);
			});
		}, true);
	}

	/* ---------------- Contact Form 7 ---------------- */
	// After each submit (success or error) the token is used up -> get a new one.
	document.addEventListener('wpcf7submit', function (e) {
		var scope = e.target || document;
		if (isV3) { refreshAllV3(scope); } else { resetV2(scope); }
	});
})();
