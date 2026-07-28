<?php

declare(strict_types=1);

/**
 * RADIUS protocol wire format (RFC 2865 for auth, RFC 2866 for
 * accounting) — packet header, attribute TLVs, User-Password encryption,
 * and Message-Authenticator (RFC 2869) handling. No library, same
 * from-scratch approach as RouterosApiClient/SmtpClient/PdfWriter — this
 * needs to run on plain PHP with nothing beyond core extensions
 * (hash/mbstring, both bundled).
 *
 * This class only knows the wire format; RadiusServer.php decides what
 * to actually do with a decoded packet (look up a customer, decide
 * accept/reject, etc).
 */
class RadiusPacket
{
    public const ACCESS_REQUEST = 1;
    public const ACCESS_ACCEPT = 2;
    public const ACCESS_REJECT = 3;
    public const ACCOUNTING_REQUEST = 4;
    public const ACCOUNTING_RESPONSE = 5;

    // Standard attribute type numbers used here.
    public const ATTR_USER_NAME = 1;
    public const ATTR_USER_PASSWORD = 2;
    public const ATTR_NAS_IP_ADDRESS = 4;
    public const ATTR_FRAMED_IP_ADDRESS = 8;
    public const ATTR_CALLING_STATION_ID = 31;
    public const ATTR_ACCT_STATUS_TYPE = 40;
    public const ATTR_ACCT_INPUT_OCTETS = 42;
    public const ATTR_ACCT_OUTPUT_OCTETS = 43;
    public const ATTR_ACCT_SESSION_ID = 44;
    public const ATTR_ACCT_SESSION_TIME = 46;
    public const ATTR_FRAMED_PROTOCOL = 7;
    public const ATTR_SESSION_TIMEOUT = 27;
    public const ATTR_VENDOR_SPECIFIC = 26;
    public const ATTR_MESSAGE_AUTHENTICATOR = 80;

    public const ACCT_STATUS_START = 1;
    public const ACCT_STATUS_STOP = 2;
    public const ACCT_STATUS_INTERIM_UPDATE = 3;

    // MikroTik's vendor ID and its Mikrotik-Rate-Limit attribute number,
    // used to hand back a rate limit in an Access-Accept the same way a
    // local PPP/Hotspot profile would.
    public const MIKROTIK_VENDOR_ID = 14988;
    public const MIKROTIK_RATE_LIMIT = 8;

    /**
     * @return array{code: int, identifier: int, authenticator: string, attributes: array<int, string[]>}|null
     *   null if the packet is too short/malformed to be a RADIUS packet at all.
     */
    public static function decode(string $raw): ?array
    {
        if (strlen($raw) < 20) {
            return null;
        }

        $code = ord($raw[0]);
        $identifier = ord($raw[1]);
        $length = (ord($raw[2]) << 8) | ord($raw[3]);
        $authenticator = substr($raw, 4, 16);

        if ($length < 20 || $length > strlen($raw)) {
            return null;
        }

        $attributes = [];
        $offset = 20;
        $end = $length;

        while ($offset < $end) {
            if ($offset + 2 > $end) {
                break; // truncated attribute header — stop rather than read garbage
            }
            $type = ord($raw[$offset]);
            $attrLen = ord($raw[$offset + 1]);
            if ($attrLen < 2 || $offset + $attrLen > $end) {
                break;
            }
            $value = substr($raw, $offset + 2, $attrLen - 2);
            $attributes[$type][] = $value;
            $offset += $attrLen;
        }

        return [
            'code' => $code,
            'identifier' => $identifier,
            'authenticator' => $authenticator,
            'attributes' => $attributes,
        ];
    }

    /**
     * Builds a full response packet (Access-Accept/Reject or
     * Accounting-Response) with a correctly computed Response
     * Authenticator, and a Message-Authenticator attribute if the
     * request included one (RFC 2869 §5.14 — required for a client that
     * sent one itself to accept the reply).
     *
     * @param array<int, string> $attributes type => raw value (single value per type; this server never needs to send a repeated type)
     */
    public static function encodeResponse(
        int $code,
        int $identifier,
        string $requestAuthenticator,
        array $attributes,
        string $secret,
        bool $includeMessageAuthenticator
    ): string {
        $attrBytes = '';
        foreach ($attributes as $type => $value) {
            $attrBytes .= self::encodeAttribute($type, $value);
        }

        if ($includeMessageAuthenticator) {
            // Reserve the slot with zeros first — HMAC is computed over
            // the packet with this attribute's value zeroed, then patched
            // in afterward.
            $attrBytes .= self::encodeAttribute(self::ATTR_MESSAGE_AUTHENTICATOR, str_repeat("\x00", 16));
        }

        $length = 20 + strlen($attrBytes);
        $header = chr($code) . chr($identifier) . chr(($length >> 8) & 0xFF) . chr($length & 0xFF);

        if ($includeMessageAuthenticator) {
            // Compute HMAC-MD5 over the packet as it will be sent, but
            // with the Message-Authenticator's *value* bytes zeroed and
            // the Request Authenticator (not a response one) in the auth
            // field, per RFC 2869.
            $forHmac = $header . $requestAuthenticator . $attrBytes;
            $mac = hash_hmac('md5', $forHmac, $secret, true);
            $attrBytes = substr($attrBytes, 0, -18) . self::encodeAttribute(self::ATTR_MESSAGE_AUTHENTICATOR, $mac);
        }

        // Response Authenticator = MD5(Code+ID+Length+RequestAuthenticator+Attributes+Secret)
        $responseAuthenticator = md5($header . $requestAuthenticator . $attrBytes . $secret, true);

        return $header . $responseAuthenticator . $attrBytes;
    }

    private static function encodeAttribute(int $type, string $value): string
    {
        $len = strlen($value) + 2;
        if ($len > 255) {
            $value = substr($value, 0, 253);
            $len = 255;
        }
        return chr($type) . chr($len) . $value;
    }

    public static function encodeVendorSpecific(int $vendorId, int $vendorType, string $value): string
    {
        $vsaHeader = pack('N', $vendorId) . chr($vendorType) . chr(strlen($value) + 2);
        return $vsaHeader . $value;
    }

    /**
     * RFC 2865 §5.2 — the User-Password attribute is XOR-obfuscated
     * against repeating MD5(secret + previous-16-byte-block) keystream
     * blocks, chained starting from the Request Authenticator. XOR is
     * its own inverse, so encrypt and decrypt are the same operation.
     */
    public static function xorObfuscatePassword(string $password, string $secret, string $requestAuthenticator): string
    {
        $blockCount = (int) ceil(strlen($password) / 16);
        $padded = str_pad($password, $blockCount * 16, "\x00");

        $result = '';
        $previousBlock = $requestAuthenticator;

        for ($i = 0; $i < $blockCount; $i++) {
            $keystream = md5($secret . $previousBlock, true);
            $passwordBlock = substr($padded, $i * 16, 16);
            $cipherBlock = $passwordBlock ^ $keystream;
            $result .= $cipherBlock;
            $previousBlock = $cipherBlock; // next block chains off the *ciphertext*, not the plaintext
        }

        return $result;
    }

    public static function decryptUserPassword(string $encrypted, string $secret, string $requestAuthenticator): string
    {
        // Symmetric — same XOR chain, then trim the zero padding back off.
        return rtrim(self::xorObfuscatePassword($encrypted, $secret, $requestAuthenticator), "\x00");
    }
}
