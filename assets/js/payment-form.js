/**
 * Behaviour for the "Record a Payment" panel on billing/payments.php.
 */
(function () {
  'use strict';

  document.addEventListener('DOMContentLoaded', function () {
    const panel = document.getElementById('recordPaymentPanel');
    const showBtn = document.getElementById('showRecordPaymentBtn');
    const cancelBtn = document.getElementById('cancelPaymentBtn');
    const form = document.getElementById('paymentForm');
    if (!form) return;

    if (showBtn && panel) {
      showBtn.addEventListener('click', function () {
        panel.style.display = '';
        panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
      });
    }
    if (cancelBtn && panel) {
      cancelBtn.addEventListener('click', function () {
        panel.style.display = 'none';
      });
    }

    const customerSelect = document.getElementById('customer_id');
    const invoiceSelect = document.getElementById('invoice_id');
    const amountInput = document.getElementById('amount');

    async function loadInvoicesForCustomer(customerId) {
      invoiceSelect.innerHTML = '<option value="">— None (general payment) —</option>';
      if (!customerId) return;

      try {
        const res = await fetch(window.APP_URL + '/api/customer_invoices.php?customer_id=' + encodeURIComponent(customerId));
        const json = await res.json();
        if (json.success) {
          json.data.forEach(function (inv) {
            const opt = document.createElement('option');
            opt.value = inv.id;
            opt.dataset.balance = inv.balance;
            opt.textContent = inv.invoice_number + ' — Balance KES ' + parseFloat(inv.balance).toLocaleString('en-KE', { minimumFractionDigits: 2 });
            invoiceSelect.appendChild(opt);
          });
        }
      } catch (e) {
        // Non-fatal — the cashier can still record a general payment.
      }
    }

    if (customerSelect && !customerSelect.disabled) {
      customerSelect.addEventListener('change', function () {
        loadInvoicesForCustomer(customerSelect.value);
      });
    }

    if (invoiceSelect) {
      invoiceSelect.addEventListener('change', function () {
        const opt = invoiceSelect.options[invoiceSelect.selectedIndex];
        if (opt && opt.dataset.balance) {
          amountInput.value = opt.dataset.balance;
        }
      });
    }

    form.addEventListener('submit', async function (e) {
      e.preventDefault();
      if (!validateForm(form)) return;

      const alertBox = document.getElementById('paymentAlert');
      const submitBtn = document.getElementById('paymentSubmit');
      const submitText = document.getElementById('paymentSubmitText');
      alertBox.style.display = 'none';
      submitBtn.disabled = true;
      const originalText = submitText.textContent;
      submitText.textContent = 'Saving…';

      const payload = {};
      new FormData(form).forEach(function (value, key) { payload[key] = value; });

      try {
        const res = await apiRequest(window.APP_URL + '/api/payment.php', {
          method: 'POST',
          body: payload,
        });

        if (res.success) {
          showToast('Payment recorded.', 'success');
          setTimeout(function () {
            window.location.href = window.APP_URL + '/billing/receipts.php?id=' + res.id;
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
