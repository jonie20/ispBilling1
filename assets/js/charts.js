/**
 * Dashboard chart rendering, backed by api/statistics.php. Requires
 * Chart.js to already be loaded (see includes/footer.php $cdnJs).
 */
(function () {
  'use strict';

  const palette = ['#12B3A6', '#1FD6C4', '#E0A62B', '#D64545', '#2E9E5B', '#5B7FDB', '#8B95AF', '#B084E8'];

  function css(name) {
    return getComputedStyle(document.documentElement).getPropertyValue(name).trim();
  }

  function baseOptions(extra) {
    return Object.assign(
      {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { labels: { color: css('--color-text-muted'), boxWidth: 10, font: { size: 11 } } },
        },
        scales: {},
      },
      extra || {}
    );
  }

  async function fetchStats(type, params) {
    const qs = new URLSearchParams(Object.assign({ type }, params || {})).toString();
    const res = await fetch(window.APP_URL + '/api/statistics.php?' + qs);
    const json = await res.json();
    if (!json.success) throw new Error(json.message || 'Failed to load chart data');
    return json.data;
  }

  async function renderRevenue() {
    const el = document.getElementById('chartRevenue');
    if (!el) return;
    const data = await fetchStats('revenue', { days: 14 });
    new Chart(el, {
      type: 'line',
      data: {
        labels: data.labels,
        datasets: [{
          label: 'Revenue (KES)',
          data: data.values,
          borderColor: '#12B3A6',
          backgroundColor: 'rgba(18,179,166,0.12)',
          tension: 0.35,
          fill: true,
          pointRadius: 2,
        }],
      },
      options: baseOptions({
        plugins: { legend: { display: false } },
        scales: {
          x: { ticks: { color: css('--color-text-muted'), font: { size: 11 } }, grid: { display: false } },
          y: { ticks: { color: css('--color-text-muted'), font: { size: 11 } }, grid: { color: css('--color-border') } },
        },
      }),
    });
  }

  async function renderGrowth() {
    const el = document.getElementById('chartGrowth');
    if (!el) return;
    const data = await fetchStats('growth', { months: 6 });
    new Chart(el, {
      type: 'bar',
      data: {
        labels: data.labels,
        datasets: [{
          label: 'New customers',
          data: data.values,
          backgroundColor: '#1FD6C4',
          borderRadius: 4,
          maxBarThickness: 28,
        }],
      },
      options: baseOptions({
        plugins: { legend: { display: false } },
        scales: {
          x: { ticks: { color: css('--color-text-muted'), font: { size: 11 } }, grid: { display: false } },
          y: { ticks: { color: css('--color-text-muted'), font: { size: 11 }, precision: 0 }, grid: { color: css('--color-border') } },
        },
      }),
    });
  }

  async function renderPayments() {
    const el = document.getElementById('chartPayments');
    if (!el) return;
    const data = await fetchStats('payments');
    new Chart(el, {
      type: 'doughnut',
      data: {
        labels: data.labels,
        datasets: [{ data: data.values, backgroundColor: palette, borderWidth: 0 }],
      },
      options: baseOptions({ cutout: '65%' }),
    });
  }

  async function renderPackages() {
    const el = document.getElementById('chartPackages');
    if (!el) return;
    const data = await fetchStats('packages');
    new Chart(el, {
      type: 'bar',
      data: {
        labels: data.labels,
        datasets: [{
          label: 'Active customers',
          data: data.values,
          backgroundColor: '#12B3A6',
          borderRadius: 4,
          maxBarThickness: 24,
        }],
      },
      options: baseOptions({
        indexAxis: 'y',
        plugins: { legend: { display: false } },
        scales: {
          x: { ticks: { color: css('--color-text-muted'), font: { size: 11 }, precision: 0 }, grid: { color: css('--color-border') } },
          y: { ticks: { color: css('--color-text-muted'), font: { size: 11 } }, grid: { display: false } },
        },
      }),
    });
  }

  async function renderRouterStatus() {
    const el = document.getElementById('chartRouterStatus');
    if (!el) return;
    const data = await fetchStats('routers');
    new Chart(el, {
      type: 'pie',
      data: {
        labels: data.labels,
        datasets: [{ data: data.values, backgroundColor: ['#2E9E5B', '#D64545', '#8B95AF'], borderWidth: 0 }],
      },
      options: baseOptions(),
    });
  }

  async function renderRouterTraffic() {
    const el = document.getElementById('chartRouterTraffic');
    if (!el) return;
    const data = await fetchStats('traffic', { top: 5 });
    new Chart(el, {
      type: 'bar',
      data: {
        labels: data.labels,
        datasets: [
          { label: 'Download (GB)', data: data.in, backgroundColor: '#12B3A6', borderRadius: 4 },
          { label: 'Upload (GB)', data: data.out, backgroundColor: '#E0A62B', borderRadius: 4 },
        ],
      },
      options: baseOptions({
        scales: {
          x: { ticks: { color: css('--color-text-muted'), font: { size: 11 } }, grid: { display: false } },
          y: { ticks: { color: css('--color-text-muted'), font: { size: 11 } }, grid: { color: css('--color-border') } },
        },
      }),
    });
  }

  window.ISPCharts = {
    init: function () {
      if (typeof Chart === 'undefined') {
        console.warn('Chart.js not loaded — skipping dashboard charts.');
        return;
      }
      renderRevenue().catch((e) => console.error(e));
      renderGrowth().catch((e) => console.error(e));
      renderPayments().catch((e) => console.error(e));
      renderPackages().catch((e) => console.error(e));
      renderRouterStatus().catch((e) => console.error(e));
      renderRouterTraffic().catch((e) => console.error(e));
    },
  };

  document.addEventListener('DOMContentLoaded', function () {
    if (document.getElementById('chartRevenue')) {
      window.ISPCharts.init();
    }
  });
})();
