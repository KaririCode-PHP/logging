<?php

declare(strict_types=1);

namespace KaririCode\Logging\Handler;

use KaririCode\Logging\Contract\Handler;
use KaririCode\Logging\Contract\LogEntry;

/**
 * Fail-safe handler with primary → fallback chain.
 *
 * Attempts the primary handler first; on failure, falls back to the
 * secondary handler. This guarantees log delivery even when the preferred
 * destination (e.g., remote syslog) is temporarily unavailable.
 *
 * ## Failure Detection
 *
 * A primary handler is considered "failed" when handle() returns false.
 * The FallbackHandler does NOT catch exceptions from the primary — per
 * the Handler contract, handlers MUST NOT throw.
 *
 * ## Usage
 *
 * ```php
 * $handler = new FallbackHandler(
 *     primary: new StreamHandler($socketSink, $jsonFormatter, LogLevel::Info),
 *     fallback: new StreamHandler($fileSink, $lineFormatter, LogLevel::Debug),
 * );
 * ```
 *
 * @package KaririCode\Logging\Handler
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
final class FallbackHandler implements Handler
{
    public function __construct(
        private readonly Handler $primary,
        private readonly Handler $fallback,
    ) {
    }

    public function handle(LogEntry $entry): bool
    {
        if ($this->primary->handle($entry)) {
            return true;
        }

        return $this->fallback->handle($entry);
    }

    public function isHandling(LogEntry $entry): bool
    {
        return $this->primary->isHandling($entry) || $this->fallback->isHandling($entry);
    }

    public function close(): void
    {
        $this->primary->close();
        $this->fallback->close();
    }
}
