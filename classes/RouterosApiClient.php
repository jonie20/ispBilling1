<?php

declare(strict_types=1);

/**
 * Pure-PHP RouterOS API protocol client. No Composer dependency on
 * purpose — this needs to run on plain shared hosting/cPanel with
 * nothing beyond stock PHP sockets.
 *
 * Protocol reference: each "sentence" sent to/from RouterOS is a
 * sequence of length-prefixed "words" ending in a zero-length word.
 * Commands look like ["/ppp/secret/add", "=name=alice", "=password=x"].
 * Replies come back tagged !re (a result row), !done (command finished,
 * may carry a =ret= attribute), !trap (an error for this command), or
 * !fatal (connection is being closed by the router).
 *
 * Login: supports both the modern (RouterOS >= 6.43) plain login and
 * the legacy MD5 challenge-response, since ISP hardware in the field
 * spans many RouterOS versions.
 */
class RouterosApiClient
{
    /** @var resource|null */
    private $socket = null;
    private bool $loggedIn = false;

    public function connect(string $host, int $port, int $timeout = 5): bool
    {
        $errno = 0;
        $errstr = '';
        $this->socket = @stream_socket_client(
            "tcp://$host:$port",
            $errno,
            $errstr,
            $timeout,
            STREAM_CLIENT_CONNECT
        );

        if ($this->socket === false) {
            $this->socket = null;
            throw new RuntimeException("Could not connect to $host:$port — $errstr");
        }

        stream_set_timeout($this->socket, $timeout);

        return true;
    }

    public function connectTls(string $host, int $port, int $timeout = 5): bool
    {
        $context = stream_context_create([
            'ssl' => [
                'verify_peer' => false,
                'verify_peer_name' => false,
                'allow_self_signed' => true,
            ],
        ]);

        $errno = 0;
        $errstr = '';
        $this->socket = @stream_socket_client(
            "tls://$host:$port",
            $errno,
            $errstr,
            $timeout,
            STREAM_CLIENT_CONNECT,
            $context
        );

        if ($this->socket === false) {
            $this->socket = null;
            throw new RuntimeException("Could not connect (TLS) to $host:$port — $errstr");
        }

        stream_set_timeout($this->socket, $timeout);

        return true;
    }

    /**
     * @throws RuntimeException on invalid credentials or connection failure
     */
    public function login(string $username, string $password): void
    {
        $this->write('/login', ['name' => $username, 'password' => $password]);
        $response = $this->readSentences();

        $done = $this->findByType($response, '!done');
        $trap = $this->findByType($response, '!trap');

        if ($trap !== null) {
            throw new RuntimeException('Login failed: ' . ($trap['message'] ?? 'invalid credentials'));
        }

        if ($done !== null && isset($done['ret'])) {
            // Legacy RouterOS (< 6.43): challenge-response using MD5.
            $challenge = pack('H*', $done['ret']);
            $hash = md5(chr(0) . $password . $challenge, true);
            $this->write('/login', ['name' => $username, 'response' => '00' . bin2hex($hash)]);
            $response = $this->readSentences();
            $trap = $this->findByType($response, '!trap');
            if ($trap !== null) {
                throw new RuntimeException('Login failed: ' . ($trap['message'] ?? 'invalid credentials'));
            }
        }

        $this->loggedIn = true;
    }

    /**
     * Sends a command and returns all !re rows as an array of
     * attribute => value maps. Throws on !trap (router-side error).
     *
     * @param string $command e.g. '/ppp/secret/print'
     * @param array<string,string> $params e.g. ['name' => 'alice'] becomes =name=alice;
     *   use a leading '?' key like ['?name' => 'alice'] for query filters,
     *   or pass raw words via $rawWords for anything more complex.
     * @param string[] $rawWords additional raw API words appended verbatim
     * @return array<int, array<string,string>>
     */
    public function command(string $command, array $params = [], array $rawWords = []): array
    {
        $words = [$command];
        foreach ($params as $key => $value) {
            if (str_starts_with($key, '?')) {
                $words[] = '?' . substr($key, 1) . '=' . $value;
            } else {
                $words[] = "=$key=$value";
            }
        }
        foreach ($rawWords as $word) {
            $words[] = $word;
        }

        $this->writeSentence($words);
        $sentences = $this->readSentences();

        $trap = $this->findByType($sentences, '!trap');
        if ($trap !== null) {
            throw new RuntimeException('RouterOS error: ' . ($trap['message'] ?? 'command failed'));
        }

        $rows = [];
        foreach ($sentences as $sentence) {
            if ($sentence['_type'] === '!re') {
                unset($sentence['_type']);
                $rows[] = $sentence;
            }
        }

        return $rows;
    }

    public function close(): void
    {
        if ($this->socket !== null) {
            fclose($this->socket);
            $this->socket = null;
        }
        $this->loggedIn = false;
    }

    public function isConnected(): bool
    {
        return $this->socket !== null;
    }

    // -------------------------------------------------------------
    // Low-level protocol: word length encoding, sentence read/write
    // -------------------------------------------------------------

    private function write(string $command, array $params = []): void
    {
        $words = [$command];
        foreach ($params as $key => $value) {
            $words[] = "=$key=$value";
        }
        $this->writeSentence($words);
    }

    /**
     * @param string[] $words
     */
    private function writeSentence(array $words): void
    {
        foreach ($words as $word) {
            $this->writeWord($word);
        }
        $this->writeWord(''); // terminating zero-length word
    }

    private function writeWord(string $word): void
    {
        $this->writeLength(strlen($word));
        $this->socketWrite($word);
    }

    private function writeLength(int $length): void
    {
        if ($length < 0x80) {
            $this->socketWrite(chr($length));
        } elseif ($length < 0x4000) {
            $length |= 0x8000;
            $this->socketWrite(chr(($length >> 8) & 0xFF) . chr($length & 0xFF));
        } elseif ($length < 0x200000) {
            $length |= 0xC00000;
            $this->socketWrite(chr(($length >> 16) & 0xFF) . chr(($length >> 8) & 0xFF) . chr($length & 0xFF));
        } elseif ($length < 0x10000000) {
            $length |= 0xE0000000;
            $this->socketWrite(
                chr(($length >> 24) & 0xFF) . chr(($length >> 16) & 0xFF)
                . chr(($length >> 8) & 0xFF) . chr($length & 0xFF)
            );
        } else {
            $this->socketWrite(chr(0xF0));
            $this->socketWrite(
                chr(($length >> 24) & 0xFF) . chr(($length >> 16) & 0xFF)
                . chr(($length >> 8) & 0xFF) . chr($length & 0xFF)
            );
        }
    }

    /**
     * Reads sentences until a !done, !trap (final for this tag), or
     * !fatal is seen. RouterOS can send multiple !re rows before the
     * closing !done for print-style commands.
     *
     * @return array<int, array<string,mixed>>
     */
    private function readSentences(): array
    {
        $sentences = [];

        while (true) {
            $words = $this->readSentenceWords();
            if (empty($words)) {
                continue;
            }

            $type = array_shift($words);
            $attrs = ['_type' => $type];

            foreach ($words as $word) {
                if ($word === '') {
                    continue;
                }
                if ($word[0] === '=') {
                    $eqPos = strpos($word, '=', 1);
                    if ($eqPos !== false) {
                        $key = substr($word, 1, $eqPos - 1);
                        $value = substr($word, $eqPos + 1);
                        $attrs[$key] = $value;
                    }
                } elseif ($word[0] === '!') {
                    // nested tag marker, ignore
                    continue;
                }
            }

            $sentences[] = $attrs;

            if (in_array($type, ['!done', '!trap', '!fatal'], true)) {
                // For print-style commands RouterOS sends many !re then a
                // final !done — stop once we've seen the terminator.
                if ($type === '!done' || $type === '!fatal') {
                    break;
                }
                if ($type === '!trap') {
                    // A !trap is usually immediately followed by !done.
                    // Consume it so it isn't left dangling on the socket.
                    $next = $this->readSentenceWords();
                    if (!empty($next) && $next[0] === '!done') {
                        // swallow
                    }
                    break;
                }
            }
        }

        return $sentences;
    }

    /**
     * @return string[]
     */
    private function readSentenceWords(): array
    {
        $words = [];
        while (true) {
            $length = $this->readLength();
            if ($length === 0) {
                break;
            }
            $words[] = $this->socketRead($length);
        }
        return $words;
    }

    private function readLength(): int
    {
        $byte1 = ord($this->socketRead(1));

        if (($byte1 & 0x80) === 0x00) {
            return $byte1;
        }
        if (($byte1 & 0xC0) === 0x80) {
            $byte2 = ord($this->socketRead(1));
            return (($byte1 & 0x3F) << 8) + $byte2;
        }
        if (($byte1 & 0xE0) === 0xC0) {
            $bytes = $this->socketRead(2);
            return (($byte1 & 0x1F) << 16) + (ord($bytes[0]) << 8) + ord($bytes[1]);
        }
        if (($byte1 & 0xF0) === 0xE0) {
            $bytes = $this->socketRead(3);
            return (($byte1 & 0x0F) << 24) + (ord($bytes[0]) << 16) + (ord($bytes[1]) << 8) + ord($bytes[2]);
        }
        // ($byte1 & 0xF8) === 0xF0 — full 4-byte big-endian length follows
        $bytes = $this->socketRead(4);
        return (ord($bytes[0]) << 24) + (ord($bytes[1]) << 16) + (ord($bytes[2]) << 8) + ord($bytes[3]);
    }

    private function findByType(array $sentences, string $type): ?array
    {
        foreach ($sentences as $sentence) {
            if ($sentence['_type'] === $type) {
                return $sentence;
            }
        }
        return null;
    }

    // -------------------------------------------------------------
    // Raw socket I/O (binary-safe, handles partial reads/writes)
    // -------------------------------------------------------------

    private function socketWrite(string $data): void
    {
        if ($this->socket === null) {
            throw new RuntimeException('Not connected to router.');
        }
        $length = strlen($data);
        $written = 0;
        while ($written < $length) {
            $chunk = @fwrite($this->socket, substr($data, $written));
            if ($chunk === false || $chunk === 0) {
                throw new RuntimeException('Connection to router was lost while sending data.');
            }
            $written += $chunk;
        }
    }

    private function socketRead(int $length): string
    {
        if ($length === 0) {
            return '';
        }
        if ($this->socket === null) {
            throw new RuntimeException('Not connected to router.');
        }

        $data = '';
        while (strlen($data) < $length) {
            $chunk = fread($this->socket, $length - strlen($data));
            if ($chunk === false || $chunk === '') {
                $meta = stream_get_meta_data($this->socket);
                if (!empty($meta['timed_out'])) {
                    throw new RuntimeException('Connection to router timed out.');
                }
                throw new RuntimeException('Connection to router was lost while reading data.');
            }
            $data .= $chunk;
        }

        return $data;
    }
}
