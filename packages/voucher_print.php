<?php
require_once dirname(__DIR__) . '/config/config.php';

Auth::requireRole(['super_admin', 'administrator', 'cashier']);

$ids = array_filter(array_map('intval', explode(',', (string) ($_GET['ids'] ?? ''))));
if (empty($ids)) {
    die('No vouchers specified.');
}

$db = Database::getInstance();
$placeholders = implode(',', array_fill(0, count($ids), '?'));
$stmt = $db->prepare(
    "SELECT v.code, v.validity_days, p.name AS package_name, p.price
     FROM hotspot_vouchers v INNER JOIN packages p ON p.id = v.package_id
     WHERE v.id IN ($placeholders)
     ORDER BY v.created_at DESC"
);
$stmt->execute(array_values($ids));
$vouchers = $stmt->fetchAll();

$settingsRows = $db->query('SELECT setting_key, setting_value FROM settings')->fetchAll();
$settings = array_column($settingsRows, 'setting_value', 'setting_key');
$companyName = $settings['company_name'] ?? APP_NAME;
$currency = $settings['currency'] ?? 'KES';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Print Vouchers</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: -apple-system, sans-serif; margin: 0; padding: 16px; background: #fff; }
        .no-print { margin-bottom: 16px; }
        .ticket-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; }
        .ticket {
            border: 1.5px dashed #999;
            border-radius: 8px;
            padding: 14px;
            text-align: center;
            page-break-inside: avoid;
        }
        .ticket .company { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: #555; }
        .ticket .package { font-size: 12.5px; font-weight: 600; margin-top: 6px; }
        .ticket .code { font-family: 'Courier New', monospace; font-size: 20px; font-weight: 700; letter-spacing: 0.08em; margin: 8px 0; }
        .ticket .meta { font-size: 10.5px; color: #777; }
        @media print {
            .no-print { display: none; }
            body { padding: 0; }
        }
    </style>
</head>
<body>
    <div class="no-print">
        <button onclick="window.print()">Print</button>
    </div>
    <div class="ticket-grid">
        <?php foreach ($vouchers as $v): ?>
        <div class="ticket">
            <div class="company"><?= htmlspecialchars($companyName, ENT_QUOTES) ?></div>
            <div class="package"><?= htmlspecialchars($v['package_name'], ENT_QUOTES) ?> — <?= $currency ?> <?= number_format((float) $v['price'], 2) ?></div>
            <div class="code"><?= htmlspecialchars($v['code'], ENT_QUOTES) ?></div>
            <div class="meta">Valid <?= (int) $v['validity_days'] ?> day(s) from first use</div>
        </div>
        <?php endforeach; ?>
    </div>
</body>
</html>
