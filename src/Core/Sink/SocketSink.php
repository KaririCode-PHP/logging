<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core\Sink;

use KaririCode\Logging\Contract\Sink;
use KaririCode\Logging\Exception\ConfigurationException;

// ── Sink: SocketSink ─────────────────────────────────────────────────
// A TCP, UDP or Unix socket to a log collector.
// ─────────────────────────────────────────────────────────────────────

/**
 * Writes records to a log collector over a socket: `host` may carry a
 * transport (`udp://collector`, `unix:///run/log.sock`; TCP when it has
 * none). The socket opens on the first write with `timeout` for the
 * connection and for each write, persistent across requests when
 * `persistent` is on. A failed write closes the socket, so the next write
 * reconnects; failures return false and add to failures().
 *
 * Preconditions: `host` is not empty; `port` is 0 (Unix sockets) to
 * 65535; `timeout` is above 0. ConfigurationException otherwise.
 *
 * Thread-safety: holds one socket; one instance per process or worker.
 *
 * Side effects: connects to the collector and writes to it.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Logging\Core\Sink\SocketSink;
 *
 * // a local socket stands for the log collector
 * $collector = stream_socket_server('tcp://127.0.0.1:0');
 * $port = (int) parse_url('tcp://' . stream_socket_get_name($collector, false), PHP_URL_PORT);
 * $sink = new SocketSink('127.0.0.1', $port, timeout: 1.0, persistent: false);
 *
 * assert($sink->write("one record\n") && $sink->failures() === 0);
 * assert(fgets(stream_socket_accept($collector)) === "one record\n");
 * $sink->close();
 * ```
 *
 * References: ADR-002; PHP manual, fsockopen() and stream_set_timeout().
 *
 * @see https://www.php.net/manual/en/function.fsockopen.php
 *
 * @api
 */
final class SocketSink implements Sink
{
    /** @var resource|null */
    private mixed $socket = null;

    private int $failures = 0;

    public function __construct(
        private readonly string $host,
        private readonly int $port,
        private readonly float $timeout = 5.0,
        private readonly bool $persistent = true,
    ) {
        if ($host === '' || $port < 0 || $port > 65535 || $timeout <= 0.0) {
            throw ConfigurationException::socketAddressInvalid();
        }
    }

    #[\Override]
    public function write(string $data): bool
    {
        $socket = $this->connect();

        if ($socket !== null && StreamWriter::write($socket, $data) === strlen($data)) {
            return true;
        }

        ++$this->failures;
        $this->close();

        return false;
    }

    #[\Override]
    public function flush(): void
    {
        if ($this->socket !== null) {
            fflush($this->socket);
        }
    }

    #[\Override]
    public function close(): void
    {
        $socket = $this->socket;
        $this->socket = null;

        if ($socket !== null) {
            fclose($socket);
        }
    }

    /** Writes that failed since the sink was built, connection failures included. */
    public function failures(): int
    {
        return $this->failures;
    }

    /** @return resource|null */
    private function connect(): mixed
    {
        if ($this->socket !== null) {
            return $this->socket;
        }

        $socket = $this->persistent
            ? @pfsockopen(hostname: $this->host, port: $this->port, error_code: $errorCode, error_message: $errorMessage, timeout: $this->timeout)
            : @fsockopen(hostname: $this->host, port: $this->port, error_code: $errorCode, error_message: $errorMessage, timeout: $this->timeout);

        if ($socket === false) {
            return null;
        }

        $seconds = (int) $this->timeout;
        stream_set_timeout(stream: $socket, seconds: $seconds, microseconds: (int) (($this->timeout - (float) $seconds) * 1e6));
        $this->socket = $socket;

        return $socket;
    }
}
