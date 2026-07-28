/**
 * Behaviour for packages/vouchers.php.
 */
(function () {
  'use strict';

  document.addEventListener('DOMContentLoaded', function () {
    const generateForm = document.getElementById('generateForm');
    if (generateForm) {
      generateForm.addEventListener('submit', async function (e) {
        e.preventDefault();

        const alertBox = document.getElementById('generateAlert');
        const submitBtn = document.getElementById('generateSubmit');
        const submitText = document.getElementById('generateSubmitText');
        alertBox.style.display = 'none';
        submitBtn.disabled = true;
        submitText.textContent = 'Generating…';

        const payload = {
          action: 'generate_batch',
          package_id: document.getElementById('package_id').value,
          router_id: document.getElementById('router_id').value,
          quantity: document.getElementById('quantity').value,
        };

        const res = await apiRequest(window.APP_URL + '/api/voucher.php', { method: 'POST', body: payload });

        if (res.success) {
          let message = 'Generated ' + res.codes.length + ' voucher(s).';
          if (res.router_errors && res.router_errors.length) {
            message += ' ' + res.router_errors.length + ' had router errors — check the router is reachable.';
          }
          showToast(message, res.router_errors && res.router_errors.length ? 'error' : 'success');
          setTimeout(function () { window.location.reload(); }, 1000);
        } else {
          alertBox.textContent = res.message || 'Could not generate vouchers.';
          alertBox.style.display = 'block';
          submitBtn.disabled = false;
          submitText.textContent = 'Generate';
        }
      });
    }

    const refreshBtn = document.getElementById('refreshStatusBtn');
    if (refreshBtn) {
      refreshBtn.addEventListener('click', async function () {
        refreshBtn.disabled = true;
        const res = await apiRequest(window.APP_URL + '/api/voucher.php', {
          method: 'POST',
          body: { action: 'refresh_status', router_id: refreshBtn.dataset.routerId },
        });
        if (res.success) {
          showToast('Checked ' + res.checked + ', updated ' + res.updated + '.', 'success');
          setTimeout(function () { window.location.reload(); }, 700);
        } else {
          showToast(res.message || 'Could not refresh status.', 'error');
          refreshBtn.disabled = false;
        }
      });
    }

    document.querySelectorAll('.delete-voucher-btn').forEach(function (btn) {
      btn.addEventListener('click', function () {
        Swal.fire({
          title: 'Delete voucher ' + btn.dataset.code + '?',
          text: 'This also removes it from the router.',
          icon: 'warning',
          showCancelButton: true,
          confirmButtonText: 'Delete',
          confirmButtonColor: '#D64545',
        }).then(async function (result) {
          if (!result.isConfirmed) return;
          const res = await apiRequest(window.APP_URL + '/api/voucher.php', {
            method: 'POST',
            body: { action: 'delete', id: btn.dataset.id },
          });
          if (res.success) {
            showToast('Voucher deleted.', 'success');
            setTimeout(function () { window.location.reload(); }, 500);
          } else {
            showToast(res.message || 'Could not delete voucher.', 'error');
          }
        });
      });
    });

    const selectAll = document.getElementById('selectAllVouchers');
    if (selectAll) {
      selectAll.addEventListener('change', function () {
        document.querySelectorAll('.voucher-checkbox').forEach(function (cb) { cb.checked = selectAll.checked; });
      });
    }

    const printBtn = document.getElementById('printSelectedBtn');
    if (printBtn) {
      printBtn.addEventListener('click', function () {
        const ids = Array.from(document.querySelectorAll('.voucher-checkbox:checked')).map(function (cb) { return cb.value; });
        if (!ids.length) {
          showToast('Select at least one voucher to print.', 'error');
          return;
        }
        window.open(window.APP_URL + '/packages/voucher_print.php?ids=' + ids.join(','), '_blank');
      });
    }
  });
})();
