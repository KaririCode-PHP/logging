<?php

declare(strict_types=1);

namespace KaririCode\Logging\Contract;

/**
 * Log entry processor — enriches entries with additional data.
 *
 * Processors form a composable pipeline (ARFA 1.3 P2) that transforms
 * log entries before they reach handlers. Each processor receives an
 * immutable LogEntry and returns a new enriched instance.
 *
 * ## Built-in Processors
 *
 * | Processor              | Enrichment                              |
 * |------------------------|-----------------------------------------|
 * | TimestampProcessor     | High-resolution RFC 3339 timestamp      |
 * | TraceContextProcessor  | OpenTelemetry trace_id/span_id          |
 * | MemoryProcessor        | Peak/current memory usage               |
 * | HostProcessor          | Hostname, PID, PHP version              |
 * | SanitizationProcessor  | PII field redaction                     |
 * | ExceptionProcessor     | Throwable → structured stack trace      |
 *
 * ## Pipeline Composition
 *
 * ```php
 * $processors = [
 *     new TimestampProcessor(),
 *     new TraceContextProcessor($traceProvider),
 *     new SanitizationProcessor(['email', 'password']),
 * ];
 *
 * $enrichedEntry = array_reduce(
 *     $processors,
 *     fn(LogEntry $e, Processor $p) => $p->process($e),
 *     $originalEntry
 * );
 * ```
 *
 * @package KaririCode\Logging\Contract
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
interface Processor
{
    /**
     * Processes a log entry, returning an enriched copy.
     *
     * MUST return a new LogEntry instance — the original MUST NOT be modified.
     */
    public function process(LogEntry $entry): LogEntry;
}
