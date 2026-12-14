/* AT Captcha Guard – settings page */
jQuery(function ($) {
	'use strict';
	var A = window.atcaptchaAdmin || {};
	var t = A.i18n || {};
	var $radios = $('input[name="atcaptcha_settings[version]"]');

	function toggle() {
		var v = $radios.filter(':checked').val();
		$('.atcaptcha-sec-v2').toggle(v === 'v2');
		$('.atcaptcha-sec-v3').toggle(v === 'v3');
	}
	$radios.on('change', toggle);
	toggle();

	var $out = $('#atcaptcha-test-result');
	function show(html, ok) {
		$out.removeClass('ok err').addClass(ok ? 'ok' : 'err').html(html).show();
	}
	function esc(s) {
		return $('<div>').text(String(s)).html();
	}
	function v2Box() {
		return document.querySelector('#atcaptcha-preview .atcaptcha-v2[data-atcaptcha-id]');
	}

	function getToken() {
		var cfg = window.atcaptchaConfig || {};
		return new Promise(function (resolve, reject) {
			if (!window.grecaptcha) { return reject(t.noScript); }
			if (cfg.version === 'v3') {
				window.grecaptcha.ready(function () {
					window.grecaptcha.execute(cfg.siteKey, { action: 'atcaptcha_test' }).then(resolve, function () { reject(t.noScript); });
				});
			} else {
				var el = v2Box();
				var token = el ? window.grecaptcha.getResponse(parseInt(el.getAttribute('data-atcaptcha-id'), 10)) : '';
				if (!token) { return reject(t.tickFirst); }
				resolve(token);
			}
		});
	}

	$('#atcaptcha-test-btn').on('click', function () {
		if ($radios.filter(':checked').val() !== A.savedVersion) {
			return show(esc(t.saveFirst), false);
		}
		show(esc(t.checking), true);
		getToken().then(function (token) {
			$.post(A.ajaxUrl, { action: 'atcaptcha_test_keys', nonce: A.nonce, token: token })
				.done(function (r) {
					if (!r || !r.success) {
						return show(esc((r && r.data && r.data.message) || t.requestErr), false);
					}
					var d = r.data, lines = [];
					lines.push(d.success ? '&#9989; <strong>' + esc(t.keysOk) + '</strong>' : '&#10060; <strong>' + esc(t.keysBad) + '</strong>');
					if (d.hostname) { lines.push(esc(t.hostname) + ' <code>' + esc(d.hostname) + '</code>'); }
					if (d.score !== undefined && d.score !== null) {
						lines.push(esc(t.score) + ' <strong>' + esc(d.score) + '</strong> (' + esc(t.threshold) + ' ' + esc(d.threshold) + ')' + (d.action ? ' – ' + esc(t.action) + ' <code>' + esc(d.action) + '</code>' : ''));
					}
					if (d.errors && d.errors.length) { lines.push(esc(t.errors) + ' ' + d.errors.map(esc).join(' ')); }
					show(lines.join('<br>'), d.success);
				})
				.fail(function () { show(esc(t.requestErr), false); })
				.always(function () {
					var el = v2Box();
					if (el && window.grecaptcha) { window.grecaptcha.reset(parseInt(el.getAttribute('data-atcaptcha-id'), 10)); }
				});
		}, function (msg) {
			show(esc(msg), false);
		});
	});
});
