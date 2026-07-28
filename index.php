<?php
require_once __DIR__ . '/config/config.php';

Auth::requireRole(['super_admin', 'administrator', 'cashier', 'technician']);

$pageTitle = 'Dashboard';
$currentPage = 'dashboard';
$extraCss = ['dashboard.css'];
$cdnJs = ['https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.4/chart.umd.min.js'];
$extraJs = ['charts.js'];

$dashboard = new Dashboard();
$stats = $dashboard->summaryCounts();
$sessions = $dashboard->onlineOfflineSessions();

$user = Auth::user();

include __DIR__ . '/includes/header.php';
?>

<div class="stat-grid">
    <div class="stat-card">
        <div class="icon"><i class="fa-solid fa-users"></i></div>
        <div class="value mono"><?= number_format((int) $stats['total_customers']) ?></div>
        <div class="label">Total Customers</div>
    </div>
    <div class="stat-card accent-green">
        <div class="icon"><i class="fa-solid fa-user-check"></i></div>
        <div class="value mono"><?= number_format((int) $stats['active_users']) ?></div>
        <div class="label">Active Users</div>
    </div>
    <div class="stat-card accent-amber">
        <div class="icon"><i class="fa-solid fa-user-slash"></i></div>
        <div class="value mono"><?= number_format((int) $stats['suspended_users']) ?></div>
        <div class="label">Suspended Users</div>
    </div>
    <div class="stat-card accent-red">
        <div class="icon"><i class="fa-solid fa-user-xmark"></i></div>
        <div class="value mono"><?= number_format((int) $stats['expired_users']) ?></div>
        <div class="label">Expired Accounts</div>
    </div>
    <div class="stat-card accent-green">
        <div class="icon"><i class="fa-solid fa-sack-dollar"></i></div>
        <div class="value mono">KES <?= number_format((float) $stats['today_revenue'], 2) ?></div>
        <div class="label">Today's Revenue</div>
    </div>
    <div class="stat-card">
        <div class="icon"><i class="fa-solid fa-chart-column"></i></div>
        <div class="value mono">KES <?= number_format((float) $stats['monthly_revenue'], 2) ?></div>
        <div class="label">Monthly Revenue</div>
    </div>
    <div class="stat-card accent-green">
        <div class="icon"><i class="fa-solid fa-wifi"></i></div>
        <div class="value mono"><?= number_format((int) $sessions['pppoe_online']) ?></div>
        <div class="label">Active PPPoE Sessions</div>
    </div>
    <div class="stat-card accent-green">
        <div class="icon"><i class="fa-solid fa-tower-broadcast"></i></div>
        <div class="value mono"><?= number_format((int) $sessions['hotspot_online']) ?></div>
        <div class="label">Active Hotspot Sessions</div>
    </div>
    <div class="stat-card">
        <div class="icon"><i class="fa-solid fa-server"></i></div>
        <div class="value mono"><?= number_format((int) $stats['routers_connected']) ?></div>
        <div class="label">Routers Connected</div>
    </div>
</div>

<div class="panel-grid">
    <div class="card">
        <div class="card-header">Revenue — Last 14 Days</div>
        <div class="card-body">
            <div class="chart-box"><canvas id="chartRevenue"></canvas></div>
        </div>
    </div>
    <div class="card">
        <div class="card-header">Customer Growth</div>
        <div class="card-body">
            <div class="chart-box"><canvas id="chartGrowth"></canvas></div>
        </div>
    </div>
</div>

<div class="panel-grid-3" style="margin-top:16px;">
    <div class="card">
        <div class="card-header">Payments by Method</div>
        <div class="card-body">
            <div class="chart-box chart-box-sm"><canvas id="chartPayments"></canvas></div>
        </div>
    </div>
    <div class="card">
        <div class="card-header">Active Customers by Package</div>
        <div class="card-body">
            <div class="chart-box chart-box-sm"><canvas id="chartPackages"></canvas></div>
        </div>
    </div>
    <div class="card">
        <div class="card-header">Router Status</div>
        <div class="card-body">
            <div class="chart-box chart-box-sm"><canvas id="chartRouterStatus"></canvas></div>
        </div>
    </div>
</div>

<div class="panel-grid" style="margin-top:16px;">
    <div class="card">
        <div class="card-header">Router Traffic — Last 7 Days</div>
        <div class="card-body">
            <div class="chart-box"><canvas id="chartRouterTraffic"></canvas></div>
        </div>
    </div>
    <div class="card">
        <div class="card-header">Welcome, <?= htmlspecialchars(explode(' ', $user['full_name'])[0], ENT_QUOTES) ?></div>
        <div class="card-body">
            <p style="color:var(--color-text-muted); font-size:13.5px;">
                You're signed in as <strong><?= htmlspecialchars($user['role_name'], ENT_QUOTES) ?></strong>.
                Charts fill in automatically as customers, payments, packages and
                routers are added — full drill-down reports live under
                <a href="<?= APP_URL ?>/reports/revenue.php">Reports</a>.
            </p>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
