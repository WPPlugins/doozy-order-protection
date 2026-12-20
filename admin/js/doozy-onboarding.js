/**
 * Onboarding JavaScript
 *
 * Page 1 (store) is validated by the browser. Page 2 (login) adds the password
 * checklist, a Show/Hide toggle and a double-submit guard.
 *
 * @package    Doozy_Order_Protection
 * @subpackage Doozy_Order_Protection/admin/js
 */

document.addEventListener('DOMContentLoaded', function() {
	var form = document.getElementById('doozy-onboarding-form');
	if (!form) {
		return;
	}

	var passwordInput = document.getElementById('password');

	function validatePassword(val) {
		return val.length >= 8 &&
			/[A-Z]/.test(val) &&
			/[0-9]/.test(val) &&
			/[^A-Za-z0-9]/.test(val);
	}

	if (passwordInput) {
		passwordInput.addEventListener('input', function() {
			var val = this.value;
			document.getElementById('req-length').className = val.length >= 8 ? 'valid' : 'invalid';
			document.getElementById('req-upper').className = /[A-Z]/.test(val) ? 'valid' : 'invalid';
			document.getElementById('req-number').className = /[0-9]/.test(val) ? 'valid' : 'invalid';
			document.getElementById('req-special').className = /[^A-Za-z0-9]/.test(val) ? 'valid' : 'invalid';
		});

		var toggle = document.querySelector('.doozy-password-toggle');
		if (toggle) {
			toggle.addEventListener('click', function() {
				var show = passwordInput.type === 'password';
				passwordInput.type = show ? 'text' : 'password';
				toggle.textContent = show ? 'Hide' : 'Show';
			});
		}
	}

	// The consent tick is the moment the merchant agrees to connect: wake the Doozy
	// services now so they are running by the time the form is submitted.
	var consent = form.querySelector('input[name="doozy_consent"]');
	var warmed = false;
	if (consent && window.doozyOnboarding) {
		consent.addEventListener('change', function() {
			if (!consent.checked || warmed) {
				return;
			}
			warmed = true;
			var body = new FormData();
			body.append('action', 'doozy_warmup');
			body.append('nonce', window.doozyOnboarding.nonce);
			fetch(window.doozyOnboarding.ajax_url, { method: 'POST', body: body, credentials: 'same-origin' }).catch(function() {});
		});
	}

	form.addEventListener('submit', function(e) {
		if (passwordInput && !validatePassword(passwordInput.value)) {
			e.preventDefault();
			passwordInput.classList.add('error');
			passwordInput.focus();
			return;
		}
		var btn = document.getElementById('doozy-submit-btn');
		if (btn) {
			btn.disabled = true;
		}
		var note = document.getElementById('doozy-connecting');
		if (note && window.doozyOnboarding) {
			note.textContent = window.doozyOnboarding.connecting;
			note.hidden = false;
		}
	});
});
