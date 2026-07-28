/**
 * Shared behaviour for routers/add_router.php and routers/edit_router.php.
 */
(function () {
  'use strict';

  document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('routerForm');
    if (!form) return;

    form.addEventListener('submit', async function (e) {
      e.preventDefault();
      if (!validateForm(form)) return;

      const alertBox = document.getElementById('formAlert');
      const submitBtn = document.getElementById('routerSubmit');
      const submitText = document.getElementById('routerSubmitText');
      alertBox.style.display = 'none';
      submitBtn.disabled = true;
      const originalText = submitText.textContent;
      submitText.textContent = 'Saving…';

      const payload = {};
      new FormData(form).forEach(function (value, key) { payload[key] = value; });

      try {
        const res = await apiRequest(window.APP_URL + '/api/router.php', {
          method: 'POST',
          body: payload,
        });

        if (res.success) {
          showToast(payload.action === 'update' ? 'Router updated.' : 'Router added.', 'success');
          setTimeout(function () {
            window.location.href = window.APP_URL + '/routers/routers.php';
          }, 600);
        } else if (res.errors) {
          const firstError = Object.values(res.errors)[0];
          alertBox.textContent = firstError || 'Please correct the highlighted fields.';
          alertBox.style.display = 'block';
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
