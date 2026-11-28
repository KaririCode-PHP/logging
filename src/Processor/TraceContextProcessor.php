<?php

declare(strict_types=1);

namespace KaririCode\Logging\Processor;

use KaririCode\Logging\Contract\LogEntry;
use KaririCode\Logging\Contract\Processor;
use KaririCode\Logging\ValueObject\TraceContext;

/**
 * Enriches log entries with distributed trace context.
 *
 * Injects OpenTelemetry-compatible trace_id and span_id into log entries,
 * enabling correlation between logs and distributed traces across services.
 *
 * ## Trace Source Priority
 *
 * 1. Existing trace on the entry (preserved if present)
 * 2. External trace provider (callable)
 * 3. Auto-generated random trace context
 *
 * ## Usage with OpenTelemetry
 *
 * ```php
 * $processor = new TraceContextProcessor(
 *     traceProvider: fn() => TraceContext::fromOpenTelemetry(
 *         Span::getCurrent()->getContext()
 *     )
 * );
 * ```
 *
 * @package KaririCode\Logging\Processor
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
final class TraceContextProcessor implements Processor
{
    /** @var (callable(): ?TraceContext)|null */
    private $traceProvider;

    /** @param (callable(): ?TraceContext)|null $traceProvider */
    public function __construct(
        ?callable $traceProvider = null,
        private readonly bool $generateIfMissing = true,
    ) {
        $this->traceProvider = $traceProvider;
    }

    public function process(LogEntry $entry): LogEntry
    {
        if (null !== $entry->getTrace()) {
            return $entry;
        }

        $trace = null;

        if (null !== $this->traceProvider) {
            $trace = ($this->traceProvider)();
        }

        if (null === $trace && $this->generateIfMissing) {
            $trace = TraceContext::generate();
        }

        if (null === $trace) {
            return $entry;
        }

        return $entry->withTrace($trace);
    }
}
