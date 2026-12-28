<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core\Sink;

use KaririCode\Logging\Contract\Sink;

// ── Sink: StdoutSink ─────────────────────────────────────────────────
// Standard output or error, where containers collect logs.
// ─────────────────────────────────────────────────────────────────────

/**
 * Writes records to standard output, or to standard error with
 * `useStderr`, where container runtimes and process managers collect
 * them. It opens `php://stdout` or `php://stderr` on the first write, so
 * it works under every SAPI, not only the CLI that defines STDOUT.
 *
 * Preconditions: none.
 *
 * Thread-safety: holds one stream; one instance per process or worker.
 *
 * Side effects: writes to standard output or error.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Logging\Core\Sink\StdoutSink;
 *
 * $sink = new StdoutSink(useStderr: true);   // where containers collect logs
 *
 * assert($sink->write("service started\n"));
 * $sink->close();
 * ```
 *
 * References: The Twelve-Factor App, XI (logs as event streams); ADR-002.
 *
 * @see https://12factor.net/logs
 *
 * @api
 */
final class StdoutSink implements Sink
{
    /** @var resource|null */
    private mixed $stream = null;

    public function __construct(
        private readonly bool $useStderr = false,
    ) {}

    #[\Override]
    public function write(string $data): bool
    {
        if ($this->stream === null) {
            $stream = @fopen($this->useStderr ? 'php://stderr' : 'php://stdout', 'wb');

            if ($stream === false) {
                return false;
            }

            $this->stream = $stream;
        }

        return StreamWriter::write($this->stream, $data) === strlen($data);
    }

    #[\Override]
    public function flush(): void
    {
        if ($this->stream !== null) {
            fflush($this->stream);
        }
    }

    #[\Override]
    public function close(): void
    {
        $stream = $this->stream;
        $this->stream = null;

        if ($stream !== null) {
            fclose($stream);
        }
    }
}
