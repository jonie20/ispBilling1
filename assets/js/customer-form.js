/**
 * Shared behaviour for customer/add_customer.php and customer/edit_customer.php.
 */
(function () {
  'use strict';

  document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('customerForm');
    if (!form) return;

    const connectionType = document.getElementById('connection_type');
    const pppoeFields = document.querySelectorAll('.pppoe-field');
    const hotspotFields = document.querySelectorAll('.hotspot-field');

    function toggleConnectionFields() {
      const isPppoe = connectionType.value === 'pppoe';
      pppoeFields.forEach((el) => { el.style.display = isPppoe ? '' : 'none'; });
      hotspotFields.forEach((el) => { el.style.display = isPppoe ? 'none' : ''; });
    }

    if (connectionType) {
      connectionType.addEventListener('change', toggleConnectionFields);
      toggleConnectionFields();
    }

    const useLocationBtn = document.getElementById('useLocationBtn');
    if (useLocationBtn) {
      useLocationBtn.addEventListener('click', function () {
        if (!navigator.geolocation) {
          showToast('Geolocation is not supported by this browser.', 'error');
          return;
        }
        useLocationBtn.disabled = true;
        navigator.geolocation.getCurrentPosition(
          function (pos) {
            document.getElementById('gps_lat').value = pos.coords.latitude.toFixed(7);
            document.getElementById('gps_lng').value = pos.coords.longitude.toFixed(7);
            useLocationBtn.disabled = false;
          },
          function () {
            showToast('Could not get your location.', 'error');
            useLocationBtn.disabled = false;
          }
        );
      });
    }

    form.addEventListener('submit', async function (e) {
      e.preventDefault();
      if (!validateForm(form)) return;

      const alertBox = document.getElementById('formAlert');
      const submitBtn = document.getElementById('customerSubmit');
      const submitText = document.getElementById('customerSubmitText');
      alertBox.style.display = 'none';
      submitBtn.disabled = true;
      const originalText = submitText.textContent;
      submitText.textContent = 'Saving…';

      const formData = new FormData(form);
      const action = formData.get('action');
      const endpoint = action === 'update'
        ? window.APP_URL + '/api/edit_customer.php'
        : window.APP_URL + '/api/add_customer.php';

      try {
        const res = await apiRequest(endpoint, { method: 'POST', body: formData });
        if (res.success) {
          showToast(action === 'update' ? 'Customer updated.' : 'Customer registered.', 'success');
          if (res.router_warning) {
            setTimeout(function () { showToast(res.router_warning, 'error'); }, 300);
          }
          setTimeout(function () {
            window.location.href = window.APP_URL + '/customer/customers.php';
          }, res.router_warning ? 1800 : 600);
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
