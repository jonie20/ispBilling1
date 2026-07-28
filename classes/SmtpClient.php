<?php

declare(strict_types=1);

/**
 * From-scratch SMTP client over plain PHP streams — no PHPMailer/Composer,
 * consistent with the rest of this project on shared hosting. Supports
 * STARTTLS (port 587, typical) or implicit TLS (port 465), AUTH LOGIN,
 * and building a multipart/mixed MIME message (plain + HTML body, plus
 * an optional file attachment — used for emailing invoice/receipt PDFs).
 */
class SmtpClient
{
    /** @var resource|null */
    private $socket = null;

    public function connect(string $host, int $port, string $encryption, int $timeout = 15): void
    {
        $scheme = $encryption === 'ssl' ? 'ssl://' : 'tcp://';
        $errno = 0;
        $errstr = '';

        $this->socket = @stream_socket_client(
            "$scheme$host:$port",
            $errno,
            $errstr,
            $timeout,
            STREAM_CLIENT_CONNECT
        );

        if ($this->socket === false) {
            $this->socket = null;
            throw new RuntimeException("Could not connect to SMTP server $host:$port — $errstr");
        }

        stream_set_timeout($this->socket, $timeout);

        $this->expect(220, $this->readResponse()); // greeting

        $this->ehlo();

        if ($encryption === 'tls') {
            $this->command('STARTTLS', 220);
            $crypto = @stream_socket_enable_crypto($this->socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
            if ($crypto !== true) {
                throw new RuntimeException('Could not negotiate STARTTLS with the SMTP server.');
            }
            $this->ehlo(); // must re-greet after the TLS upgrade
        }
    }

    public function authenticate(string $username, string $password): void
    {
        $this->command('AUTH LOGIN', 334);
        $this->command(base64_encode($username), 334);
        $this->command(base64_encode($password), 235);
    }

    /**
     * @param string[] $to
     * @param array{filename: string, content: string, mime: string}[] $attachments
     */
    public function send(
        string $fromEmail,
        string $fromName,
        array $to,
        string $subject,
        string $textBody,
        string $htmlBody,
        array $attachments = []
    ): void {
        $this->command('MAIL FROM:<' . $fromEmail . '>', 250);
        foreach ($to as $recipient) {
            $this->command('RCPT TO:<' . $recipient . '>', 250);
        }
        $this->command('DATA', 354);

        $message = $this->buildMimeMessage($fromEmail, $fromName, $to, $subject, $textBody, $htmlBody, $attachments);
        $this->writeRaw($this->dotStuff($message) . "\r\n.\r\n");

        $this->expect(250, $this->readResponse());
    }

    public function close(): void
    {
        if ($this->socket !== null) {
            try {
                $this->writeRaw("QUIT\r\n");
            } catch (Throwable $e) {
                // Ignore — we're closing anyway.
            }
            fclose($this->socket);
            $this->socket = null;
        }
    }

    // -------------------------------------------------------------
    // MIME construction
    // -------------------------------------------------------------

    /**
     * @param array{filename: string, content: string, mime: string}[] $attachments
     */
    private function buildMimeMessage(
        string $fromEmail,
        string $fromName,
        array $to,
        string $subject,
        string $textBody,
        string $htmlBody,
        array $attachments
    ): string {
        $mixedBoundary = 'mixed_' . bin2hex(random_bytes(12));
        $altBoundary = 'alt_' . bin2hex(random_bytes(12));

        $headers = [];
        $headers[] = 'From: ' . $this->encodeHeaderWord($fromName) . ' <' . $fromEmail . '>';
        $headers[] = 'To: ' . implode(', ', $to);
        $headers[] = 'Subject: ' . $this->encodeHeaderWord($subject);
        $headers[] = 'Date: ' . date('r');
        $headers[] = 'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . ($this->hostnameForMessageId($fromEmail)) . '>';
        $headers[] = 'MIME-Version: 1.0';
        $headers[] = 'Content-Type: multipart/mixed; boundary="' . $mixedBoundary . '"';

        $body = "--$mixedBoundary\r\n";
        $body .= "Content-Type: multipart/alternative; boundary=\"$altBoundary\"\r\n\r\n";

        $body .= "--$altBoundary\r\n";
        $body .= "Content-Type: text/plain; charset=UTF-8\r\n";
        $body .= "Content-Transfer-Encoding: base64\r\n\r\n";
        $body .= chunk_split(base64_encode($textBody));

        $body .= "--$altBoundary\r\n";
        $body .= "Content-Type: text/html; charset=UTF-8\r\n";
        $body .= "Content-Transfer-Encoding: base64\r\n\r\n";
        $body .= chunk_split(base64_encode($htmlBody));
        $body .= "--$altBoundary--\r\n";

        foreach ($attachments as $attachment) {
            $body .= "--$mixedBoundary\r\n";
            $body .= 'Content-Type: ' . $attachment['mime'] . '; name="' . $attachment['filename'] . "\"\r\n";
            $body .= "Content-Transfer-Encoding: base64\r\n";
            $body .= 'Content-Disposition: attachment; filename="' . $attachment['filename'] . "\"\r\n\r\n";
            $body .= chunk_split(base64_encode($attachment['content']));
        }

        $body .= "--$mixedBoundary--\r\n";

        return implode("\r\n", $headers) . "\r\n\r\n" . $body;
    }

    private function encodeHeaderWord(string $text): string
    {
        if (preg_match('/^[\x20-\x7E]*$/', $text) === 1) {
            return $text; // plain ASCII, no encoding needed
        }
        return '=?UTF-8?B?' . base64_encode($text) . '?=';
    }

    private function hostnameForMessageId(string $fromEmail): string
    {
        $parts = explode('@', $fromEmail);
        return $parts[1] ?? 'localhost';
    }

    /**
     * SMTP requires any line starting with "." to have an extra "."
     * prepended, so the server doesn't mistake it for the end-of-data
     * marker.
     */
    private function dotStuff(string $message): string
    {
        return preg_replace('/^\./m', '..', $message) ?? $message;
    }

    // -------------------------------------------------------------
    // Low-level command/response handling
    // -------------------------------------------------------------

    private function ehlo(): void
    {
        $host = gethostname() ?: 'localhost';
        $this->writeRaw("EHLO $host\r\n");
        $this->expect(250, $this->readResponse());
    }

    private function command(string $line, int $expectedCode): string
    {
        $this->writeRaw($line . "\r\n");
        $response = $this->readResponse();
        $this->expect($expectedCode, $response);
        return $response;
    }

    private function expect(int $expectedCode, string $response): void
    {
        $actualCode = (int) substr($response, 0, 3);
        if ($actualCode !== $expectedCode) {
            throw new RuntimeException("SMTP error: expected $expectedCode, got: " . trim($response));
        }
    }

    private function readResponse(): string
    {
        $full = '';
        do {
            $line = $this->readLine();
            $full .= $line;
        } while (isset($line[3]) && $line[3] === '-'); // "250-" continues, "250 " is the last line

        return $full;
    }

    private function readLine(): string
    {
        if ($this->socket === null) {
            throw new RuntimeException('Not connected to SMTP server.');
        }
        $line = fgets($this->socket, 4096);
        if ($line === false) {
            $meta = stream_get_meta_data($this->socket);
            if (!empty($meta['timed_out'])) {
                throw new RuntimeException('Connection to SMTP server timed out.');
            }
            throw new RuntimeException('Connection to SMTP server was lost.');
        }
        return $line;
    }

    private function writeRaw(string $data): void
    {
        if ($this->socket === null) {
            throw new RuntimeException('Not connected to SMTP server.');
        }
        $length = strlen($data);
        $written = 0;
        while ($written < $length) {
            $chunk = @fwrite($this->socket, substr($data, $written));
            if ($chunk === false || $chunk === 0) {
                throw new RuntimeException('Connection to SMTP server was lost while sending data.');
            }
            $written += $chunk;
        }
    }
}
