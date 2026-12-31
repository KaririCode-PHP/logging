<?php

declare(strict_types=1);

namespace KaririCode\Logging\Contract;

use KaririCode\Logging\ValueObject\LogEntry;

// ── Contract: Handler ────────────────────────────────────────────────
// Writes entries somewhere: a sink, another handler, nowhere.
// ─────────────────────────────────────────────────────────────────────

/**
 * Takes the entries a channel logger keeps and writes them: formatted to a
 * sink, buffered, filtered by level, or passed to a fallback. The channel
 * logger asks isHandling() first and calls handle() only for entries the
 * handler accepts; a false return means the entry was not written and
 * reaches the logger's failure callback.
 *
 * Preconditions: handle() may throw; the channel logger catches it, so a
 * failing handler never fails the code that logs (ADR-002). An entry can
 * hold objects and PHP references of the application: a handler that
 * writes it after handle() returned copies their data in the call, or is
 * put behind a BufferedHandler, which does (ADR-011).
 *
 * Thread-safety: implementations may hold buffers and open streams; one
 * instance per process or worker.
 *
 * Side effects: implementation-defined (files, sockets, standard output).
 *
 * Example:
 *
 * ```php
 * use KaririCode\Logging\Contract\Handler;
 * use KaririCode\Logging\Core\ChannelLogger;
 * use KaririCode\Logging\ValueObject\LogEntry;
 *
 * $handler = new class implements Handler {
 *     public int $count = 0;
 *     public function handle(LogEntry $entry): bool { return ++$this->count > 0; }
 *     public function isHandling(LogEntry $entry): bool { return $entry->level->isError(); }
 *     public function close(): void {}
 * };
 * $logger = new ChannelLogger('payments', [$handler]);
 * $logger->info('Charged');
 * $logger->error('Card declined');
 *
 * assert($handler->count === 1);   // only the error was wanted
 * ```
 *
 * References: ADR-001, ADR-002, ADR-011.
 *
 * @see https://www.php-fig.org/psr/psr-3/
 *
 * @api
 */
interface Handler
{
    /** True when the entry was written. */
    public function handle(LogEntry $entry): bool;

    /** True when this handler wants the entry; nothing is written. */
    public function isHandling(LogEntry $entry): bool;

    /** Flushes buffers and releases streams; the handler may reopen them. */
    public function close(): void;
}
