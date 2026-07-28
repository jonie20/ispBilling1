/**
 * Shared behaviour for packages/add_package.php and packages/edit_package.php.
 */
(function () {
  'use strict';

  document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('packageForm');
    if (!form) return;

    form.addEventListener('submit', async function (e) {
      e.preventDefault();
      if (!validateForm(form)) return;

      const alertBox = document.getElementById('formAlert');
      const submitBtn = document.getElementById('packageSubmit');
      const submitText = document.getElementById('packageSubmitText');
      alertBox.style.display = 'none';
      submitBtn.disabled = true;
      const originalText = submitText.textContent;
      submitText.textContent = 'Saving…';

      const payload = {};
      new FormData(form).forEach(function (value, key) { payload[key] = value; });

      try {
        const res = await apiRequest(window.APP_URL + '/api/package.php', {
          method: 'POST',
          body: payload,
        });

        if (res.success) {
          showToast(payload.action === 'update' ? 'Package updated.' : 'Package created.', 'success');
          setTimeout(function () {
            window.location.href = window.APP_URL + '/packages/packages.php';
          }, 600);
        } else if (res.errors) {
          const firstError = Object.values(res.errors)[0];
          alertBox.textContent = firstError || 'Please correct the highlighted fields.';
          alertBox.style.display = 'block';
          Object.keys(res.errors).forEach(function (field) {
            const input = form.querySelector('[name="' + field + '"]');
            if (input) {
              input.classList.add('is-invalid');
              let err = input.parentElement.querySelector('.form-error');
              if (!err) {
                err = document.createElement('div');
                err.className = 'form-error';
                input.parentElement.appendChild(err);
              }
              err.textContent = res.errors[field];
              err.style.display = 'block';
            }
          });
        } else {
          alertBox.textContent = res.message || 'Something went wrong.';
          alertBox.style.display = 'block';
        }
      } catch (err) {
        alertBox.textContent = 'Network error. Please try again.';
        alertBox.style.display = 'block';
      } finally {
        submitBtn.disabled = false;
        submitText.textContent = originalText;
      }
    });
  });
})();
