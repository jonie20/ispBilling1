/**
 * Behaviour for support/add_ticket.php.
 */
(function () {
  'use strict';

  document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('ticketForm');
    if (!form) return;

    const useLocationBtn = document.getElementById('useLocationBtn');
    if (useLocationBtn) {
      useLocationBtn.addEventListener('click', function () {
        const statusEl = document.getElementById('gpsStatus');
        if (!navigator.geolocation) {
          statusEl.textContent = 'Geolocation is not supported by this browser.';
          return;
        }
        useLocationBtn.disabled = true;
        navigator.geolocation.getCurrentPosition(
          function (pos) {
            document.getElementById('gps_lat').value = pos.coords.latitude.toFixed(7);
            document.getElementById('gps_lng').value = pos.coords.longitude.toFixed(7);
            statusEl.textContent = 'Location attached: ' + pos.coords.latitude.toFixed(5) + ', ' + pos.coords.longitude.toFixed(5);
            useLocationBtn.disabled = false;
          },
          function () {
            statusEl.textContent = 'Could not get your location.';
            useLocationBtn.disabled = false;
          }
        );
      });
    }

    form.addEventListener('submit', async function (e) {
      e.preventDefault();
      if (!validateForm(form)) return;

      const alertBox = document.getElementById('formAlert');
      const submitBtn = document.getElementById('ticketSubmit');
      const submitText = document.getElementById('ticketSubmitText');
      alertBox.style.display = 'none';
      submitBtn.disabled = true;
      const originalText = submitText.textContent;
      submitText.textContent = 'Saving…';

      const formData = new FormData(form);

      try {
        const res = await apiRequest(window.APP_URL + '/api/ticket.php', { method: 'POST', body: formData });

        if (res.success) {
          showToast('Ticket created.', 'success');
          setTimeout(function () {
            window.location.href = window.APP_URL + '/support/ticket_view.php?id=' + res.id;
          }, 500);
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
