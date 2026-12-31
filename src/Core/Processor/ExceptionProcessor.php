<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core\Processor;

use KaririCode\Logging\Contract\Processor;
use KaririCode\Logging\Exception\ConfigurationException;
use KaririCode\Logging\Core\Formatter\StackFrame;
use KaririCode\Logging\Core\Redaction\ContextStart;
use KaririCode\Logging\ValueObject\LogEntry;
use Throwable;

// ── Processor: ExceptionProcessor ────────────────────────────────────
// Turns the context's exception into class, message, place and frames.
// ─────────────────────────────────────────────────────────────────────

/**
 * Replaces the Throwable that PSR-3 puts under the context key
 * "exception" with a structure every formatter writes the same way:
 * class, message, code, file, line, at most `maxTraceDepth` frames, and
 * the chain of previous exceptions up to `maxPreviousDepth` when
 * `includePrevious` is on. Entries without an exception pass unchanged. Of a
 * context with more than 10,001 fields, the first ones and the exception
 * stay: a record has 10,000 items.
 *
 * Preconditions: `maxTraceDepth` and `maxPreviousDepth` are 0 or more;
 * ConfigurationException otherwise.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Logging\Core\Processor\ExceptionProcessor;
 * use KaririCode\Logging\Enum\LogLevel;
 * use KaririCode\Logging\ValueObject\LogEntry;
 *
 * $entry = new LogEntry(LogLevel::Error, 'Payment failed', 'app',
 *     new DateTimeImmutable('2026-11-28T13:14:15.123+00:00'),
 *     ['exception' => new RuntimeException('Card declined')]);
 *
 * $exception = new ExceptionProcessor()->process($entry)->context['exception'];
 *
 * assert($exception['class'] === 'RuntimeException' && $exception['message'] === 'Card declined');
 * ```
 *
 * References: PSR-3 §1.3 (the "exception" key); ADR-001.
 *
 * @see https://www.php-fig.org/psr/psr-3/#13-context
 *
 * @api
 */
final readonly class ExceptionProcessor implements Processor
{
    public function __construct(
        private int $maxTraceDepth = 30,
        private bool $includePrevious = true,
        private int $maxPreviousDepth = 5,
    ) {
        if ($maxTraceDepth < 0 || $maxPreviousDepth < 0) {
            throw ConfigurationException::exceptionDepthNegative();
        }
    }

    #[\Override]
    public function process(LogEntry $entry): LogEntry
    {
        /** @var mixed $exception Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
        $exception = $entry->context['exception'] ?? null;

        return $exception instanceof Throwable
            ? $entry->withReplacedContext(array_replace(ContextStart::ofArray($entry->context), ['exception' => $this->structure($exception, 0)]))
            : $entry;
    }

    /** @return array<string, mixed> */
    private function structure(Throwable $throwable, int $depth): array
    {
        $structure = [
            'class' => $throwable::class,
            'message' => $throwable->getMessage(),
            'code' => $throwable->getCode(),
            'file' => $throwable->getFile(),
            'line' => $throwable->getLine(),
            'trace' => $this->frames($throwable),
        ];

        $previous = $throwable->getPrevious();

        if ($this->includePrevious && $previous !== null && $depth < $this->maxPreviousDepth) {
            $structure['previous'] = $this->structure($previous, $depth + 1);
        }

        return $structure;
    }

    /** @return list<string> "#n file:line Class->method", then how many frames were left out */
    private function frames(Throwable $throwable): array
    {
        $trace = $throwable->getTrace();
        $frames = [];

        foreach (array_slice(array: $trace, offset: 0, length: $this->maxTraceDepth) as $index => $frame) {
            $frames[] = "#{$index} " . StackFrame::describe($frame);
        }

        $omitted = count($trace) - $this->maxTraceDepth;

        if ($omitted > 0) {
            $frames[] = "... {$omitted} more frames";
        }

        return $frames;
    }
}
