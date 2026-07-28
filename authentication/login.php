<?php
require_once dirname(__DIR__) . '/config/config.php';

// Already logged in? Skip straight to the dashboard.
if (Auth::check()) {
    header('Location: ' . APP_URL . '/index.php');
    exit;
}

// Attempt "remember me" auto-login.
$auth = new Auth();
if ($auth->attemptRememberLogin()) {
    header('Location: ' . APP_URL . '/index.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign in — <?= htmlspecialchars(APP_NAME, ENT_QUOTES) ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/login.css">
</head>
<body>
<div class="auth-screen">
    <section class="auth-panel">
        <div class="auth-panel-content">
            <div class="auth-brand">
                <div class="mark">IB</div>
                <div class="name"><?= htmlspecialchars(APP_NAME, ENT_QUOTES) ?></div>
            </div>
            <div class="auth-headline">Run your whole network from one dashboard.</div>
            <div class="auth-subline">Customers, billing, MikroTik routers, PPPoE and Hotspot sessions — all in one place.</div>
        </div>
        <div class="auth-stats">
            <div class="auth-stat"><div class="value">PPPoE</div><div class="label">+ Hotspot control</div></div>
            <div class="auth-stat"><div class="value">M-Pesa</div><div class="label">Daraja payments</div></div>
            <div class="auth-stat"><div class="value">RBAC</div><div class="label">5 staff roles</div></div>
        </div>
    </section>

    <section class="auth-form-side">
        <div class="auth-form-card">
            <h1>Welcome back</h1>
            <p class="sub">Sign in to your admin account to continue.</p>

            <div id="loginAlert" class="alert alert-error" style="display:none;"></div>

            <form id="loginForm" novalidate>
                <?= Auth::csrfField() ?>

                <div class="form-group">
                    <label class="form-label" for="login">Username or email</label>
                    <input type="text" id="login" name="login" class="form-control"
                           data-validate="required" data-label="Username or email" autocomplete="username" required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="password">Password</label>
                    <input type="password" id="password" name="password" class="form-control"
                           data-validate="required" data-label="Password" autocomplete="current-password" required>
                </div>

                <div class="form-group" style="display:flex; align-items:center; justify-content:space-between;">
                    <label class="form-check">
                        <input type="checkbox" name="remember" value="1"> Remember me
                    </label>
                    <a href="<?= APP_URL ?>/authentication/forgot_password.php" style="font-size:13px;">Forgot password?</a>
                </div>

                <button type="submit" class="btn btn-primary btn-block" id="loginSubmit">
                    <span id="loginSubmitText">Sign in</span>
                </button>
            </form>

            <div class="auth-form-footer">
                &copy; <?= date('Y') ?> <?= htmlspecialchars(APP_NAME, ENT_QUOTES) ?>. All rights reserved.
            </div>
        </div>
    </section>
</div>

<script src="<?= APP_URL ?>/assets/js/app.js"></script>
<script src="<?= APP_URL ?>/assets/js/validation.js"></script>
<script>
document.getElementById('loginForm').addEventListener('submit', async function (e) {
    e.preventDefault();
    const form = e.target;
    if (!validateForm(form)) return;

    const alertBox = document.getElementById('loginAlert');
    const submitBtn = document.getElementById('loginSubmit');
    const submitText = document.getElementById('loginSubmitText');
    alertBox.style.display = 'none';
    submitBtn.disabled = true;
    submitText.textContent = 'Signing in…';

    const payload = {
        login: form.login.value,
        password: form.password.value,
        remember: form.remember.checked,
        csrf_token: form.csrf_token.value,
    };

    try {
        const res = await apiRequest('<?= APP_URL ?>/api/login.php', {
            method: 'POST',
            body: payload,
        });

        if (res.success) {
            window.location.href = '<?= APP_URL ?>/index.php';
        } else {
            alertBox.textContent = res.message || 'Login failed.';
            alertBox.style.display = 'block';
        }
    } catch (err) {
        alertBox.textContent = 'Something went wrong. Please try again.';
        alertBox.style.display = 'block';
    } finally {
        submitBtn.disabled = false;
        submitText.textContent = 'Sign in';
    }
});
</script>
</body>
</html>
