<?php

declare(strict_types=1);

namespace KaririCode\Logging\Handler;

use KaririCode\Logging\Contract\Handler;
use KaririCode\Logging\Contract\LogEntry;
use KaririCode\Logging\Enum\LogLevel;

/**
 * Level-based filtering handler decorator.
 *
 * Wraps another handler, forwarding only entries that meet both a minimum
 * and optional maximum severity threshold. Useful for splitting log streams
 * (e.g., errors-only to Slack, debug to file).
 *
 * ## Filtering vs. Handler-Level Checks
 *
 * While handlers themselves implement isHandling(), FilterHandler provides
 * configurable band-pass filtering when the inner handler doesn't natively
 * support range filtering, or when the same handler instance needs different
 * thresholds in different channel configurations.
 *
 * ## Usage
 *
 * ```php
 * // Only forward WARNING through CRITICAL (exclude Emergency)
 * $filteredHandler = new FilterHandler(
 *     inner: $streamHandler,
 *     minimumLevel: LogLevel::Warning,
 *     maximumLevel: LogLevel::Critical,
 * );
 * ```
 *
 * @package KaririCode\Logging\Handler
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
final class FilterHandler implements Handler
{
    public function __construct(
        private readonly Handler $inner,
        private readonly LogLevel $minimumLevel = LogLevel::Debug,
        private readonly ?LogLevel $maximumLevel = null,
    ) {
    }

    public function handle(LogEntry $entry): bool
    {
        if (!$this->isHandling($entry)) {
            return false;
        }

        return $this->inner->handle($entry);
    }

    public function isHandling(LogEntry $entry): bool
    {
        $level = $entry->getLevel();

        if (!$level->isAtLeast($this->minimumLevel)) {
            return false;
        }

        if (null !== $this->maximumLevel && $level->toSeverityCode() < $this->maximumLevel->toSeverityCode()) {
            return false;
        }

        return true;
    }

    public function close(): void
    {
        $this->inner->close();
    }
}
