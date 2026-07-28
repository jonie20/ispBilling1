/**
 * Lightweight client-side validation helpers. These are a UX convenience
 * only — every field is re-validated server-side, which remains the
 * source of truth for security.
 */
(function () {
  'use strict';

  const rules = {
    required: (v) => v.trim().length > 0,
    email: (v) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v),
    phone: (v) => /^\+?\d{9,15}$/.test(v.replace(/\s/g, '')),
    minLength: (v, len) => v.trim().length >= parseInt(len, 10),
  };

  function showError(field, message) {
    field.classList.add('is-invalid');
    let err = field.parentElement.querySelector('.form-error');
    if (!err) {
      err = document.createElement('div');
      err.className = 'form-error';
      field.parentElement.appendChild(err);
    }
    err.textContent = message;
    err.style.display = 'block';
  }

  function clearError(field) {
    field.classList.remove('is-invalid');
    const err = field.parentElement.querySelector('.form-error');
    if (err) err.style.display = 'none';
  }

  function validateField(field) {
    const ruleAttr = field.getAttribute('data-validate');
    if (!ruleAttr) return true;

    clearError(field);
    const ruleList = ruleAttr.split('|');

    for (const rule of ruleList) {
      const [name, param] = rule.split(':');
      if (typeof rules[name] === 'function' && !rules[name](field.value, param)) {
        const label = field.getAttribute('data-label') || field.name;
        const messages = {
          required: label + ' is required.',
          email: 'Enter a valid email address.',
          phone: 'Enter a valid phone number.',
          minLength: label + ' must be at least ' + param + ' characters.',
        };
        showError(field, messages[name] || 'Invalid value.');
        return false;
      }
    }
    return true;
  }

  window.validateForm = function (form) {
    let valid = true;
    form.querySelectorAll('[data-validate]').forEach((field) => {
      if (!validateField(field)) valid = false;
    });
    return valid;
  };

  document.addEventListener('input', function (e) {
    if (e.target.matches('[data-validate]')) {
      validateField(e.target);
    }
  });
})();
