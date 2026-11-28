<?php

declare(strict_types=1);

namespace KaririCode\Logging\Contract;

/**
 * Sink — protocol-agnostic I/O transport for formatted log data.
 *
 * Sinks decouple handlers from specific I/O mechanisms (ARFA 1.3 P4:
 * Protocol Agnosticism). A handler formats an entry into a string, then
 * delegates the actual write to a sink.
 *
 * ## Sink Types
 *
 * | Sink        | Transport              | Use Case               |
 * |-------------|------------------------|------------------------|
 * | StreamSink  | fopen/fwrite (file)    | File logging           |
 * | SocketSink  | TCP/UDP socket         | Remote syslog, Loki    |
 * | StdoutSink  | php://stdout/stderr    | Containers, 12-factor  |
 * | NullSink    | /dev/null              | Benchmarks, tests      |
 *
 * ## Fail-Safety
 *
 * Sinks MUST NOT throw on write failure. They return false and
 * increment internal error counters for observability.
 *
 * @package KaririCode\Logging\Contract
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
interface Sink
{
    /**
     * Writes formatted log data to the underlying transport.
     *
     * @return bool True on success, false on write failure.
     */
    public function write(string $data): bool;

    /**
     * Flushes any internal buffers.
     */
    public function flush(): void;

    /**
     * Closes the sink and releases resources.
     */
    public function close(): void;
}
