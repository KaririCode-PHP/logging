<?php

declare(strict_types=1);

namespace KaririCode\Logging\Contract;

use KaririCode\Logging\ValueObject\LogEntry;

// ── Contract: Sampler ────────────────────────────────────────────────
// Decides which entries of a busy channel reach the handlers.
// ─────────────────────────────────────────────────────────────────────

/**
 * Lets a busy channel keep a share of its routine entries: a fixed rate
 * per level, or a rate that follows the volume. The built-in samplers keep
 * every error, and every entry with an exception under `exception`, as a
 * Throwable or as the structure ExceptionProcessor puts in its place.
 *
 * Preconditions: shouldSample() runs after the processors; it may throw,
 * and the channel logger then keeps the entry (ADR-002).
 *
 * Thread-safety: implementations may count entries; one instance per
 * process or worker.
 *
 * Side effects: implementation-defined; the built-in samplers write
 * nothing, but AdaptiveSampler counts entries and reads the clock, and
 * RateSampler draws random numbers.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Logging\Contract\Sampler;
 * use KaririCode\Logging\Core\ChannelLogger;
 * use KaririCode\Logging\Core\Formatter\LineFormatter;
 * use KaririCode\Logging\Core\Handler\StreamHandler;
 * use KaririCode\Logging\Core\Sink\StreamSink;
 * use KaririCode\Logging\Enum\LogLevel;
 * use KaririCode\Logging\ValueObject\LogEntry;
 *
 * $skipDebug = new class implements Sampler {
 *     public function shouldSample(LogEntry $entry): bool
 *     {
 *         return $entry->level !== LogLevel::Debug;
 *     }
 * };
 * $file = tempnam(sys_get_temp_dir(), 'log');
 * $handler = new StreamHandler(new StreamSink($file), new LineFormatter());
 * $logger = new ChannelLogger('http', [$handler], sampler: $skipDebug);
 * $logger->debug('Headers read');
 * $logger->info('Request served');
 * $handler->close();
 *
 * assert(count(file($file)) === 1);
 * unlink($file);
 * ```
 *
 * References: ADR-001.
 *
 * @see https://opentelemetry.io/docs/concepts/sampling/
 *
 * @api
 */
interface Sampler
{
    public function shouldSample(LogEntry $entry): bool;
}
