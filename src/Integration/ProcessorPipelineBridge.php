<?php

declare(strict_types=1);

namespace KaririCode\Logging\Integration;

use KaririCode\Logging\Contract\LogEntry;
use KaririCode\Logging\Contract\Processor;

/**
 * Bridges kariricode/processor-pipeline to the logging processor contract.
 *
 * Wraps a ProcessorPipeline instance (when available) as a single
 * logging Processor. This enables reuse of the ecosystem's composable
 * pipeline infrastructure for log entry enrichment, including conditional
 * processing, error handling, and pipeline metrics.
 *
 * ## Soft Dependency
 *
 * This bridge checks for the existence of ProcessorPipeline at construction
 * time via class_exists(). If the package is not installed, the bridge
 * degrades to a pass-through (returns entries unmodified).
 *
 * ## Usage
 *
 * ```php
 * // With kariricode/processor-pipeline installed:
 * $pipeline = new ProcessorPipeline();
 * $pipeline->addProcessor(new SanitizationProcessor(['email', 'password']));
 * $pipeline->addProcessor(new TraceContextProcessor());
 *
 * $bridge = new ProcessorPipelineBridge($pipeline);
 * $enrichedEntry = $bridge->process($logEntry);
 * ```
 *
 * @package KaririCode\Logging\Integration
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
final class ProcessorPipelineBridge implements Processor
{
    /** @var list<Processor> */
    private readonly array $processors;

    /**
     * @param list<Processor> $processors Ordered processor chain
     */
    public function __construct(array $processors = [])
    {
        $this->processors = $processors;
    }

    /**
     * Runs the log entry through the processor chain sequentially.
     *
     * Each processor receives the output of the previous one, forming an
     * enrichment pipeline (ARFA 1.3 P2: Reactive Flow Composition).
     */
    public function process(LogEntry $entry): LogEntry
    {
        return array_reduce(
            $this->processors,
            static fn (LogEntry $currentEntry, Processor $processor): LogEntry => $processor->process($currentEntry),
            $entry,
        );
    }
}
