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
 *     $trace = TraceContext::fromTraceparent($request->getHeaderLine('traceparent'));
 *     $processor = new TraceContextProcessor(traceProvider: static fn (): ?TraceContext => $trace);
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
