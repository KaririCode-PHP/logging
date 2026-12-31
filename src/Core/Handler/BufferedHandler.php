<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core\Handler;

use Closure;
use Countable;
use KaririCode\Logging\Contract\Handler;
use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Exception\ConfigurationException;
use KaririCode\Logging\Exception\DeliveryException;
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
 * The target gets the data of the log call, whatever the application
 * changes before the write: the values of PHP references and, for an
 * object, its text or its redacted public properties, with its class under
 * `__class`. Exceptions, enums and dates stay what they are (ADR-011).
 *
 * Preconditions: `bufferSize` is at least 1; ConfigurationException
 * otherwise. An entry with an object that cannot be read, because a
 * property hook or its `__toString()` throws, is not held: handle() throws
 * it on, or returns false when the entry made the buffer write, and a
 * channel logger reports the entry to `onFailure`.
 *
 * Thread-safety: holds a buffer; one instance per process or worker. A
 * long-running worker should call close() at the end of each job, or the
 * buffer outlives it.
 *
 * Side effects: the target's, when it flushes; reading an object may run
 * its property hooks. The `onFailure` of the channel logger hears of each
 * entry the target did not write, whether a later entry, close() or the
 * destructor flushed it. A handler of your own around this one hides that:
 * the logger then hears of a failed batch once, with the entry that caused
 * the flush.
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
 * References: ADR-002, ADR-011.
 *
 * @see https://www.php.net/manual/en/class.countable.php
 *
 * @api
 */
final class BufferedHandler implements DeferredHandler, Countable
{
    /** @var list<array{LogEntry, (Closure(DeliveryException, LogEntry): void)|null}> each entry with the report of its loss */
    private array $buffer = [];

    private readonly EntryCopier $copier;

    public function __construct(
        private readonly Handler $target,
        private readonly int $bufferSize = 50,
        private readonly LogLevel $flushLevel = LogLevel::Error,
    ) {
        if ($bufferSize < 1) {
            throw ConfigurationException::bufferSizeBelowOne();
        }

        $this->copier = new EntryCopier();
    }

    /** flush() catches what the target throws, so the destructor never throws. */
    public function __destruct()
    {
        $this->flush();
    }

    #[\Override]
    public function handle(LogEntry $entry): bool
    {
        return $this->handleDeferred($entry, null);
    }

    /**
     * @param (Closure(DeliveryException, LogEntry): void)|null $onLoss
     *
     * @internal the channel logger hands `$onLoss` over; an application calls handle()
     */
    #[\Override]
    public function handleDeferred(LogEntry $entry, ?Closure $onLoss): bool
    {
        if (!$this->isHandling($entry)) {
            return false;
        }

        if (!$entry->level->isAtLeast($this->flushLevel) && count($this->buffer) + 1 < $this->bufferSize) {
            $this->buffer[] = [$this->copier->copyOf($entry), $onLoss];

            return true;
        }

        $drained = $this->drain($onLoss);

        try {
            // A copy here too, so that the target gets every entry in one shape, whatever made the buffer write.
            $copy = $this->copier->copyOf($entry);

            // With a report, the result speaks for this entry only: the others were reported one by one.
            return Delivery::to(handler: $this->target, entry: $copy, onLoss: $onLoss) && ($drained || $onLoss !== null);
        } catch (Throwable) {
            return false;
        }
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
        return $this->drain(null);
    }

    /** The entries held now. */
    #[\Override]
    public function count(): int
    {
        return count($this->buffer);
    }

    /**
     * Writes and empties the buffer, and reports each entry it lost.
     *
     * @param (Closure(DeliveryException, LogEntry): void)|null $onLoss for the entries that came without a report
     */
    private function drain(?Closure $onLoss): bool
    {
        $held = $this->buffer;
        $this->buffer = [];
        $written = true;

        foreach ($held as [$entry, $own]) {
            $report = $own ?? $onLoss;

            try {
                if (Delivery::to(handler: $this->target, entry: $entry, onLoss: $report)) {
                    continue;
                }

                $loss = DeliveryException::notWritten($this->target::class);
            } catch (Throwable $exception) {
                $loss = DeliveryException::handlerFailed($this->target::class, $exception);
            }

            $written = false;

            if ($report !== null) {
                $report($loss, $entry);
            }
        }

        return $written;
    }
}
