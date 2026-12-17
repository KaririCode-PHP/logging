<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core\Handler;

use KaririCode\Logging\Contract\Formatter;
use KaririCode\Logging\Contract\Handler;
use KaririCode\Logging\Contract\Sink;
use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Core\Formatter\JsonFormatter;
use KaririCode\Logging\ValueObject\LogEntry;

// ── Handler: StreamHandler ───────────────────────────────────────────
// Formats each entry and writes it to a sink.
// ─────────────────────────────────────────────────────────────────────

/**
 * Formats the entries at or above `minimumLevel` and writes them to a
 * sink: a file, a socket, standard output. The sink's result is the
 * handler's, so a full disk reaches the channel logger's failure callback
 * as an entry not written.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable; the sink holds the stream.
 *
 * Side effects: the sink's (writes to its destination).
 *
 * Example:
 *
 *     $handler = new StreamHandler(sink: new StdoutSink(), formatter: new LogfmtFormatter(), minimumLevel: LogLevel::Info);
 *
 * References: ADR-001, ADR-002.
 *
 * @see https://12factor.net/logs
 *
 * @api
 */
final readonly class StreamHandler implements Handler
{
    public function __construct(
        private Sink $sink,
        private Formatter $formatter = new JsonFormatter(),
        private LogLevel $minimumLevel = LogLevel::Debug,
    ) {}

    #[\Override]
    public function handle(LogEntry $entry): bool
    {
        return $this->isHandling($entry) && $this->sink->write($this->formatter->format($entry));
    }

    #[\Override]
    public function isHandling(LogEntry $entry): bool
    {
        return $entry->level->isAtLeast($this->minimumLevel);
    }

    #[\Override]
    public function close(): void
    {
        $this->sink->flush();
        $this->sink->close();
    }
}
