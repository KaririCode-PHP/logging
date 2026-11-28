<?php

declare(strict_types=1);

namespace KaririCode\Logging\Contract;

/**
 * Log handler — dispatches log entries to a destination.
 *
 * Handlers receive enriched, sampled log entries and write them to sinks
 * (files, sockets, stdout) via formatters. Each handler owns a formatter
 * and a sink, composing them at handle() time.
 *
 * ## Handler Composition (ARFA 1.3 P2)
 *
 * ```
 * LogEntry → Handler::handle(entry)
 *              → Formatter::format(entry) → string
 *              → Sink::write(formatted)   → I/O
 * ```
 *
 * Handlers MUST be fail-safe: a logging failure MUST NOT propagate to the
 * application. Failed writes SHOULD be reported via the handler's close()
 * or via ObservabilityBridge metrics.
 *
 * ## Lifecycle
 *
 * ```
 * construct → handle() → handle() → ... → close()
 * ```
 *
 * close() flushes buffers and releases I/O resources. Handlers that
 * buffer entries (e.g., BufferedHandler) MUST flush on close().
 *
 * @package KaririCode\Logging\Contract
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
interface Handler
{
    /**
     * Handles a log entry by formatting and writing to the sink.
     *
     * Returns true if the entry was successfully handled, false on failure.
     * Implementations MUST NOT throw exceptions — failures are silent to
     * the application layer.
     */
    public function handle(LogEntry $entry): bool;

    /**
     * Whether this handler handles entries at the given level.
     */
    public function isHandling(LogEntry $entry): bool;

    /**
     * Flushes any buffered entries and releases I/O resources.
     */
    public function close(): void;
}
