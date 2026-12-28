<?php

declare(strict_types=1);

namespace KaririCode\Logging\Integration;

use KaririCode\Contract\Processor\Pipeline;
use KaririCode\Contract\Processor\Processor as ValueProcessor;
use KaririCode\Logging\Contract\Processor;
use KaririCode\Logging\Exception\ConfigurationException;
use KaririCode\Logging\ValueObject\LogEntry;

// ── Integration: ProcessorPipelineBridge ─────────────────────────────
// Runs a kariricode/contract processor pipeline over the context.
// ─────────────────────────────────────────────────────────────────────

/**
 * Applies a value pipeline of kariricode/contract — a Processor\Pipeline
 * from kariricode/processor-pipeline, or a single Processor\Processor —
 * to each entry's context, so the sanitizers and transformers an
 * application already uses for its input clean what it logs too. The
 * pipeline receives the context array and must return an array, which
 * replaces the context.
 *
 * Preconditions: the pipeline returns an array for an array; otherwise
 * process() throws ConfigurationException, which the channel logger
 * reports as a processor failure while the entry goes on unchanged.
 *
 * Thread-safety: immutable; the pipeline decides its own.
 *
 * Side effects: the pipeline's.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Contract\Processor\Processor as ValueProcessor;
 * use KaririCode\Logging\Enum\LogLevel;
 * use KaririCode\Logging\Integration\ProcessorPipelineBridge;
 * use KaririCode\Logging\ValueObject\LogEntry;
 *
 * $trim = new class implements ValueProcessor {
 *     public function process(mixed $input): mixed
 *     {
 *         return array_map(trim(...), $input);
 *     }
 * };
 * $entry = new LogEntry(LogLevel::Info, 'Paid', 'app',
 *     new DateTimeImmutable('2026-11-28T13:14:15.123+00:00'), ['name' => '  Ana  ']);
 *
 * assert(new ProcessorPipelineBridge($trim)->process($entry)->context === ['name' => 'Ana']);
 * ```
 *
 * References: kariricode/contract Processor\Pipeline; ADR-007.
 *
 * @see https://github.com/KaririCode-PHP/processor-pipeline
 *
 * @api
 */
final readonly class ProcessorPipelineBridge implements Processor
{
    public function __construct(
        private Pipeline|ValueProcessor $pipeline,
    ) {}

    #[\Override]
    public function process(LogEntry $entry): LogEntry
    {
        $context = $this->pipeline->process($entry->context);

        if (!is_array($context)) {
            throw ConfigurationException::pipelineContextNotAnArray();
        }

        return $entry->withReplacedContext($context);
    }
}
