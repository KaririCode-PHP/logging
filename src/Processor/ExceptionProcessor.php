<?php

declare(strict_types=1);

namespace KaririCode\Logging\Processor;

use KaririCode\Logging\Contract\LogEntry;
use KaririCode\Logging\Contract\Processor;

/**
 * Extracts and structures Throwable instances from log context.
 *
 * When the context contains an 'exception' key with a \Throwable value
 * (per PSR-3 §1.3), this processor extracts it into a structured array
 * with class, message, code, file, line, and trace information.
 *
 * The original 'exception' key is replaced with the structured version
 * so formatters don't need to handle raw \Throwable objects.
 *
 * @package KaririCode\Logging\Processor
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
final class ExceptionProcessor implements Processor
{
    public function __construct(
        private readonly int $maxTraceDepth = 30,
        private readonly bool $includePrevious = true,
        private readonly int $maxPreviousDepth = 5,
    ) {
    }

    public function process(LogEntry $entry): LogEntry
    {
        $context = $entry->getContext();

        if (!isset($context['exception']) || !($context['exception'] instanceof \Throwable)) {
            return $entry;
        }

        $throwable = $context['exception'];
        $context['exception'] = $this->structureThrowable($throwable, 0);

        return $entry->withContext($context);
    }

    // ── Structuring ───────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private function structureThrowable(\Throwable $throwable, int $depth): array
    {
        $structured = [
            'class' => $throwable::class,
            'message' => $throwable->getMessage(),
            'code' => $throwable->getCode(),
            'file' => $throwable->getFile(),
            'line' => $throwable->getLine(),
            'trace' => $this->formatTrace($throwable),
        ];

        $previous = $throwable->getPrevious();
        if ($this->includePrevious && null !== $previous && $depth < $this->maxPreviousDepth) {
            $structured['previous'] = $this->structureThrowable($previous, $depth + 1);
        }

        return $structured;
    }

    /** @return list<string> */
    private function formatTrace(\Throwable $throwable): array
    {
        $frames = [];
        $trace = $throwable->getTrace();
        $limit = min(count($trace), $this->maxTraceDepth);

        for ($i = 0; $i < $limit; ++$i) {
            $frame = $trace[$i];
            $location = isset($frame['file'])
                ? $frame['file'] . ':' . ($frame['line'] ?? '?')
                : '[internal]';

            $call = '';
            if (isset($frame['class'])) {
                $call = $frame['class'] . ($frame['type'] ?? '::') . ($frame['function'] ?? '');
            } elseif (isset($frame['function'])) {
                $call = $frame['function'];
            }

            $frames[] = "#{$i} {$location} {$call}";
        }

        if (count($trace) > $this->maxTraceDepth) {
            $frames[] = '... ' . (count($trace) - $this->maxTraceDepth) . ' more frames';
        }

        return $frames;
    }
}
