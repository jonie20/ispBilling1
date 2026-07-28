<?php

declare(strict_types=1);

/**
 * Small shared cURL wrapper for outbound HTTP calls to third-party APIs.
 * classes/Mpesa.php has its own private version that predates this one —
 * left as-is rather than risking a refactor of already-working code.
 * Every new integration (SMS providers now, Email/others later) should
 * use this one instead of writing its own curl_init() boilerplate.
 */
class Http
{
    /**
     * @return array{0: int, 1: string} [http_status, response_body]
     */
    public static function get(string $url, array $headers = [], int $timeout = 15): array
    {
        return self::request($url, 'GET', null, $headers, $timeout);
    }

    /**
     * @return array{0: int, 1: string}
     */
    public static function postJson(string $url, array $payload, array $headers = [], int $timeout = 15): array
    {
        $headers[] = 'Content-Type: application/json';
        return self::request($url, 'POST', json_encode($payload), $headers, $timeout);
    }

    /**
     * @param array<string,string> $payload
     * @return array{0: int, 1: string}
     */
    public static function postForm(string $url, array $payload, array $headers = [], int $timeout = 15): array
    {
        $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        return self::request($url, 'POST', http_build_query($payload), $headers, $timeout);
    }

    /**
     * @return array{0: int, 1: string}
     */
    private static function request(string $url, string $method, ?string $body, array $headers, int $timeout): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $response = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($response === false) {
            $error = curl_error($ch);
            curl_close($ch);
            error_log("Http $method $url failed: $error");
            return [0, json_encode(['error' => $error])];
        }

        curl_close($ch);
        return [$status, $response];
    }
}
