<?php
require_once dirname(__DIR__) . '/config/config.php';

if (Auth::check()) {
    header('Location: ' . APP_URL . '/index.php');
    exit;
}

$auth = new Auth();
$mode = isset($_GET['token']) ? 'reset' : 'request';
$message = null;
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
        $error = 'Your session expired. Please refresh the page and try again.';
    } elseif ($mode === 'request') {
        $email = trim((string) ($_POST['email'] ?? ''));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Enter a valid email address.';
        } else {
            $token = $auth->requestPasswordReset($email);
            // Always show the same message, whether or not the email exists,
            // to avoid leaking which addresses have accounts.
            $message = 'If an account exists for that email, a password reset link has been sent.';

            if ($token !== null) {
                $resetLink = APP_URL . '/authentication/forgot_password.php?token=' . urlencode($token);
                Logger::log(null, 'password_reset_requested', 'auth', 'Reset link generated for ' . $email);

                try {
                    (new Email())->sendForgotPassword($email, $resetLink);
                } catch (Throwable $e) {
                    error_log('forgot_password.php — reset email failed: ' . $e->getMessage());
                }

                if (APP_DEBUG) {
                    $message .= ' (DEBUG: ' . htmlspecialchars($resetLink, ENT_QUOTES) . ')';
                }
            }
        }
    } else {
        $token = (string) ($_POST['token'] ?? '');
        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['password_confirmation'] ?? '');

        if (strlen($password) < 8) {
            $error = 'Password must be at least 8 characters.';
        } elseif ($password !== $confirm) {
            $error = 'Passwords do not match.';
        } elseif ($auth->resetPassword($token, $password)) {
            $message = 'Password updated. You can now sign in.';
            $mode = 'done';
        } else {
            $error = 'This reset link is invalid or has expired. Request a new one.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset password — <?= htmlspecialchars(APP_NAME, ENT_QUOTES) ?></title>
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
            <div class="auth-headline">Forgot your password?</div>
            <div class="auth-subline">No problem — we'll help you get back into your account securely.</div>
        </div>
        <div></div>
    </section>

    <section class="auth-form-side">
        <div class="auth-form-card">
            <?php if ($mode === 'request'): ?>
                <h1>Reset your password</h1>
                <p class="sub">Enter the email linked to your account.</p>

                <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error, ENT_QUOTES) ?></div><?php endif; ?>
                <?php if ($message): ?><div class="alert alert-success"><?= $message ?></div><?php endif; ?>

                <form method="post" novalidate>
                    <?= Auth::csrfField() ?>
                    <div class="form-group">
                        <label class="form-label" for="email">Email address</label>
                        <input type="email" id="email" name="email" class="form-control" required>
                    </div>
                    <button type="submit" class="btn btn-primary btn-block">Send reset link</button>
                </form>

            <?php elseif ($mode === 'reset'): ?>
                <h1>Choose a new password</h1>
                <p class="sub">Make it at least 8 characters.</p>

                <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error, ENT_QUOTES) ?></div><?php endif; ?>

                <form method="post" novalidate>
                    <?= Auth::csrfField() ?>
                    <input type="hidden" name="token" value="<?= htmlspecialchars($_GET['token'], ENT_QUOTES) ?>">
                    <div class="form-group">
                        <label class="form-label" for="password">New password</label>
                        <input type="password" id="password" name="password" class="form-control" minlength="8" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="password_confirmation">Confirm password</label>
                        <input type="password" id="password_confirmation" name="password_confirmation" class="form-control" minlength="8" required>
                    </div>
                    <button type="submit" class="btn btn-primary btn-block">Update password</button>
                </form>

            <?php else: ?>
                <h1>All set</h1>
                <div class="alert alert-success"><?= htmlspecialchars($message, ENT_QUOTES) ?></div>
                <a href="<?= APP_URL ?>/authentication/login.php" class="btn btn-primary btn-block">Go to sign in</a>
            <?php endif; ?>

            <div class="auth-form-footer">
                <a href="<?= APP_URL ?>/authentication/login.php">&larr; Back to sign in</a>
            </div>
        </div>
    </section>
</div>
</body>
</html>
