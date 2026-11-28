<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Processor;

use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Processor\ExceptionProcessor;
use KaririCode\Logging\ValueObject\LogEntry;
use PHPUnit\Framework\TestCase;

final class ExceptionProcessorTest extends TestCase
{
    public function testStructuresThrowableInContext(): void
    {
        $processor = new ExceptionProcessor();
        $exception = new \RuntimeException('Something failed', 42);
        $entry = new LogEntry(
            level: LogLevel::Error,
            message: 'test',
            context: ['exception' => $exception],
        );

        $result = $processor->process($entry);
        $structured = $result->getContext()['exception'];

        self::assertIsArray($structured);
        self::assertSame(\RuntimeException::class, $structured['class']);
        self::assertSame('Something failed', $structured['message']);
        self::assertSame(42, $structured['code']);
        self::assertArrayHasKey('file', $structured);
        self::assertArrayHasKey('line', $structured);
        self::assertArrayHasKey('trace', $structured);
        self::assertIsArray($structured['trace']);
    }

    public function testIncludesPreviousException(): void
    {
        $processor = new ExceptionProcessor();
        $previous = new \InvalidArgumentException('root cause');
        $exception = new \RuntimeException('wrapper', 0, $previous);
        $entry = new LogEntry(
            level: LogLevel::Error,
            message: 'test',
            context: ['exception' => $exception],
        );

        $result = $processor->process($entry);
        $structured = $result->getContext()['exception'];

        self::assertArrayHasKey('previous', $structured);
        self::assertSame(\InvalidArgumentException::class, $structured['previous']['class']);
        self::assertSame('root cause', $structured['previous']['message']);
    }

    public function testLimitsPreviousDepth(): void
    {
        $processor = new ExceptionProcessor(maxPreviousDepth: 2);

        // Create chain: ex3 -> ex2 -> ex1 -> ex0
        $chain = new \RuntimeException('ex0');
        for ($i = 1; $i <= 3; ++$i) {
            $chain = new \RuntimeException("ex{$i}", 0, $chain);
        }

        $entry = new LogEntry(
            level: LogLevel::Error,
            message: 'test',
            context: ['exception' => $chain],
        );

        $result = $processor->process($entry);
        $structured = $result->getContext()['exception'];

        // ex3 -> previous: ex2 -> previous: ex1 (depth 2 reached, stops)
        self::assertArrayHasKey('previous', $structured);
        self::assertArrayHasKey('previous', $structured['previous']);
        self::assertArrayNotHasKey('previous', $structured['previous']['previous']);
    }

    public function testLimitsTraceDepth(): void
    {
        $processor = new ExceptionProcessor(maxTraceDepth: 3);
        $exception = new \RuntimeException('test');
        $entry = new LogEntry(
            level: LogLevel::Error,
            message: 'test',
            context: ['exception' => $exception],
        );

        $result = $processor->process($entry);
        $trace = $result->getContext()['exception']['trace'];

        // Should have at most 3 frames + possible "... N more frames" message
        $frameCount = count(array_filter($trace, fn ($t) => str_starts_with($t, '#')));
        self::assertLessThanOrEqual(3, $frameCount);
    }

    public function testPassesThroughWhenNoException(): void
    {
        $processor = new ExceptionProcessor();
        $entry = new LogEntry(
            level: LogLevel::Info,
            message: 'test',
            context: ['action' => 'login'],
        );

        $result = $processor->process($entry);
        self::assertSame($entry, $result);
    }

    public function testPassesThroughWhenExceptionKeyIsNotThrowable(): void
    {
        $processor = new ExceptionProcessor();
        $entry = new LogEntry(
            level: LogLevel::Info,
            message: 'test',
            context: ['exception' => 'not a throwable'],
        );

        $result = $processor->process($entry);
        self::assertSame($entry, $result);
    }
}
