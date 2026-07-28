<?php

declare(strict_types=1);

/**
 * Handles staff authentication (Super Admin, Administrator, Cashier,
 * Technician). Customer portal authentication is handled separately by
 * Customer::login() in the Customer Portal module.
 */
class Auth
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // -------------------------------------------------------------
    // CSRF protection
    // -------------------------------------------------------------

    public static function csrfToken(): string
    {
        if (empty($_SESSION[CSRF_TOKEN_NAME])) {
            $_SESSION[CSRF_TOKEN_NAME] = bin2hex(random_bytes(32));
        }
        return $_SESSION[CSRF_TOKEN_NAME];
    }

    public static function csrfField(): string
    {
        $token = htmlspecialchars(self::csrfToken(), ENT_QUOTES, 'UTF-8');
        return '<input type="hidden" name="' . CSRF_TOKEN_NAME . '" value="' . $token . '">';
    }

    public static function verifyCsrf(?string $token): bool
    {
        if (empty($_SESSION[CSRF_TOKEN_NAME]) || empty($token)) {
            return false;
        }
        return hash_equals($_SESSION[CSRF_TOKEN_NAME], $token);
    }

    // -------------------------------------------------------------
    // Login / logout
    // -------------------------------------------------------------

    /**
     * @return array{success: bool, message: string}
     */
    public function attemptLogin(string $usernameOrEmail, string $password, bool $remember = false): array
    {
        $stmt = $this->db->prepare(
            'SELECT u.*, r.slug AS role_slug, r.name AS role_name
             FROM users u
             INNER JOIN roles r ON r.id = u.role_id
             WHERE (u.username = :login1 OR u.email = :login2)
             LIMIT 1'
        );
        $stmt->execute(['login1' => $usernameOrEmail, 'login2' => $usernameOrEmail]);
        $user = $stmt->fetch();

        if (!$user) {
            // Constant-time-ish behaviour: still run password_verify() on a real,
            // validly-formatted hash to reduce timing signal between "unknown
            // username" and "wrong password". Generated once and cached so it
            // never breaks on a malformed hardcoded string.
            static $dummyHash = null;
            $dummyHash ??= password_hash('dummy-password-for-timing-padding', PASSWORD_BCRYPT, ['cost' => 12]);
            password_verify($password . PASSWORD_PEPPER, $dummyHash);
            return ['success' => false, 'message' => 'Invalid credentials.'];
        }

        if ($this->isLocked($user)) {
            return ['success' => false, 'message' => 'Account temporarily locked due to failed login attempts. Try again later.'];
        }

        if ($user['status'] !== 'active') {
            return ['success' => false, 'message' => 'This account has been disabled. Contact an administrator.'];
        }

        if (!password_verify($password . PASSWORD_PEPPER, $user['password_hash'])) {
            $this->registerFailedAttempt((int) $user['id']);
            return ['success' => false, 'message' => 'Invalid credentials.'];
        }

        $this->clearFailedAttempts((int) $user['id']);
        $this->establishSession($user);

        if ($remember) {
            $this->setRememberToken((int) $user['id']);
        }

        Logger::log((int) $user['id'], 'login', 'auth', 'User logged in');

        return ['success' => true, 'message' => 'Login successful.'];
    }

    private function isLocked(array $user): bool
    {
        if (empty($user['locked_until'])) {
            return false;
        }
        return strtotime((string) $user['locked_until']) > time();
    }

    private function registerFailedAttempt(int $userId): void
    {
        $stmt = $this->db->prepare('SELECT failed_login_attempts FROM users WHERE id = :id');
        $stmt->execute(['id' => $userId]);
        $attempts = (int) $stmt->fetchColumn() + 1;

        $lockedUntil = null;
        if ($attempts >= MAX_LOGIN_ATTEMPTS) {
            $lockedUntil = date('Y-m-d H:i:s', time() + LOGIN_LOCKOUT_MINUTES * 60);
        }

        $stmt = $this->db->prepare(
            'UPDATE users SET failed_login_attempts = :attempts, locked_until = :locked WHERE id = :id'
        );
        $stmt->execute(['attempts' => $attempts, 'locked' => $lockedUntil, 'id' => $userId]);
    }

    private function clearFailedAttempts(int $userId): void
    {
        $stmt = $this->db->prepare(
            'UPDATE users SET failed_login_attempts = 0, locked_until = NULL,
             last_login_at = NOW(), last_login_ip = :ip WHERE id = :id'
        );
        $stmt->execute(['ip' => Logger::clientIp(), 'id' => $userId]);
    }

    private function establishSession(array $user): void
    {
        // Prevent session fixation.
        session_regenerate_id(true);

        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['full_name'] = $user['full_name'];
        $_SESSION['role_slug'] = $user['role_slug'];
        $_SESSION['role_name'] = $user['role_name'];
        $_SESSION['last_activity'] = time();
    }

    private function setRememberToken(int $userId): void
    {
        $token = bin2hex(random_bytes(32));
        $hash = hash('sha256', $token);

        $stmt = $this->db->prepare('UPDATE users SET remember_token = :token WHERE id = :id');
        $stmt->execute(['token' => $hash, 'id' => $userId]);

        setcookie('remember_me', $userId . ':' . $token, [
            'expires' => time() + 60 * 60 * 24 * 30,
            'path' => '/',
            'secure' => (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    public function attemptRememberLogin(): bool
    {
        if (empty($_COOKIE['remember_me']) || !str_contains($_COOKIE['remember_me'], ':')) {
            return false;
        }

        [$userId, $token] = explode(':', $_COOKIE['remember_me'], 2);
        $hash = hash('sha256', $token);

        $stmt = $this->db->prepare(
            'SELECT u.*, r.slug AS role_slug, r.name AS role_name
             FROM users u INNER JOIN roles r ON r.id = u.role_id
             WHERE u.id = :id AND u.remember_token = :token AND u.status = "active" LIMIT 1'
        );
        $stmt->execute(['id' => (int) $userId, 'token' => $hash]);
        $user = $stmt->fetch();

        if (!$user) {
            return false;
        }

        $this->establishSession($user);
        return true;
    }

    public function logout(): void
    {
        $userId = $_SESSION['user_id'] ?? null;

        if ($userId) {
            $stmt = $this->db->prepare('UPDATE users SET remember_token = NULL WHERE id = :id');
            $stmt->execute(['id' => $userId]);
            Logger::log((int) $userId, 'logout', 'auth', 'User logged out');
        }

        $_SESSION = [];
        session_destroy();

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path']);
        }

        setcookie('remember_me', '', time() - 42000, '/');
    }

    // -------------------------------------------------------------
    // Forgot password
    // -------------------------------------------------------------

    public function requestPasswordReset(string $email): ?string
    {
        $stmt = $this->db->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();

        if (!$user) {
            // Do not reveal whether the email exists.
            return null;
        }

        $token = bin2hex(random_bytes(32));
        $expires = date('Y-m-d H:i:s', time() + 3600);

        $stmt = $this->db->prepare(
            'UPDATE users SET password_reset_token = :token, password_reset_expires = :expires WHERE id = :id'
        );
        $stmt->execute(['token' => hash('sha256', $token), 'expires' => $expires, 'id' => $user['id']]);

        return $token;
    }

    public function resetPassword(string $token, string $newPassword): bool
    {
        $stmt = $this->db->prepare(
            'SELECT id FROM users WHERE password_reset_token = :token
             AND password_reset_expires > NOW() LIMIT 1'
        );
        $stmt->execute(['token' => hash('sha256', $token)]);
        $user = $stmt->fetch();

        if (!$user) {
            return false;
        }

        $hash = password_hash($newPassword . PASSWORD_PEPPER, PASSWORD_BCRYPT, ['cost' => 12]);

        $stmt = $this->db->prepare(
            'UPDATE users SET password_hash = :hash, password_reset_token = NULL,
             password_reset_expires = NULL WHERE id = :id'
        );
        $stmt->execute(['hash' => $hash, 'id' => $user['id']]);

        Logger::log((int) $user['id'], 'password_reset', 'auth', 'Password reset via token');

        return true;
    }

    // -------------------------------------------------------------
    // Session / RBAC helpers
    // -------------------------------------------------------------

    public static function check(): bool
    {
        if (empty($_SESSION['user_id'])) {
            return false;
        }

        // Idle timeout enforcement.
        if (isset($_SESSION['last_activity']) &&
            (time() - $_SESSION['last_activity']) > SESSION_LIFETIME * 60) {
            session_unset();
            session_destroy();
            return false;
        }

        $_SESSION['last_activity'] = time();
        return true;
    }

    public static function user(): ?array
    {
        if (!self::check()) {
            return null;
        }
        return [
            'id' => $_SESSION['user_id'],
            'username' => $_SESSION['username'],
            'full_name' => $_SESSION['full_name'],
            'role_slug' => $_SESSION['role_slug'],
            'role_name' => $_SESSION['role_name'],
        ];
    }

    public static function role(): ?string
    {
        return $_SESSION['role_slug'] ?? null;
    }

    public static function hasRole(string|array $roles): bool
    {
        $current = self::role();
        if ($current === null) {
            return false;
        }
        $roles = is_array($roles) ? $roles : [$roles];
        return in_array($current, $roles, true) || $current === 'super_admin';
    }

    /**
     * Redirects to the login page if the user is not authenticated.
     * Call at the top of every protected page.
     */
    public static function requireLogin(): void
    {
        if (!self::check()) {
            header('Location: ' . APP_URL . '/authentication/login.php');
            exit;
        }
    }

    /**
     * Redirects to a "not authorized" state if the user lacks the required role.
     */
    public static function requireRole(string|array $roles): void
    {
        self::requireLogin();
        if (!self::hasRole($roles)) {
            http_response_code(403);
            die('403 — You do not have permission to access this page.');
        }
    }
}
