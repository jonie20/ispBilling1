<?php
/**
 * Sidebar navigation. Included by includes/header.php.
 * Expects Auth to already be loaded and the session started.
 * $currentPage should be set by the including page (e.g. 'dashboard').
 */

$currentPage = $currentPage ?? '';
$role = Auth::role();

function navActive(string $page, string $current): string
{
    return $page === $current ? 'active' : '';
}
?>
<aside class="sidebar" id="appSidebar">
    <div class="sidebar-brand">
        <div class="mark">IB</div>
        <div class="name"><?= htmlspecialchars(APP_NAME, ENT_QUOTES) ?></div>
    </div>

    <nav class="sidebar-nav">
        <div class="sidebar-section">Overview</div>
        <a href="<?= APP_URL ?>/index.php" class="sidebar-link <?= navActive('dashboard', $currentPage) ?>">
            <i class="fa-solid fa-gauge"></i> Dashboard
        </a>

        <?php if (Auth::hasRole(['administrator', 'cashier'])): ?>
        <div class="sidebar-section">Customers</div>
        <a href="<?= APP_URL ?>/customer/customers.php" class="sidebar-link <?= navActive('customers', $currentPage) ?>">
            <i class="fa-solid fa-users"></i> Customers
        </a>
        <a href="<?= APP_URL ?>/packages/packages.php" class="sidebar-link <?= navActive('packages', $currentPage) ?>">
            <i class="fa-solid fa-box"></i> Packages
        </a>
        <a href="<?= APP_URL ?>/packages/vouchers.php" class="sidebar-link <?= navActive('vouchers', $currentPage) ?>">
            <i class="fa-solid fa-ticket"></i> Hotspot Vouchers
        </a>
        <?php endif; ?>

        <?php if (Auth::hasRole(['administrator', 'cashier'])): ?>
        <div class="sidebar-section">Billing</div>
        <a href="<?= APP_URL ?>/billing/invoices.php" class="sidebar-link <?= navActive('invoices', $currentPage) ?>">
            <i class="fa-solid fa-file-invoice"></i> Invoices
        </a>
        <a href="<?= APP_URL ?>/billing/payments.php" class="sidebar-link <?= navActive('payments', $currentPage) ?>">
            <i class="fa-solid fa-money-bill-wave"></i> Payments
        </a>
        <a href="<?= APP_URL ?>/billing/mpesa_transactions.php" class="sidebar-link <?= navActive('mpesa', $currentPage) ?>">
            <i class="fa-solid fa-mobile-screen-button"></i> M-Pesa Transactions
        </a>
        <?php endif; ?>

        <?php if (Auth::hasRole('administrator')): ?>
        <div class="sidebar-section">Network</div>
        <a href="<?= APP_URL ?>/routers/routers.php" class="sidebar-link <?= navActive('routers', $currentPage) ?>">
            <i class="fa-solid fa-server"></i> Routers
        </a>
        <?php endif; ?>

        <?php if (Auth::hasRole(['administrator', 'technician', 'cashier'])): ?>
        <div class="sidebar-section">Support</div>
        <a href="<?= APP_URL ?>/support/tickets.php" class="sidebar-link <?= navActive('tickets', $currentPage) ?>">
            <i class="fa-solid fa-headset"></i> Support Tickets
        </a>
        <?php if (Auth::hasRole('technician')): ?>
        <a href="<?= APP_URL ?>/technician/dashboard.php" class="sidebar-link <?= navActive('my_jobs', $currentPage) ?>">
            <i class="fa-solid fa-toolbox"></i> My Assigned Jobs
        </a>
        <?php endif; ?>
        <?php endif; ?>

        <?php if (Auth::hasRole(['administrator', 'cashier'])): ?>
        <a href="<?= APP_URL ?>/reports/overdue.php" class="sidebar-link <?= navActive('overdue', $currentPage) ?>">
            <i class="fa-solid fa-triangle-exclamation"></i> Overdue Invoices
        </a>
        <?php endif; ?>

        <?php if (Auth::hasRole('administrator')): ?>
        <div class="sidebar-section">Reports</div>
        <a href="<?= APP_URL ?>/reports/revenue.php" class="sidebar-link <?= navActive('revenue', $currentPage) ?>">
            <i class="fa-solid fa-chart-line"></i> Revenue
        </a>
        <a href="<?= APP_URL ?>/reports/subscriptions.php" class="sidebar-link <?= navActive('subscriptions', $currentPage) ?>">
            <i class="fa-solid fa-chart-pie"></i> Subscriptions
        </a>
        <?php endif; ?>

        <?php if (Auth::hasRole('super_admin')): ?>
        <div class="sidebar-section">System</div>
        <a href="<?= APP_URL ?>/reports/sms_logs.php" class="sidebar-link <?= navActive('sms_logs', $currentPage) ?>">
            <i class="fa-solid fa-comment-sms"></i> SMS Logs
        </a>
        <a href="<?= APP_URL ?>/reports/email_logs.php" class="sidebar-link <?= navActive('email_logs', $currentPage) ?>">
            <i class="fa-solid fa-envelope"></i> Email Logs
        </a>
        <a href="<?= APP_URL ?>/reports/scheduler_status.php" class="sidebar-link <?= navActive('scheduler', $currentPage) ?>">
            <i class="fa-solid fa-clock-rotate-left"></i> Scheduler Status
        </a>
        <a href="<?= APP_URL ?>/settings.php" class="sidebar-link <?= navActive('settings', $currentPage) ?>">
            <i class="fa-solid fa-gear"></i> Settings
        </a>
        <?php endif; ?>
    </nav>

    <div class="sidebar-foot">
        &copy; <?= date('Y') ?> <?= htmlspecialchars(APP_NAME, ENT_QUOTES) ?>
    </div>
</aside>
