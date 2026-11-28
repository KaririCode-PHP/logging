<?php

declare(strict_types=1);

namespace KaririCode\Logging\Handler;

use KaririCode\Logging\Contract\Formatter;
use KaririCode\Logging\Contract\Handler;
use KaririCode\Logging\Contract\LogEntry;
use KaririCode\Logging\Contract\Sink;
use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Formatter\JsonFormatter;

/**
 * Stream handler — formats and writes entries to a sink.
 *
 * The fundamental handler for all persistent logging. Composes a
 * Formatter and a Sink to separate serialization from I/O transport
 * (ARFA 1.3 P4).
 *
 * ## Composition
 *
 * ```
 * LogEntry → Formatter::format(entry) → string
 *         → Sink::write(string)       → I/O
 * ```
 *
 * ## Quick Usage
 *
 * ```php
 * $handler = new StreamHandler(
 *     sink: new StreamSink('/var/log/app.log'),
 *     formatter: new JsonFormatter(),
 *     minimumLevel: LogLevel::Info,
 * );
 * ```
 *
 * @package KaririCode\Logging\Handler
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
final class StreamHandler implements Handler
{
    public function __construct(
        private readonly Sink $sink,
        private readonly Formatter $formatter = new JsonFormatter(),
        private readonly LogLevel $minimumLevel = LogLevel::Debug,
        private readonly bool $bubble = true,
    ) {
    }

    public function handle(LogEntry $entry): bool
    {
        if (!$this->isHandling($entry)) {
            return false;
        }

        $formatted = $this->formatter->format($entry);

        return $this->sink->write($formatted);
    }

    public function isHandling(LogEntry $entry): bool
    {
        return $entry->getLevel()->isAtLeast($this->minimumLevel);
    }

    public function close(): void
    {
        $this->sink->flush();
        $this->sink->close();
    }

    /**
     * Whether this handler allows subsequent handlers to process the entry.
     *
     * When false, the handler chain stops after this handler.
     */
    public function isBubbling(): bool
    {
        return $this->bubble;
    }
}
