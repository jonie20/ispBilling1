<?php
/**
 * One-off bootstrap script: creates the first Super Admin account.
 * Run once from the command line after importing database/isp.sql and
 * configuring .env, then delete this file (or move it out of the webroot).
 *
 *   php database/seed_admin.php
 *
 * A full step-by-step Installation Wizard (web UI) is delivered in the
 * Installation Wizard module — this script exists so Module 1 is
 * runnable end-to-end on its own.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    die('This script must be run from the command line for security.');
}

require_once dirname(__DIR__) . '/config/config.php';

fwrite(STDOUT, "=== ISP Billing System — Create Super Admin ===\n");

function prompt(string $label, bool $hidden = false): string
{
    fwrite(STDOUT, $label . ': ');
    if ($hidden && stripos(PHP_OS, 'WIN') === false) {
        system('stty -echo');
        $value = trim((string) fgets(STDIN));
        system('stty echo');
        fwrite(STDOUT, "\n");
    } else {
        $value = trim((string) fgets(STDIN));
    }
    return $value;
}

$fullName = prompt('Full name');
$username = prompt('Username');
$email = prompt('Email');
$password = prompt('Password (min 8 chars)', true);

if (strlen($password) < 8) {
    fwrite(STDERR, "Password must be at least 8 characters.\n");
    exit(1);
}

$db = Database::getInstance();

$stmt = $db->prepare('SELECT id FROM roles WHERE slug = "super_admin" LIMIT 1');
$stmt->execute();
$role = $stmt->fetch();

if (!$role) {
    fwrite(STDERR, "The 'super_admin' role was not found. Import database/isp.sql first.\n");
    exit(1);
}

$hash = password_hash($password . PASSWORD_PEPPER, PASSWORD_BCRYPT, ['cost' => 12]);

$stmt = $db->prepare(
    'INSERT INTO users (role_id, full_name, username, email, password_hash, status)
     VALUES (:role_id, :full_name, :username, :email, :password_hash, "active")'
);
$stmt->execute([
    'role_id' => $role['id'],
    'full_name' => $fullName,
    'username' => $username,
    'email' => $email,
    'password_hash' => $hash,
]);

fwrite(STDOUT, "Super Admin account created. You can now sign in at " . APP_URL . "/authentication/login.php\n");
