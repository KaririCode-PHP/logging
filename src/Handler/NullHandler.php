<?php

declare(strict_types=1);

namespace KaririCode\Logging\Handler;

use KaririCode\Logging\Contract\Handler;
use KaririCode\Logging\Contract\LogEntry;

/**
 * No-op handler that discards all entries.
 *
 * Useful for benchmarking processor pipeline overhead, disabling logging
 * in test suites, or as a sentinel in handler chains.
 *
 * @package KaririCode\Logging\Handler
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
final class NullHandler implements Handler
{
    public function handle(LogEntry $entry): bool
    {
        return true;
    }

    public function isHandling(LogEntry $entry): bool
    {
        return true;
    }

    public function close(): void
    {
    }
}
