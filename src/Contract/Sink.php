<?php

declare(strict_types=1);

namespace KaririCode\Logging\Contract;

// ── Contract: Sink ───────────────────────────────────────────────────
// The destination of formatted records: a file, a socket, a stream.
// ─────────────────────────────────────────────────────────────────────

/**
 * Writes formatted records to a destination: a file, a socket, standard
 * output or error. A sink reports failure with false instead of throwing,
 * so a full disk or a dropped connection never fails the code that logs;
 * it opens its stream on the first write and reopens it after close().
 *
 * Preconditions: write() takes complete records; a sink writes all of a
 * record or reports false.
 *
 * Thread-safety: implementations hold one stream; one instance per process
 * or worker.
 *
 * Side effects: writes to the destination; opens and closes streams.
 *
 * Example:
 *
 *     $handler = new StreamHandler(sink: new StreamSink('/var/log/app.log'), formatter: new JsonFormatter());
 *
 * References: ADR-002.
 *
 * @see https://www.php.net/manual/en/function.fwrite.php
 *
 * @api
 */
interface Sink
{
    /** True when every byte of $data was written. */
    public function write(string $data): bool;

    public function flush(): void;

    public function close(): void;
}
