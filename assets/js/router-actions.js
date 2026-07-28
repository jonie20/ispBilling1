/**
 * Behaviour for routers/routers.php: test connection and delete.
 * (routers/router_view.php has its own inline scripts for reboot/backup/
 * ping/session actions, since those need per-page context.)
 */
(function () {
  'use strict';

  function routerPost(payload) {
    return apiRequest(window.APP_URL + '/api/router.php', { method: 'POST', body: payload });
  }

  document.querySelectorAll('.test-connection-btn').forEach(function (btn) {
    btn.addEventListener('click', async function () {
      btn.disabled = true;
      const res = await routerPost({ action: 'test_connection', id: btn.dataset.id });
      if (res.success) {
        Swal.fire({
          title: 'Connected',
          html: 'Identity: <strong>' + (res.identity || '—') + '</strong><br>'
            + 'RouterOS: ' + (res.version || '—') + '<br>'
            + 'Latency: ' + (res.latency_ms || '—') + 'ms',
          icon: 'success',
        }).then(function () { window.location.reload(); });
      } else {
        Swal.fire('Connection failed', res.message || 'Could not reach this router.', 'error').then(function () {
          window.location.reload();
        });
      }
      btn.disabled = false;
    });
  });

  document.querySelectorAll('.delete-router-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      Swal.fire({
        title: 'Delete ' + btn.dataset.name + '?',
        text: 'This cannot be undone.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Delete',
        confirmButtonColor: '#D64545',
      }).then(async function (result) {
        if (!result.isConfirmed) return;
        const res = await routerPost({ action: 'delete', id: btn.dataset.id });
        if (res.success) {
          showToast('Router deleted.', 'success');
          setTimeout(function () { window.location.reload(); }, 500);
        } else {
          Swal.fire('Cannot delete', res.message || 'Could not delete this router.', 'error');
        }
      });
    });
  });
})();
