<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core;

use Psr\Log\LoggerInterface;
use Psr\Log\LoggerTrait;

/**
 * No-op logger that discards all log entries.
 *
 * Use as a default when no logging is configured, in test suites,
 * or as a fallback when the primary logger fails initialization.
 *
 * @package KaririCode\Logging\Core
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
final class NullLogger implements LoggerInterface
{
    use LoggerTrait;

    public function log(mixed $level, string|\Stringable $message, array $context = []): void
    {
        // Intentionally empty — discard all entries
    }
}
