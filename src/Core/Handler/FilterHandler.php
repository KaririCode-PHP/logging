<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core\Handler;

use KaririCode\Logging\Contract\Handler;
use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Exception\ConfigurationException;
use KaririCode\Logging\ValueObject\LogEntry;

// ── Handler: FilterHandler ───────────────────────────────────────────
// Passes on only the entries within a band of levels.
// ─────────────────────────────────────────────────────────────────────

/**
 * Passes to the inner handler only the entries at least as severe as
 * `minimumLevel` and, when `maximumLevel` is set, no more severe than it:
 * Debug to Info to one file, Warning and above to another.
 *
 * Preconditions: `maximumLevel`, when set, is at least as severe as
 * `minimumLevel`, or no entry could pass; ConfigurationException
 * otherwise.
 *
 * Thread-safety: immutable; the inner handler keeps its own state.
 *
 * Side effects: the inner handler's.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Logging\Core\Handler\FilterHandler;
 * use KaririCode\Logging\Core\Handler\NullHandler;
 * use KaririCode\Logging\Enum\LogLevel;
 * use KaririCode\Logging\ValueObject\LogEntry;
 *
 * $routine = new FilterHandler(
 *     new NullHandler(),
 *     minimumLevel: LogLevel::Debug,
 *     maximumLevel: LogLevel::Info,
 * );
 *
 * assert($routine->isHandling(LogEntry::now(LogLevel::Info, 'Cache warmed', 'app')));
 * assert(!$routine->isHandling(LogEntry::now(LogLevel::Error, 'Disk full', 'app')));
 * ```
 *
 * References: RFC 5424 §6.2.1; ADR-001.
 *
 * @see https://www.rfc-editor.org/rfc/rfc5424#section-6.2.1
 *
 * @api
 */
final readonly class FilterHandler implements Handler
{
    public function __construct(
        private Handler $inner,
        private LogLevel $minimumLevel = LogLevel::Debug,
        private ?LogLevel $maximumLevel = null,
    ) {
        if ($maximumLevel !== null && !$maximumLevel->isAtLeast($minimumLevel)) {
            throw ConfigurationException::levelRangeInverted();
        }
    }

    #[\Override]
    public function handle(LogEntry $entry): bool
    {
        return $this->isHandling($entry) && $this->inner->handle($entry);
    }

    #[\Override]
    public function isHandling(LogEntry $entry): bool
    {
        return $entry->level->isAtLeast($this->minimumLevel)
            && ($this->maximumLevel === null || $this->maximumLevel->isAtLeast($entry->level))
            && $this->inner->isHandling($entry);
    }

    #[\Override]
    public function close(): void
    {
        $this->inner->close();
    }
}
