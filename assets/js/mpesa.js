/**
 * M-Pesa behaviour: initiating an STK Push (from billing/invoice_view.php),
 * polling api/mpesa_status.php while waiting for the customer to respond,
 * and manual re-check on billing/mpesa_transactions.php.
 */
(function () {
  'use strict';

  function pollStatus(checkoutId, onUpdate, attempts) {
    attempts = attempts || 0;
    if (attempts > 40) { // ~2 minutes at 3s intervals
      onUpdate({ status: 'timeout', message: 'No response yet. You can check again from M-Pesa Transactions.' });
      return;
    }

    setTimeout(async function () {
      try {
        const res = await fetch(
          window.APP_URL + '/api/mpesa_status.php?checkout_request_id=' + encodeURIComponent(checkoutId)
        );
        const json = await res.json();
        if (!json.success) {
          onUpdate({ status: 'error', message: json.message || 'Could not check status.' });
          return;
        }
        if (json.status === 'pending') {
          pollStatus(checkoutId, onUpdate, attempts + 1);
        } else {
          onUpdate(json);
        }
      } catch (e) {
        pollStatus(checkoutId, onUpdate, attempts + 1);
      }
    }, 3000);
  }

  document.addEventListener('DOMContentLoaded', function () {
    // ---- Toggle the M-Pesa panel open (invoice_view.php) ----
    const showMpesaBtn = document.getElementById('showMpesaPanel');
    const mpesaPanel = document.getElementById('mpesaPanel');
    if (showMpesaBtn && mpesaPanel) {
      showMpesaBtn.addEventListener('click', function () {
        mpesaPanel.style.display = mpesaPanel.style.display === 'none' ? '' : 'none';
        if (mpesaPanel.style.display !== 'none') {
          mpesaPanel.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
      });
    }

    // ---- STK Push trigger (invoice_view.php) ----
    const stkForm = document.getElementById('mpesaStkForm');
    if (stkForm) {
      stkForm.addEventListener('submit', async function (e) {
        e.preventDefault();

        const btn = document.getElementById('mpesaStkSubmit');
        const statusBox = document.getElementById('mpesaStatus');
        const payload = {};
        new FormData(stkForm).forEach(function (value, key) { payload[key] = value; });

        btn.disabled = true;
        statusBox.style.display = 'block';
        statusBox.className = 'alert';
        statusBox.textContent = 'Sending prompt to ' + payload.phone + '…';

        const res = await apiRequest(window.APP_URL + '/api/mpesa_stkpush.php', {
          method: 'POST',
          body: payload,
        });

        if (!res.success) {
          statusBox.className = 'alert alert-error';
          statusBox.textContent = res.message || 'Could not send the STK push.';
          btn.disabled = false;
          return;
        }

        statusBox.textContent = res.message;

        pollStatus(res.checkout_request_id, function (update) {
          if (update.status === 'success') {
            statusBox.className = 'alert alert-success';
            statusBox.textContent = 'Payment received! Reloading…';
            setTimeout(function () { window.location.reload(); }, 1200);
          } else if (update.status === 'failed') {
            statusBox.className = 'alert alert-error';
            statusBox.textContent = update.message || 'Payment was not completed.';
            btn.disabled = false;
          } else {
            statusBox.className = 'alert';
            statusBox.textContent = update.message || 'Still waiting — you can also check later under M-Pesa Transactions.';
            btn.disabled = false;
          }
        });
      });
    }

    // ---- Manual re-check (billing/mpesa_transactions.php) ----
    document.querySelectorAll('.requery-btn').forEach(function (btn) {
      btn.addEventListener('click', async function () {
        btn.disabled = true;
        const res = await apiRequest(window.APP_URL + '/api/mpesa_requery.php', {
          method: 'POST',
          body: { checkout_request_id: btn.dataset.checkoutId },
        });

        if (res.success) {
          showToast('Status: ' + res.status, res.status === 'failed' ? 'error' : 'success');
          if (res.status !== 'pending') {
            setTimeout(function () { window.location.reload(); }, 700);
          } else {
            btn.disabled = false;
          }
        } else {
          showToast(res.message || 'Could not check status.', 'error');
          btn.disabled = false;
        }
      });
    });
  });
})();
