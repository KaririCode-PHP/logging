<?php

declare(strict_types=1);

namespace KaririCode\Logging\Handler;

use KaririCode\Logging\Contract\Handler;
use KaririCode\Logging\Contract\LogEntry;
use KaririCode\Logging\Enum\LogLevel;

/**
 * Buffered handler — accumulates entries and flushes in batches.
 *
 * Wraps a target handler, buffering entries until the buffer size is
 * reached or close()/flush() is called. Reduces I/O syscalls for
 * high-frequency logging scenarios.
 *
 * ## Flush Triggers
 *
 * 1. Buffer reaches bufferSize capacity
 * 2. An entry at flushLevel (ERROR by default) or above is logged
 * 3. close() is called (shutdown)
 * 4. flush() is called explicitly
 *
 * ## Register Shutdown
 *
 * Always register a shutdown function to flush remaining entries:
 *
 * ```php
 * $handler = new BufferedHandler($targetHandler, bufferSize: 100);
 * register_shutdown_function(fn() => $handler->close());
 * ```
 *
 * @package KaririCode\Logging\Handler
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
final class BufferedHandler implements Handler
{
    /** @var list<LogEntry> */
    private array $buffer = [];

    public function __construct(
        private readonly Handler $targetHandler,
        private readonly int $bufferSize = 50,
        private readonly LogLevel $flushLevel = LogLevel::Error,
        private readonly bool $flushOnOverflow = true,
    ) {
    }

    public function handle(LogEntry $entry): bool
    {
        if (!$this->isHandling($entry)) {
            return false;
        }

        $this->buffer[] = $entry;

        // Flush on high-severity entry
        if ($entry->getLevel()->isAtLeast($this->flushLevel)) {
            $this->flush();

            return true;
        }

        // Flush on buffer overflow
        if (count($this->buffer) >= $this->bufferSize) {
            $this->flush();
        }

        return true;
    }

    public function isHandling(LogEntry $entry): bool
    {
        return $this->targetHandler->isHandling($entry);
    }

    public function close(): void
    {
        $this->flush();
        $this->targetHandler->close();
    }

    /**
     * Flushes all buffered entries to the target handler.
     */
    public function flush(): void
    {
        if ([] === $this->buffer) {
            return;
        }

        $entries = $this->buffer;
        $this->buffer = [];

        foreach ($entries as $entry) {
            try {
                $this->targetHandler->handle($entry);
            } catch (\Throwable) {
                // Fail-safe — drop entry silently on handler failure
            }
        }
    }

    public function getBufferCount(): int
    {
        return count($this->buffer);
    }
}
