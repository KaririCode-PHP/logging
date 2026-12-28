<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core\Handler;

use Countable;
use KaririCode\Logging\Contract\Handler;
use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Exception\ConfigurationException;
use KaririCode\Logging\ValueObject\LogEntry;
use Throwable;

// ── Handler: BufferedHandler ─────────────────────────────────────────
// Holds entries and writes them in batches or on a serious one.
// ─────────────────────────────────────────────────────────────────────

/**
 * Holds the entries its target wants and writes them together: when the
 * buffer reaches `bufferSize`, when an entry at `flushLevel` or above
 * arrives (so the context of an error is written with it), on close() and
 * when the handler is destroyed. flush() writes every held entry even if
 * some fail, and reports whether all were written.
 *
 * Preconditions: `bufferSize` is at least 1; ConfigurationException
 * otherwise.
 *
 * Thread-safety: holds a buffer; one instance per process or worker. A
 * long-running worker should call close() at the end of each job, or the
 * buffer outlives it.
 *
 * Side effects: the target's, when it flushes. A batch that fails is one
 * false from handle(), so the channel logger reports it once, with the
 * entry that caused the flush; what close() or the destructor fails to
 * write is lost without a report.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Logging\Core\ChannelLogger;
 * use KaririCode\Logging\Core\Handler\BufferedHandler;
 * use KaririCode\Logging\Core\Handler\StreamHandler;
 * use KaririCode\Logging\Core\Sink\StreamSink;
 *
 * $file = tempnam(sys_get_temp_dir(), 'log');
 * $handler = new BufferedHandler(new StreamHandler(new StreamSink($file)), bufferSize: 100);
 * $logger = new ChannelLogger('app', [$handler]);
 *
 * $logger->info('Cart loaded');
 * assert(count($handler) === 1 && filesize($file) === 0);
 *
 * $logger->error('Payment failed');   // the error writes it together with its context
 * assert(count($handler) === 0 && count(file($file)) === 2);
 * unlink($file);
 * ```
 *
 * References: ADR-002.
 *
 * @see https://www.php.net/manual/en/class.countable.php
 *
 * @api
 */
final class BufferedHandler implements Handler, Countable
{
    /** @var list<LogEntry> */
    private array $buffer = [];

    public function __construct(
        private readonly Handler $target,
        private readonly int $bufferSize = 50,
        private readonly LogLevel $flushLevel = LogLevel::Error,
    ) {
        if ($bufferSize < 1) {
            throw ConfigurationException::bufferSizeBelowOne();
        }
    }

    /** flush() catches what the target throws, so the destructor never throws. */
    public function __destruct()
    {
        $this->flush();
    }

    #[\Override]
    public function handle(LogEntry $entry): bool
    {
        if (!$this->isHandling($entry)) {
            return false;
        }

        $this->buffer[] = $entry;

        if ($entry->level->isAtLeast($this->flushLevel) || count($this->buffer) >= $this->bufferSize) {
            return $this->flush();
        }

        return true;
    }

    #[\Override]
    public function isHandling(LogEntry $entry): bool
    {
        return $this->target->isHandling($entry);
    }

    #[\Override]
    public function close(): void
    {
        $this->flush();
        $this->target->close();
    }

    /** Writes and empties the buffer; true when every entry was written. */
    public function flush(): bool
    {
        $entries = $this->buffer;
        $this->buffer = [];
        $written = true;

        foreach ($entries as $entry) {
            try {
                $written = $this->target->handle($entry) && $written;
            } catch (Throwable) {
                $written = false;
            }
        }

        return $written;
    }

    /** The entries held now. */
    #[\Override]
    public function count(): int
    {
        return count($this->buffer);
    }
}
