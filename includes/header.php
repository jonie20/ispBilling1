<?php
/**
 * Opens the HTML document and app shell (sidebar + topbar + content wrapper).
 * Every protected page includes this after calling Auth::requireLogin().
 * Expects: $pageTitle, $currentPage, $extraCss (optional array of css filenames)
 */
$pageTitle = $pageTitle ?? APP_NAME;
$extraCss = $extraCss ?? [];
$cdnCss = $cdnCss ?? [];
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES) ?> — <?= htmlspecialchars(APP_NAME, ENT_QUOTES) ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
    <?php foreach ($extraCss as $css): ?>
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/<?= htmlspecialchars($css, ENT_QUOTES) ?>">
    <?php endforeach; ?>
    <?php foreach ($cdnCss as $href): ?>
    <link rel="stylesheet" href="<?= htmlspecialchars($href, ENT_QUOTES) ?>">
    <?php endforeach; ?>
</head>
<body>
<script>window.APP_URL = <?= json_encode(APP_URL) ?>;</script>
<div class="app-shell">
    <?php include ROOT_PATH . '/includes/sidebar.php'; ?>
    <div class="main">
        <?php include ROOT_PATH . '/includes/navbar.php'; ?>
        <div class="content">
