<?php

declare(strict_types=1);

/** Minimal, test-only Chrome DevTools Protocol WebSocket client. */
final class BrowserCdpConnection
{
    /** @var resource */
    private $socket;
    private int $nextId = 0;
    /** @var list<array<string, mixed>> */
    private array $events = [];

    /** @param resource $socket */
    private function __construct($socket)
    {
        $this->socket = $socket;
    }

    public static function open(int $port, string $path): self
    {
        $socket = @stream_socket_client('tcp://127.0.0.1:' . $port, $errno, $error, 10);
        if (!is_resource($socket)) {
            throw new RuntimeException('Cannot connect to Chrome DevTools.');
        }
        stream_set_timeout($socket, 20);
        $key = base64_encode(random_bytes(16));
        $request = "GET {$path} HTTP/1.1\r\nHost: 127.0.0.1:{$port}\r\nUpgrade: websocket\r\nConnection: Upgrade\r\n"
            . "Sec-WebSocket-Key: {$key}\r\nSec-WebSocket-Version: 13\r\n\r\n";
        if (fwrite($socket, $request) !== strlen($request)) {
            fclose($socket);
            throw new RuntimeException('Could not open the Chrome DevTools WebSocket.');
        }
        $headers = '';
        while (!str_contains($headers, "\r\n\r\n")) {
            $line = fgets($socket);
            if ($line === false || strlen($headers) > 16_384) {
                fclose($socket);
                throw new RuntimeException('Chrome DevTools returned an invalid WebSocket response.');
            }
            $headers .= $line;
        }
        if (!str_starts_with($headers, 'HTTP/1.1 101')) {
            fclose($socket);
            throw new RuntimeException('Chrome DevTools refused its WebSocket connection.');
        }

        return new self($socket);
    }

    /** @param array<string, mixed> $params
     *  @return array<string, mixed>
     */
    public function call(string $method, array $params = [], float $timeout = 20): array
    {
        $id = ++$this->nextId;
        $payload = (string) json_encode(['id' => $id, 'method' => $method, 'params' => (object) $params], JSON_THROW_ON_ERROR);
        $this->writeFrame($payload);
        $deadline = microtime(true) + $timeout;
        while (microtime(true) < $deadline) {
            $message = $this->readMessage($deadline);
            if ($message === null) {
                break;
            }
            if (($message['id'] ?? null) === $id) {
                if (isset($message['error'])) {
                    throw new RuntimeException('Chrome DevTools ' . $method . ' failed: ' . json_encode($message['error']));
                }
                return $message;
            }
            if (isset($message['method'])) {
                $this->events[] = $message;
            }
        }
        throw new RuntimeException('Chrome DevTools ' . $method . ' timed out.');
    }

    /** @return array<string, mixed> */
    public function waitForEvent(string $method, float $timeout = 15): array
    {
        $deadline = microtime(true) + $timeout;
        while (microtime(true) < $deadline) {
            foreach ($this->events as $index => $event) {
                if (($event['method'] ?? null) === $method) {
                    array_splice($this->events, $index, 1);
                    return $event;
                }
            }
            $event = $this->readMessage($deadline);
            if ($event === null) {
                break;
            }
            if (($event['method'] ?? null) === $method) {
                return $event;
            }
            if (isset($event['method'])) {
                $this->events[] = $event;
            }
        }
        throw new RuntimeException('Chrome did not emit ' . $method . '.');
    }

    /** @return list<array<string, mixed>> */
    public function takeEvents(): array
    {
        $events = $this->events;
        $this->events = [];
        return $events;
    }

    public function close(): void
    {
        fclose($this->socket);
    }

    private function writeFrame(string $payload): void
    {
        $length = strlen($payload);
        $header = chr(0x81);
        if ($length < 126) {
            $header .= chr(0x80 | $length);
        } elseif ($length < 65_536) {
            $header .= chr(0x80 | 126) . pack('n', $length);
        } else {
            $header .= chr(0x80 | 127) . pack('J', $length);
        }
        $mask = random_bytes(4);
        $masked = '';
        for ($index = 0; $index < $length; $index++) {
            $masked .= $payload[$index] ^ $mask[$index % 4];
        }
        $frame = $header . $mask . $masked;
        $written = 0;
        while ($written < strlen($frame)) {
            $chunk = fwrite($this->socket, substr($frame, $written));
            if (!is_int($chunk) || $chunk < 1) {
                throw new RuntimeException('Chrome DevTools WebSocket write failed.');
            }
            $written += $chunk;
        }
    }

    /** @return array<string, mixed>|null */
    private function readMessage(float $deadline): ?array
    {
        $payload = '';
        do {
            $head = $this->readExact(2, $deadline);
            if ($head === null) {
                return null;
            }
            $opcode = ord($head[0]) & 0x0f;
            $final = (ord($head[0]) & 0x80) !== 0;
            $length = ord($head[1]) & 0x7f;
            if ($length === 126) {
                $extended = $this->readExact(2, $deadline);
                if ($extended === null) {
                    return null;
                }
                $unpacked = unpack('nlength', $extended);
                $length = is_array($unpacked) && is_int($unpacked['length'] ?? null) ? $unpacked['length'] : 0;
            } elseif ($length === 127) {
                $extended = $this->readExact(8, $deadline);
                if ($extended === null) {
                    return null;
                }
                $unpacked = unpack('Jlength', $extended);
                $length = is_array($unpacked) && is_int($unpacked['length'] ?? null) ? $unpacked['length'] : 0;
            }
            $data = $length > 0 ? $this->readExact($length, $deadline) : '';
            if ($data === null || $opcode === 0x8) {
                return null;
            }
            if ($opcode === 0x9 || $opcode === 0xA) {
                continue;
            }
            $payload .= $data;
        } while (!$final);

        $decoded = json_decode($payload, true);
        return is_array($decoded) ? $decoded : [];
    }

    private function readExact(int $length, float $deadline): ?string
    {
        $buffer = '';
        while (strlen($buffer) < $length) {
            $remaining = $deadline - microtime(true);
            if ($remaining <= 0) {
                return null;
            }
            $read = [$this->socket];
            $write = null;
            $except = null;
            $ready = stream_select($read, $write, $except, (int) $remaining, (int) (fmod($remaining, 1) * 1_000_000));
            if ($ready !== 1) {
                return null;
            }
            $chunk = fread($this->socket, $length - strlen($buffer));
            if (!is_string($chunk) || $chunk === '') {
                return null;
            }
            $buffer .= $chunk;
        }
        return $buffer;
    }
}
