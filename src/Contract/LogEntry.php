<?php

declare(strict_types=1);

namespace KaririCode\Logging\Contract;

use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\ValueObject\TraceContext;

/**
 * Immutable structured log entry contract.
 *
 * Defines the shape of a log record as it flows through the logging pipeline.
 * Implementations MUST be immutable — mutation methods return new instances
 * (ARFA 1.3 P1: Immutable State Transformation).
 *
 * ## Pipeline Flow
 *
 * ```
 * Logger::info(message, context)
 *   → new LogEntry(...)           [creation]
 *   → Processor::process(entry)   [enrichment — returns new entry]
 *   → Sampler::shouldSample(entry)[decision]
 *   → Handler::handle(entry)      [dispatch to formatter + sink]
 * ```
 *
 * ## Immutability Contract
 *
 * Every with*() method MUST return a NEW instance. The original MUST remain
 * unchanged. This guarantees thread-safety in async contexts and enables
 * branching pipelines where the same entry feeds multiple handlers without
 * cross-contamination.
 *
 * ## References
 *
 * - PSR-3: Logger Interface — log entry structure
 * - OpenTelemetry Logs Data Model — trace correlation fields
 * - ARFA 1.3 §4.1: Immutable State Transformation
 *
 * @package KaririCode\Logging\Contract
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
interface LogEntry
{
    public function getLevel(): LogLevel;

    public function getMessage(): string;

    public function getChannel(): string;

    /** @return array<string, mixed> */
    public function getContext(): array;

    public function getTrace(): ?TraceContext;

    /** @return array<string, mixed> */
    public function getExtra(): array;

    public function getTimestamp(): \DateTimeImmutable;

    /** @param array<string, mixed> $additionalContext */
    public function withContext(array $additionalContext): static;

    public function withTrace(TraceContext $trace): static;

    /** @param array<string, mixed> $additionalExtra */
    public function withExtra(array $additionalExtra): static;
}
