<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core;

use KaririCode\Logging\Contract\Handler;
use KaririCode\Logging\Contract\Processor;
use KaririCode\Logging\Contract\Sampler;
use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Sampler\AlwaysSampler;
use KaririCode\Logging\ValueObject\LogEntry;
use Psr\Log\LoggerInterface;
use Psr\Log\LoggerTrait;

/**
 * Channel-scoped logger — processes entries through a composable pipeline.
 *
 * Each ChannelLogger represents a single logging channel (e.g., 'http',
 * 'security', 'database') with its own handler stack, processor pipeline,
 * sampler, and minimum level.
 *
 * ## Pipeline Architecture (ARFA 1.3 P2)
 *
 * ```
 * log(level, message, context)
 *   → Level gate (minimum level check)
 *   → LogEntry creation (immutable — P1)
 *   → Processor pipeline (enrichment — P2)
 *   → PSR-3 interpolation
 *   → Sampler gate (adaptive — P3)
 *   → Handler dispatch (parallel to all handlers)
 * ```
 *
 * ## Fail-Safety
 *
 * Handler failures are silently caught. A failing handler NEVER prevents
 * subsequent handlers from executing, and NEVER propagates to application
 * code.
 *
 * @package KaririCode\Logging\Core
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
final class ChannelLogger implements LoggerInterface
{
    use LoggerTrait;

    /** @var list<Handler> */
    private readonly array $handlers;

    /** @var list<Processor> */
    private readonly array $processors;

    private readonly Sampler $sampler;

    /**
     * @param list<Handler>   $handlers
     * @param list<Processor> $processors
     */
    public function __construct(
        private readonly string $channel,
        array $handlers = [],
        array $processors = [],
        private readonly LogLevel $minimumLevel = LogLevel::Debug,
        ?Sampler $sampler = null,
    ) {
        $this->handlers = $handlers;
        $this->processors = $processors;
        $this->sampler = $sampler ?? new AlwaysSampler();
    }

    // ── PSR-3 LoggerInterface ─────────────────────────────────────────

    /**
     * @param array<string, mixed> $context
     */
    public function log(mixed $level, string|\Stringable $message, array $context = []): void
    {
        $logLevel = $this->resolveLevel($level);

        // Level gate — discard entries below minimum
        if (!$logLevel->isAtLeast($this->minimumLevel)) {
            return;
        }

        // Create immutable entry (P1)
        $entry = new LogEntry(
            level: $logLevel,
            message: (string) $message,
            channel: $this->channel,
            context: $context,
        );

        // Processor pipeline (P2) — enrichment
        $entry = $this->applyProcessors($entry);

        // Sampler gate (P3) — adaptive rate control
        if (!$this->sampler->shouldSample($entry)) {
            return;
        }

        // Handler dispatch — fail-safe, parallel to all handlers
        $this->dispatchToHandlers($entry);
    }

    // ── Lifecycle ─────────────────────────────────────────────────────

    /**
     * Closes all handlers, flushing buffers and releasing resources.
     *
     * SHOULD be called during application shutdown (e.g., via
     * register_shutdown_function or DI container destructor).
     */
    public function close(): void
    {
        foreach ($this->handlers as $handler) {
            try {
                $handler->close();
            } catch (\Throwable) {
                // Fail-safe — closing failures are silent
            }
        }
    }

    // ── Pipeline Stages ───────────────────────────────────────────────

    private function applyProcessors(LogEntry $entry): LogEntry
    {
        foreach ($this->processors as $processor) {
            try {
                $entry = $processor->process($entry);
            } catch (\Throwable) {
                // Fail-safe — processor failures skip the processor
            }
        }

        return $entry;
    }

    private function dispatchToHandlers(LogEntry $entry): void
    {
        foreach ($this->handlers as $handler) {
            try {
                if ($handler->isHandling($entry)) {
                    $handler->handle($entry);
                }
            } catch (\Throwable) {
                // Fail-safe — handler failures are silent
            }
        }
    }

    // ── Level Resolution ──────────────────────────────────────────────

    private function resolveLevel(mixed $level): LogLevel
    {
        if ($level instanceof LogLevel) {
            return $level;
        }

        if (is_string($level)) {
            return LogLevel::fromPsr3String($level);
        }

        // PSR-3 allows string|Stringable for $level in log()
        if ($level instanceof \Stringable) {
            return LogLevel::fromPsr3String((string) $level);
        }

        return LogLevel::Debug;
    }
}
