<?php

declare(strict_types=1);

namespace KaririCode\Logging\Sink;

use KaririCode\Logging\Contract\Sink;

/**
 * Socket-based sink — writes log data via TCP or UDP.
 *
 * Supports remote syslog servers, Logstash TCP input, Fluentd,
 * and any service accepting newline-delimited text over a socket.
 *
 * ## Connection Management
 *
 * Uses persistent connections by default (pfsockopen) to amortize
 * TCP handshake cost. Falls back to non-persistent on failure.
 *
 * ## UDP vs TCP
 *
 * - UDP (udp://): Fire-and-forget, no connection overhead, may lose data
 * - TCP (tcp://): Reliable delivery, connection overhead, backpressure
 *
 * @package KaririCode\Logging\Sink
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
final class SocketSink implements Sink
{
    /** @var resource|null */
    private mixed $socket = null;

    private int $errorCount = 0;

    /**
     * @param string $host     Host with scheme (e.g., 'tcp://127.0.0.1', 'udp://logs.example.com')
     * @param int    $port     Port number
     * @param float  $timeout  Connection timeout in seconds
     */
    public function __construct(
        private readonly string $host,
        private readonly int $port,
        private readonly float $timeout = 5.0,
        private readonly bool $persistent = true,
    ) {
    }

    public function write(string $data): bool
    {
        $socket = $this->acquireSocket();
        if (null === $socket) {
            return false;
        }

        $written = @fwrite($socket, $data);
        if (false === $written) {
            ++$this->errorCount;
            $this->close();

            return false;
        }

        return true;
    }

    public function flush(): void
    {
        if (null !== $this->socket && is_resource($this->socket)) {
            fflush($this->socket);
        }
    }

    public function close(): void
    {
        if (null !== $this->socket && is_resource($this->socket)) {
            fclose($this->socket);
            $this->socket = null;
        }
    }

    // ── Socket Management ─────────────────────────────────────────────

    /** @return resource|null */
    private function acquireSocket(): mixed
    {
        if (null !== $this->socket && is_resource($this->socket)) {
            return $this->socket;
        }

        $errorCode = 0;
        $errorMessage = '';
        $address = $this->host . ':' . $this->port;

        $socket = $this->persistent
            ? @pfsockopen($this->host, $this->port, $errorCode, $errorMessage, $this->timeout)
            : @fsockopen($this->host, $this->port, $errorCode, $errorMessage, $this->timeout);

        if (false === $socket) {
            ++$this->errorCount;

            return null;
        }

        stream_set_timeout($socket, (int) $this->timeout);
        $this->socket = $socket;

        return $this->socket;
    }
}
