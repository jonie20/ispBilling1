/**
 * Behaviour for billing/add_invoice.php: selecting a package autofills
 * amount + VAT, and the total updates live as any of the three money
 * fields change.
 */
(function () {
  'use strict';

  document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('invoiceForm');
    if (!form) return;

    const packageSelect = document.getElementById('package_id');
    const subtotal = document.getElementById('subtotal');
    const vatPercent = document.getElementById('vat_percent');
    const lateFee = document.getElementById('late_fee');
    const totalPreview = document.getElementById('totalPreview');

    function recalcTotal() {
      const sub = parseFloat(subtotal.value) || 0;
      const vat = parseFloat(vatPercent.value) || 0;
      const fee = parseFloat(lateFee.value) || 0;
      const total = sub + (sub * vat / 100) + fee;
      totalPreview.value = 'KES ' + total.toLocaleString('en-KE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    if (packageSelect) {
      packageSelect.addEventListener('change', function () {
        const opt = packageSelect.options[packageSelect.selectedIndex];
        if (opt && opt.dataset.price) {
          subtotal.value = opt.dataset.price;
          vatPercent.value = opt.dataset.vat || vatPercent.value;
          recalcTotal();
        }
      });
    }

    [subtotal, vatPercent, lateFee].forEach(function (el) {
      el.addEventListener('input', recalcTotal);
    });
    recalcTotal();

    form.addEventListener('submit', async function (e) {
      e.preventDefault();
      if (!validateForm(form)) return;

      const alertBox = document.getElementById('formAlert');
      const submitBtn = document.getElementById('invoiceSubmit');
      const submitText = document.getElementById('invoiceSubmitText');
      alertBox.style.display = 'none';
      submitBtn.disabled = true;
      const originalText = submitText.textContent;
      submitText.textContent = 'Saving…';

      const payload = {};
      new FormData(form).forEach(function (value, key) { payload[key] = value; });

      try {
        const res = await apiRequest(window.APP_URL + '/api/invoice.php', {
          method: 'POST',
          body: payload,
        });

        if (res.success) {
          showToast('Invoice created.', 'success');
          setTimeout(function () {
            window.location.href = window.APP_URL + '/billing/invoice_view.php?id=' + res.id;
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
