<?php
$user = Auth::user();
$initials = '';
if ($user) {
    $parts = preg_split('/\s+/', trim($user['full_name']));
    $initials = strtoupper(substr($parts[0] ?? '', 0, 1) . substr($parts[1] ?? '', 0, 1));
}
?>
<header class="topbar">
    <div style="display:flex; align-items:center; gap:14px;">
        <button class="icon-btn" id="sidebarToggle" aria-label="Toggle sidebar">
            <i class="fa-solid fa-bars"></i>
        </button>
        <div class="topbar-title"><?= htmlspecialchars($pageTitle ?? 'Dashboard', ENT_QUOTES) ?></div>
    </div>

    <div class="topbar-actions">
        <button class="icon-btn" id="themeToggle" aria-label="Toggle dark mode">
            <i class="fa-solid fa-circle-half-stroke"></i>
        </button>
        <button class="icon-btn" aria-label="Notifications">
            <i class="fa-solid fa-bell"></i>
            <span class="badge-dot"></span>
        </button>
        <?php if ($user): ?>
        <div class="user-chip">
            <div class="user-avatar"><?= htmlspecialchars($initials, ENT_QUOTES) ?></div>
            <div class="user-meta">
                <div class="name"><?= htmlspecialchars($user['full_name'], ENT_QUOTES) ?></div>
                <div class="role"><?= htmlspecialchars($user['role_name'], ENT_QUOTES) ?></div>
            </div>
        </div>
        <a href="<?= APP_URL ?>/api/logout.php" class="icon-btn" aria-label="Log out" title="Log out">
            <i class="fa-solid fa-right-from-bracket"></i>
        </a>
        <?php endif; ?>
    </div>
</header>
