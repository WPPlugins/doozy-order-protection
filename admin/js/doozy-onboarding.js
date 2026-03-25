/**
 * Onboarding wizard JavaScript
 *
 * Handles step navigation, validation, and password strength checks.
 *
 * @package    Doozy_Order_Protection
 * @subpackage Doozy_Order_Protection/admin/js
 */

document.addEventListener('DOMContentLoaded', function() {
	var form = document.getElementById('doozy-onboarding-form');
	var steps = document.querySelectorAll('.doozy-step');
	var progressSteps = document.querySelectorAll('.doozy-progress-step');
	var currentStep = 1;

	// Navigation
	document.querySelectorAll('.doozy-next-step').forEach(function(btn) {
		btn.addEventListener('click', function() {
			if (validateStep(currentStep)) {
				goToStep(currentStep + 1);
			}
		});
	});

	document.querySelectorAll('.doozy-prev-step').forEach(function(btn) {
		btn.addEventListener('click', function() {
			goToStep(currentStep - 1);
		});
	});

	function goToStep(step) {
		steps.forEach(function(s) {
			s.style.display = 'none';
		});
		document.querySelector('.doozy-step[data-step="' + step + '"]').style.display = 'block';

		progressSteps.forEach(function(ps) {
			var psStep = parseInt(ps.dataset.step, 10);
			ps.classList.remove('active', 'completed');
			if (psStep < step) {
				ps.classList.add('completed');
			}
			if (psStep === step) {
				ps.classList.add('active');
			}
		});

		currentStep = step;
	}

	function validateStep(step) {
		var currentStepEl = document.querySelector('.doozy-step[data-step="' + step + '"]');
		var inputs = currentStepEl.querySelectorAll('input[required], select[required]');
		var valid = true;

		inputs.forEach(function(input) {
			if (input.style.display !== 'none' && !input.disabled && !input.value.trim()) {
				input.classList.add('error');
				valid = false;
			} else {
				input.classList.remove('error');
			}
		});

		// Special validation for step 4 (password)
		if (step === 4) {
			var password = document.getElementById('password').value;
			var confirmVal = document.getElementById('password_confirm').value;

			if (!validatePassword(password)) {
				valid = false;
			}
			if (password !== confirmVal) {
				document.getElementById('password-match-error').style.display = 'block';
				valid = false;
			} else {
				document.getElementById('password-match-error').style.display = 'none';
			}
		}

		return valid;
	}

	// Billing Country/State switching
	var billingCountrySelect = document.getElementById('billing_country');
	var billingStateSelect = document.getElementById('billing_state_select');
	var billingStateText = document.getElementById('billing_state_text');
	var billingStateHidden = document.getElementById('billing_state');

	function updateBillingStateField() {
		var isUS = billingCountrySelect.value === 'US';
		billingStateSelect.style.display = isUS ? 'block' : 'none';
		billingStateText.style.display = isUS ? 'none' : 'block';
		billingStateSelect.required = isUS;
		billingStateText.required = !isUS;

		// Update hidden field
		billingStateHidden.value = isUS ? billingStateSelect.value : billingStateText.value;
	}

	billingCountrySelect.addEventListener('change', updateBillingStateField);
	billingStateSelect.addEventListener('change', function() {
		billingStateHidden.value = billingStateSelect.value;
	});
	billingStateText.addEventListener('input', function() {
		billingStateHidden.value = billingStateText.value;
	});
	updateBillingStateField();

	// Password validation
	var passwordInput = document.getElementById('password');
	passwordInput.addEventListener('input', function() {
		var val = this.value;
		document.getElementById('req-length').className = val.length >= 8 ? 'valid' : 'invalid';
		document.getElementById('req-upper').className = /[A-Z]/.test(val) ? 'valid' : 'invalid';
		document.getElementById('req-number').className = /[0-9]/.test(val) ? 'valid' : 'invalid';
		document.getElementById('req-special').className = /[!@#$%^&*(),.?":{}|<>]/.test(val) ? 'valid' : 'invalid';
	});

	function validatePassword(password) {
		return password.length >= 8 &&
		       /[A-Z]/.test(password) &&
		       /[0-9]/.test(password) &&
		       /[!@#$%^&*(),.?":{}|<>]/.test(password);
	}

	// Form submission validation
	form.addEventListener('submit', function(e) {
		if (!validateStep(4)) {
			e.preventDefault();
		}
	});
});
