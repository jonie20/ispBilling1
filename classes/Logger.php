<?php

declare(strict_types=1);

/**
 * Writes to the activity_logs table. Every meaningful action in the system
 * (login, logout, payment, config change, etc.) should call Logger::log().
 */
class Logger
{
    public static function log(
        ?int $userId,
        string $action,
        string $module,
        ?string $description = null
    ): void {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare(
                'INSERT INTO activity_logs (user_id, action, module, description, ip_address, created_at)
                 VALUES (:user_id, :action, :module, :description, :ip_address, NOW())'
            );
            $stmt->execute([
                'user_id' => $userId,
                'action' => $action,
                'module' => $module,
                'description' => $description,
                'ip_address' => self::clientIp(),
            ]);
        } catch (Throwable $e) {
            // Logging must never break the main request flow.
            error_log('Logger::log failed: ' . $e->getMessage());
        }
    }

    public static function clientIp(): string
    {
        foreach (['HTTP_X_FORWARDED_FOR', 'HTTP_CLIENT_IP', 'REMOTE_ADDR'] as $key) {
            if (!empty($_SERVER[$key])) {
                $ip = explode(',', $_SERVER[$key])[0];
                return trim($ip);
            }
        }
        return '0.0.0.0';
    }
}
