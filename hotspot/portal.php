<?php
/**
 * Public self-service Hotspot voucher purchase page. No login required —
 * this is what a walk-up WiFi customer reaches from the "Buy Access"
 * link on the router's own Hotspot login page (see login.html.example).
 * Deliberately a standalone layout, not the admin includes/header.php —
 * that assumes a logged-in staff session and renders the admin sidebar,
 * neither of which makes sense here.
 */
require_once dirname(__DIR__) . '/config/config.php';

$db = Database::getInstance();
$settingsRows = $db->query('SELECT setting_key, setting_value FROM settings')->fetchAll();
$settings = array_column($settingsRows, 'setting_value', 'setting_key');
$companyName = $settings['company_name'] ?? APP_NAME;
$currency = $settings['currency'] ?? 'KES';

$routerId = (int) ($_GET['router_id'] ?? 0);
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Get WiFi Access — <?= htmlspecialchars($companyName, ENT_QUOTES) ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
    <style>
        body { background: var(--color-bg); min-height: 100vh; }
        .portal-wrap { max-width: 480px; margin: 0 auto; padding: 28px 18px 60px; }
        .portal-brand { display: flex; align-items: center; gap: 10px; justify-content: center; margin-bottom: 22px; }
        .portal-brand .mark { width: 34px; height: 34px; border-radius: 9px; background: linear-gradient(135deg, var(--color-signal), #1FD6C4); display: flex; align-items: center; justify-content: center; font-weight: 700; color: var(--color-ink); }
        .portal-brand .name { font-weight: 700; font-size: 17px; }
        .portal-title { text-align: center; font-size: 20px; font-weight: 700; margin-bottom: 4px; }
        .portal-sub { text-align: center; color: var(--color-text-muted); font-size: 13.5px; margin-bottom: 24px; }
        .pkg-card { background: var(--color-surface); border: 1.5px solid var(--color-border); border-radius: 12px; padding: 16px 18px; margin-bottom: 12px; cursor: pointer; transition: border-color .15s ease; }
        .pkg-card:hover { border-color: var(--color-signal); }
        .pkg-card.selected { border-color: var(--color-signal); box-shadow: 0 0 0 3px var(--color-signal-soft); }
        .pkg-card .top { display: flex; justify-content: space-between; align-items: baseline; }
        .pkg-card .pname { font-weight: 700; font-size: 15.5px; }
        .pkg-card .pprice { font-family: var(--font-mono); font-weight: 700; color: var(--color-signal-dark); font-size: 16px; }
        .pkg-card .pmeta { color: var(--color-text-muted); font-size: 12.5px; margin-top: 4px; }
        .voucher-box { text-align: center; padding: 26px 20px; background: var(--color-signal-soft); border-radius: 14px; border: 1.5px dashed var(--color-signal); }
        .voucher-code { font-family: var(--font-mono); font-size: 30px; font-weight: 700; letter-spacing: 0.08em; color: var(--color-ink); margin: 10px 0; }
        .step-hidden { display: none; }
    </style>
</head>
<body>
<div class="portal-wrap">
    <div class="portal-brand">
        <div class="mark">IB</div>
        <div class="name"><?= htmlspecialchars($companyName, ENT_QUOTES) ?></div>
    </div>

    <?= Auth::csrfField() ?>
    <input type="hidden" id="routerId" value="<?= $routerId ?>">

    <!-- Step 1: package selection -->
    <div id="stepPackages">
        <div class="portal-title">Get Internet Access</div>
        <div class="portal-sub">Choose a package to get your WiFi voucher instantly via M-Pesa.</div>
        <div id="packageList">
            <p class="text-muted" style="text-align:center; font-size:13px;">Loading packages…</p>
        </div>
    </div>

    <!-- Step 2: phone number + pay -->
    <div id="stepPay" class="step-hidden">
        <div class="portal-title">Pay for <span id="payPackageName"></span></div>
        <div class="portal-sub">KES <span id="payPackagePrice"></span> — enter your M-Pesa number to receive the payment prompt.</div>

        <div id="payAlert" class="alert alert-error" style="display:none;"></div>

        <form id="payForm">
            <div class="form-group">
                <label class="form-label" for="full_name">Your Name (optional)</label>
                <input type="text" id="full_name" class="form-control" placeholder="Optional">
            </div>
            <div class="form-group">
                <label class="form-label" for="phone">M-Pesa Phone Number *</label>
                <input type="text" id="phone" class="form-control" placeholder="07XXXXXXXX" required>
            </div>
            <button type="submit" class="btn btn-primary btn-block" id="payBtn">
                <span id="payBtnText">Pay Now</span>
            </button>
            <button type="button" class="btn btn-outline btn-block" style="margin-top:8px;" id="backToPackagesBtn">&larr; Back</button>
        </form>
    </div>

    <!-- Step 3: waiting for payment -->
    <div id="stepWaiting" class="step-hidden" style="text-align:center;">
        <div class="portal-title">Check your phone</div>
        <div class="portal-sub" id="waitingMessage">We sent a payment prompt to your phone — enter your M-Pesa PIN to complete the purchase.</div>
        <i class="fa-solid fa-mobile-screen-button" style="font-size:40px; color:var(--color-signal); margin:20px 0;"></i>
    </div>

    <!-- Step 4: success, show voucher -->
    <div id="stepVoucher" class="step-hidden">
        <div class="portal-title">You're all set!</div>
        <div class="voucher-box">
            <div style="font-size:12.5px; color:var(--color-text-muted); text-transform:uppercase; letter-spacing:0.04em;">Your Voucher Code</div>
            <div class="voucher-code" id="voucherCode">--------</div>
            <button type="button" class="btn btn-outline" id="copyCodeBtn" style="padding:6px 14px; font-size:12.5px;">
                <i class="fa-regular fa-copy"></i> Copy Code
            </button>
        </div>
        <p class="text-muted" style="font-size:13px; text-align:center; margin-top:18px;">
            Go back to the WiFi login page and enter this code in the Voucher/PIN box to connect.
            Valid for <span id="voucherValidity"></span> day(s).
        </p>
    </div>

    <!-- Error step -->
    <div id="stepError" class="step-hidden" style="text-align:center;">
        <div class="portal-title" style="color:var(--color-red);">Payment not completed</div>
        <p class="text-muted" id="errorMessage" style="font-size:13.5px;"></p>
        <button type="button" class="btn btn-primary" id="tryAgainBtn">Try Again</button>
    </div>
</div>

<script>window.APP_URL = <?= json_encode(APP_URL) ?>;</script>
<script src="<?= APP_URL ?>/assets/js/app.js"></script>
<script>
const routerId = document.getElementById('routerId').value;
let selectedPackage = null;
let pollTimer = null;

function showStep(id) {
    ['stepPackages', 'stepPay', 'stepWaiting', 'stepVoucher', 'stepError'].forEach(function (s) {
        document.getElementById(s).classList.add('step-hidden');
    });
    document.getElementById(id).classList.remove('step-hidden');
}

async function loadPackages() {
    try {
        const res = await fetch(window.APP_URL + '/api/hotspot_purchase.php?action=list_packages&router_id=' + encodeURIComponent(routerId));
        const json = await res.json();
        const listEl = document.getElementById('packageList');

        if (!json.success || !json.packages.length) {
            listEl.innerHTML = '<p class="text-muted" style="text-align:center; font-size:13px;">No packages available right now — please check back later.</p>';
            return;
        }

        document.getElementById('routerId').value = json.router_id;

        listEl.innerHTML = '';
        json.packages.forEach(function (pkg) {
            const card = document.createElement('div');
            card.className = 'pkg-card';
            card.innerHTML =
                '<div class="top"><div class="pname">' + pkg.name + '</div><div class="pprice">KES ' + parseFloat(pkg.price).toLocaleString() + '</div></div>' +
                '<div class="pmeta">' + pkg.download_speed + '/' + pkg.upload_speed + ' Mbps &middot; ' +
                (pkg.data_limit_gb ? pkg.data_limit_gb + ' GB' : 'Unlimited data') + ' &middot; ' + pkg.validity_days + ' day(s)</div>';
            card.addEventListener('click', function () {
                selectedPackage = pkg;
                document.getElementById('payPackageName').textContent = pkg.name;
                document.getElementById('payPackagePrice').textContent = parseFloat(pkg.price).toLocaleString();
                showStep('stepPay');
            });
            listEl.appendChild(card);
        });
    } catch (e) {
        document.getElementById('packageList').innerHTML = '<p class="text-muted" style="text-align:center; font-size:13px;">Could not load packages. Please refresh.</p>';
    }
}

document.getElementById('backToPackagesBtn').addEventListener('click', function () {
    showStep('stepPackages');
});

document.getElementById('payForm').addEventListener('submit', async function (e) {
    e.preventDefault();
    if (!selectedPackage) return;

    const alertBox = document.getElementById('payAlert');
    const btn = document.getElementById('payBtn');
    const btnText = document.getElementById('payBtnText');
    alertBox.style.display = 'none';
    btn.disabled = true;
    btnText.textContent = 'Sending prompt…';

    const res = await apiRequest(window.APP_URL + '/api/hotspot_purchase.php?action=purchase', {
        method: 'POST',
        body: {
            package_id: selectedPackage.id,
            router_id: document.getElementById('routerId').value,
            phone: document.getElementById('phone').value.trim(),
            full_name: document.getElementById('full_name').value.trim(),
        },
    });

    if (!res.success) {
        alertBox.textContent = res.message || 'Could not start payment.';
        alertBox.style.display = 'block';
        btn.disabled = false;
        btnText.textContent = 'Pay Now';
        return;
    }

    showStep('stepWaiting');
    pollPaymentStatus(res.checkout_request_id);
});

function pollPaymentStatus(checkoutId, attempts) {
    attempts = attempts || 0;
    if (attempts > 40) {
        showStep('stepError');
        document.getElementById('errorMessage').textContent = 'No response received. If you were charged, contact support with your phone number.';
        return;
    }

    pollTimer = setTimeout(async function () {
        try {
            const res = await fetch(window.APP_URL + '/api/hotspot_purchase.php?action=status&checkout_request_id=' + encodeURIComponent(checkoutId));
            const json = await res.json();

            if (json.status === 'pending') {
                pollPaymentStatus(checkoutId, attempts + 1);
            } else if (json.status === 'success' && json.voucher_code) {
                document.getElementById('voucherCode').textContent = json.voucher_code;
                document.getElementById('voucherValidity').textContent = json.validity_days || '';
                showStep('stepVoucher');
            } else if (json.status === 'success') {
                document.getElementById('waitingMessage').textContent = 'Payment received — preparing your voucher…';
                pollPaymentStatus(checkoutId, attempts + 1);
            } else {
                showStep('stepError');
                document.getElementById('errorMessage').textContent = json.message || 'Payment was not completed.';
            }
        } catch (e) {
            pollPaymentStatus(checkoutId, attempts + 1);
        }
    }, 3000);
}

document.getElementById('tryAgainBtn').addEventListener('click', function () {
    showStep('stepPackages');
});

document.getElementById('copyCodeBtn').addEventListener('click', function () {
    const code = document.getElementById('voucherCode').textContent;
    navigator.clipboard.writeText(code).then(function () {
        showToast('Code copied.', 'success');
    });
});

loadPackages();
</script>
</body>
</html>
