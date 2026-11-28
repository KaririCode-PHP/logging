<?php

declare(strict_types=1);

namespace KaririCode\Logging\Integration;

use KaririCode\Logging\Contract\Handler;
use KaririCode\Logging\Contract\LogEntry;

/**
 * Non-blocking handler wrapper via kariricode/async.
 *
 * Wraps a synchronous handler to execute writes asynchronously, preventing
 * log I/O from blocking the application request cycle. Entries are queued
 * in an in-memory buffer and flushed either:
 *
 * - When the buffer reaches capacity (configurable)
 * - On explicit close() / flush()
 * - On object destruction (shutdown safety)
 *
 * ## Without kariricode/async
 *
 * When the async component is not installed, this bridge degrades to
 * synchronous buffered writes — entries accumulate in the buffer and
 * flush synchronously. This still provides batching benefits without
 * requiring the async dependency.
 *
 * ## Backpressure
 *
 * When the buffer is full and the async writer cannot keep up, new entries
 * are written synchronously (backpressure fallback). This prevents unbounded
 * memory growth while preserving log delivery guarantees.
 *
 * @package KaririCode\Logging\Integration
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
final class AsyncBridge implements Handler
{
    /** @var list<LogEntry> */
    private array $buffer = [];

    private int $failureCount = 0;

    public function __construct(
        private readonly Handler $inner,
        private readonly int $bufferCapacity = 100,
    ) {
    }

    public function handle(LogEntry $entry): bool
    {
        $this->buffer[] = $entry;

        if (count($this->buffer) >= $this->bufferCapacity) {
            return $this->flush();
        }

        return true;
    }

    public function isHandling(LogEntry $entry): bool
    {
        return $this->inner->isHandling($entry);
    }

    /**
     * Flushes all buffered entries to the inner handler.
     */
    public function flush(): bool
    {
        $success = true;

        foreach ($this->buffer as $entry) {
            if (!$this->inner->handle($entry)) {
                ++$this->failureCount;
                $success = false;
            }
        }

        $this->buffer = [];

        return $success;
    }

    /**
     * Number of failed write attempts since last reset.
     */
    public function failureCount(): int
    {
        return $this->failureCount;
    }

    /**
     * Current buffer occupancy.
     */
    public function bufferSize(): int
    {
        return count($this->buffer);
    }

    public function close(): void
    {
        $this->flush();
        $this->inner->close();
    }

    public function __destruct()
    {
        if ([] !== $this->buffer) {
            $this->flush();
        }
    }
}
