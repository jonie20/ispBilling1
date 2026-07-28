/**
 * Core application JS: sidebar toggle, dark/light theme, AJAX helper,
 * and a lightweight toast notification system used across all pages.
 */
(function () {
  'use strict';

  // -------------------------------------------------------------
  // Theme (dark / light)
  // -------------------------------------------------------------
  const THEME_KEY = 'isp_theme';

  function applyStoredTheme() {
    const stored = document.cookie
      .split('; ')
      .find((row) => row.startsWith(THEME_KEY + '='));
    const theme = stored ? stored.split('=')[1] : 'light';
    document.documentElement.setAttribute('data-theme', theme);
  }

  function toggleTheme() {
    const current = document.documentElement.getAttribute('data-theme') || 'light';
    const next = current === 'light' ? 'dark' : 'light';
    document.documentElement.setAttribute('data-theme', next);
    document.cookie = THEME_KEY + '=' + next + ';path=/;max-age=' + 60 * 60 * 24 * 365;
  }

  applyStoredTheme();

  document.addEventListener('DOMContentLoaded', function () {
    const themeBtn = document.getElementById('themeToggle');
    if (themeBtn) themeBtn.addEventListener('click', toggleTheme);

    const sidebarBtn = document.getElementById('sidebarToggle');
    const sidebar = document.querySelector('.sidebar');
    if (sidebarBtn && sidebar) {
      sidebarBtn.addEventListener('click', function () {
        sidebar.classList.toggle('open');
      });
    }
  });

  // -------------------------------------------------------------
  // Toast notifications (no external dependency)
  // -------------------------------------------------------------
  function ensureToastContainer() {
    let el = document.getElementById('toastContainer');
    if (!el) {
      el = document.createElement('div');
      el.id = 'toastContainer';
      el.style.cssText = 'position:fixed;top:16px;right:16px;z-index:9999;display:flex;flex-direction:column;gap:8px;';
      document.body.appendChild(el);
    }
    return el;
  }

  window.showToast = function (message, type) {
    type = type || 'success';
    const container = ensureToastContainer();
    const toast = document.createElement('div');
    const bg = type === 'error' ? '#FDEDED' : '#E8F7EE';
    const color = type === 'error' ? '#9A2E2E' : '#1E7A46';
    toast.textContent = message;
    toast.style.cssText =
      'background:' + bg + ';color:' + color + ';padding:12px 16px;border-radius:8px;' +
      'font-size:13.5px;font-family:var(--font-ui, sans-serif);box-shadow:0 4px 12px rgba(0,0,0,0.12);' +
      'min-width:220px;max-width:340px;opacity:0;transform:translateY(-6px);transition:all .2s ease;';
    container.appendChild(toast);
    requestAnimationFrame(function () {
      toast.style.opacity = '1';
      toast.style.transform = 'translateY(0)';
    });
    setTimeout(function () {
      toast.style.opacity = '0';
      setTimeout(function () { toast.remove(); }, 200);
    }, 4000);
  };

  // -------------------------------------------------------------
  // AJAX helper (fetch wrapper, JSON in/out, CSRF-aware)
  // -------------------------------------------------------------
  window.apiRequest = async function (url, options) {
    options = options || {};
    const csrfInput = document.querySelector('input[name="csrf_token"]');

    const headers = Object.assign(
      { 'X-Requested-With': 'XMLHttpRequest' },
      options.headers || {}
    );

    let body = options.body;
    if (body && !(body instanceof FormData)) {
      headers['Content-Type'] = 'application/json';
      if (csrfInput && typeof body === 'object') {
        body.csrf_token = csrfInput.value;
      }
      body = JSON.stringify(body);
    } else if (body instanceof FormData && csrfInput) {
      body.append('csrf_token', csrfInput.value);
    }

    const response = await fetch(url, Object.assign({}, options, { headers, body }));
    let data;
    try {
      data = await response.json();
    } catch (e) {
      data = { success: false, message: 'Unexpected server response.' };
    }

    if (!response.ok && !data.message) {
      data.message = 'Request failed (' + response.status + ').';
    }

    return data;
  };
})();
