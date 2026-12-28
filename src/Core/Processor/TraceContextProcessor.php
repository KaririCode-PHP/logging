<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core\Processor;

use Closure;
use KaririCode\Logging\Contract\Processor;
use KaririCode\Logging\ValueObject\LogEntry;
use KaririCode\Logging\ValueObject\TraceContext;

// ── Processor: TraceContextProcessor ─────────────────────────────────
// Puts the current trace context on entries that have none.
// ─────────────────────────────────────────────────────────────────────

/**
 * Gives entries that have no trace context the current one: the
 * provider's (the request's span, from a tracer or a `traceparent`
 * header), or, when there is no provider or it returns null, a generated
 * one if `generateIfMissing` is on. Entries that already carry a trace
 * keep it.
 *
 * Preconditions: the provider returns a TraceContext or null; any other
 * value counts as null.
 *
 * Thread-safety: immutable; the provider decides what "current" means in
 * a long-running worker.
 *
 * Side effects: the provider's; generating reads the CSPRNG.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Logging\Core\Processor\TraceContextProcessor;
 * use KaririCode\Logging\Enum\LogLevel;
 * use KaririCode\Logging\ValueObject\LogEntry;
 * use KaririCode\Logging\ValueObject\TraceContext;
 *
 * $entry = new LogEntry(LogLevel::Info, 'Paid', 'app',
 *     new DateTimeImmutable('2026-11-28T13:14:15.123+00:00'), ['order' => 42]);
 * $header = '00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01';   // of the request
 * $processor = new TraceContextProcessor(
 *     static fn (): ?TraceContext => TraceContext::fromTraceparent($header),
 * );
 *
 * assert($processor->process($entry)->trace?->traceId === '4bf92f3577b34da6a3ce929d0e0e4736');
 * ```
 *
 * References: W3C Trace Context; ADR-001.
 *
 * @see https://www.w3.org/TR/trace-context/
 *
 * @api
 */
final readonly class TraceContextProcessor implements Processor
{
    /** @param (Closure(): mixed)|null $traceProvider returns the current TraceContext or null */
    public function __construct(
        private ?Closure $traceProvider = null,
        private bool $generateIfMissing = true,
    ) {}

    #[\Override]
    public function process(LogEntry $entry): LogEntry
    {
        if ($entry->trace !== null) {
            return $entry;
        }

        /** @var mixed $trace Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
        $trace = $this->traceProvider === null ? null : ($this->traceProvider)();

        if (!$trace instanceof TraceContext) {
            $trace = $this->generateIfMissing ? TraceContext::generate() : null;
        }

        return $trace === null ? $entry : $entry->withTrace($trace);
    }
}
