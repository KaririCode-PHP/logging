<?php

declare(strict_types=1);

namespace KaririCode\Logging\Exception;

use KaririCode\Exception\ErrorCode;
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
 * ```php
 * use KaririCode\Logging\Core\ChannelLogger;
 * use KaririCode\Logging\Core\Handler\StreamHandler;
 * use KaririCode\Logging\Core\Sink\StreamSink;
 * use KaririCode\Logging\Exception\DeliveryException;
 * use KaririCode\Logging\Exception\LogCode;
 *
 * $failures = [];
 * $unreachable = new StreamSink('/proc/nowhere/app.log', directoryPermissions: null);
 * $logger = new ChannelLogger('app', [new StreamHandler($unreachable)],
 *     onFailure: function (DeliveryException $failure) use (&$failures): void {
 *         $failures[] = $failure;
 *     });
 *
 * $logger->info('Paid');   // the caller is not disturbed
 *
 * assert($failures[0]->errorCode === LogCode::EntryNotWritten);
 * assert($failures[0]->handler === StreamHandler::class);
 * ```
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
    /** The class of the handler that did not write the entry or threw. */
    public private(set) ?string $handler = null;

    /** The class of the processor that threw. */
    public private(set) ?string $processor = null;

    /** The class of the sampler that threw. */
    public private(set) ?string $sampler = null;

    /**
     * @deprecated 5.1.0 Private in 6.0.0: build it through its named constructors (Specification 4.8.1 §8.4; ADR-008).
     */
    public function __construct(ErrorCode $errorCode, string $message, ?Throwable $previous = null)
    {
        parent::__construct(errorCode: $errorCode, message: $message, previous: $previous);
    }

    /** $handler is the class of the handler that returned false. */
    public static function notWritten(string $handler): self
    {
        $failure = new self(LogCode::EntryNotWritten, "Handler {$handler} did not write the entry.");
        $failure->handler = $handler;

        return $failure;
    }

    public static function handlerFailed(string $handler, Throwable $previous): self
    {
        $failure = new self(errorCode: LogCode::HandlerFailed, message: "Handler {$handler} threw " . $previous::class . '.', previous: $previous);
        $failure->handler = $handler;

        return $failure;
    }

    public static function processorFailed(string $processor, Throwable $previous): self
    {
        $failure = new self(errorCode: LogCode::ProcessorFailed, message: "Processor {$processor} threw " . $previous::class . '; the entry went on without it.', previous: $previous);
        $failure->processor = $processor;

        return $failure;
    }

    public static function samplerFailed(string $sampler, Throwable $previous): self
    {
        $failure = new self(errorCode: LogCode::SamplerFailed, message: "Sampler {$sampler} threw " . $previous::class . '; the entry was kept.', previous: $previous);
        $failure->sampler = $sampler;

        return $failure;
    }
}
