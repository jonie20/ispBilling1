<?php

declare(strict_types=1);

/**
 * Reversible AES-256-CBC encryption for values the system must be able to
 * read back (PPPoE passwords pushed to MikroTik, router API passwords) —
 * NOT for user login passwords, which stay one-way hashed via password_hash().
 * Key comes from ENCRYPTION_KEY in .env; never hardcode it.
 */
class Crypto
{
    private const CIPHER = 'aes-256-cbc';

    public static function isConfigured(): bool
    {
        return ENCRYPTION_KEY !== '' && ENCRYPTION_KEY !== null;
    }

    public static function encrypt(string $plaintext): string
    {
        $key = self::key();
        $ivLength = openssl_cipher_iv_length(self::CIPHER);
        $iv = random_bytes($ivLength);

        $encrypted = openssl_encrypt($plaintext, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv);
        if ($encrypted === false) {
            throw new RuntimeException('Encryption failed.');
        }

        return base64_encode($iv . $encrypted);
    }

    public static function decrypt(string $payload): ?string
    {
        $key = self::key();
        $raw = base64_decode($payload, true);
        if ($raw === false) {
            return null;
        }

        $ivLength = openssl_cipher_iv_length(self::CIPHER);
        $iv = substr($raw, 0, $ivLength);
        $encrypted = substr($raw, $ivLength);

        $decrypted = openssl_decrypt($encrypted, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv);
        return $decrypted === false ? null : $decrypted;
    }

    private static function key(): string
    {
        $key = ENCRYPTION_KEY;
        if ($key === '' || $key === null) {
            throw new RuntimeException('ENCRYPTION_KEY is not set in .env — cannot encrypt/decrypt sensitive fields.');
        }
        // Normalize to a 32-byte key regardless of the raw .env string length.
        return substr(hash('sha256', $key, true), 0, 32);
    }
}
