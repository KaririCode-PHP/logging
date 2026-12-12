<?php

declare(strict_types=1);

namespace KaririCode\Logging\Exception;

use KaririCode\Exception\RuntimeException;
use Throwable;

// ── Exception: DeliveryException ─────────────────────────────────────
// An entry that did not reach its handlers, for the failure callback.
// ─────────────────────────────────────────────────────────────────────

/**
 * Describes why an entry was not delivered: a handler that reported it
 * did not write the entry, or a handler, processor or sampler that threw.
 * A channel logger never throws it at the code that logs; it hands it to
 * the failure callback, with the thrown exception as previous, so an
 * operator can count or report lost entries (ADR-002).
 *
 * Preconditions: built only through its named constructors; it names
 * classes, whose control characters (an anonymous class has a NUL) the
 * kariricode/exception base escapes. The message does not repeat the
 * previous exception's message, which may carry data from the entry.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $logger = new ChannelLogger(
 *         channel: 'app',
 *         handlers: [$handler],
 *         onFailure: static function (DeliveryException $failure): void {
 *             error_log($failure->getMessage()); // [LOG_2940] Handler App\FileHandler did not write the entry.
 *         },
 *     );
 *
 * References: ADR-002, ADR-004; Spec V4.3.3 §8.4 (Runtime family); OWASP
 * ASVS 5.0 V16.3.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/README.md
 *
 * @api
 */
final class DeliveryException extends RuntimeException implements LoggingException
{
    /** $handler is the class of the handler that returned false. */
    public static function notWritten(string $handler): self
    {
        return new self(LogCode::EntryNotWritten, "Handler {$handler} did not write the entry.");
    }

    public static function handlerFailed(string $handler, Throwable $previous): self
    {
        return new self(errorCode: LogCode::HandlerFailed, message: "Handler {$handler} threw " . $previous::class . '.', previous: $previous);
    }

    public static function processorFailed(string $processor, Throwable $previous): self
    {
        return new self(errorCode: LogCode::ProcessorFailed, message: "Processor {$processor} threw " . $previous::class . '; the entry went on without it.', previous: $previous);
    }

    public static function samplerFailed(string $sampler, Throwable $previous): self
    {
        return new self(errorCode: LogCode::SamplerFailed, message: "Sampler {$sampler} threw " . $previous::class . '; the entry was kept.', previous: $previous);
    }
}
