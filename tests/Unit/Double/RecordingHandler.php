<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Double;

use KaririCode\Logging\Contract\Handler;
use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\ValueObject\LogEntry;

/**
 * A handler that records what it receives: it answers handle() with
 * `result` or throws `failure`, wants entries at `minimumLevel` and above
 * (all when null), and counts close() calls, throwing `closeFailure` there.
 */
final class RecordingHandler implements Handler
{
    /** @var list<LogEntry> */
    public private(set) array $entries = [];

    public private(set) int $closed = 0;

    public function __construct(
        private readonly bool $result = true,
        private readonly ?\Throwable $failure = null,
        private readonly ?LogLevel $minimumLevel = null,
        private readonly ?\Throwable $closeFailure = null,
    ) {}

    #[\Override]
    public function handle(LogEntry $entry): bool
    {
        $this->entries[] = $entry;

        if ($this->failure !== null) {
            throw $this->failure;
        }

        return $this->result;
    }

    #[\Override]
    public function isHandling(LogEntry $entry): bool
    {
        return $this->minimumLevel === null || $entry->level->isAtLeast($this->minimumLevel);
    }

    #[\Override]
    public function close(): void
    {
        ++$this->closed;

        if ($this->closeFailure !== null) {
            throw $this->closeFailure;
        }
    }

    /** @return list<string> the messages received, in order */
    public function messages(): array
    {
        return array_map(static fn(LogEntry $entry): string => $entry->message, $this->entries);
    }
}
