<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core\Sink;

use KaririCode\Logging\Contract\Sink;

// ── Sink: NullSink ───────────────────────────────────────────────────
// Accepts every record and keeps none.
// ─────────────────────────────────────────────────────────────────────

/**
 * Accepts every record and discards it, so a handler can run its
 * formatting and filtering with nowhere to write: in tests, benchmarks or
 * a channel switched off by configuration.
 *
 * Preconditions: none.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Logging\Core\Handler\StreamHandler;
 * use KaririCode\Logging\Core\Sink\NullSink;
 * use KaririCode\Logging\Enum\LogLevel;
 * use KaririCode\Logging\ValueObject\LogEntry;
 *
 * $handler = new StreamHandler(new NullSink());
 *
 * assert($handler->handle(LogEntry::now(LogLevel::Info, 'Benchmark', 'app')));
 * ```
 *
 * References: ADR-001.
 *
 * @see https://en.wikipedia.org/wiki/Null_object_pattern
 *
 * @api
 */
final readonly class NullSink implements Sink
{
    #[\Override]
    public function write(string $data): bool
    {
        return true;
    }

    #[\Override]
    public function flush(): void {}

    #[\Override]
    public function close(): void {}
}
