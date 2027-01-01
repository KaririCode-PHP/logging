<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Core\Processor;

use KaririCode\Logging\Exception\ConfigurationException;
use KaririCode\Logging\Exception\LogCode;
use KaririCode\Logging\Core\Processor\ExceptionProcessor;
use KaririCode\Logging\Core\Processor\HostProcessor;
use KaririCode\Logging\Core\Processor\MemoryProcessor;
use KaririCode\Logging\Core\Processor\TimestampProcessor;
use KaririCode\Logging\Core\Processor\TraceContextProcessor;
use KaririCode\Logging\Tests\Unit\Double\Entries;
use KaririCode\Logging\ValueObject\TraceContext;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ProcessorsTest extends TestCase
{
    #[Test]
    public function exceptionProcessorStructuresTheContextException(): void
    {
        $exception = new \RuntimeException('Payment failed', 42, new \LogicException('cause', 7));
        $line = __LINE__ - 1;
        $entry = new ExceptionProcessor()->process(Entries::at(context: ['exception' => $exception, 'order' => 9]));
        $structure = $entry->context['exception'];

        self::assertIsArray($structure);
        self::assertSame(\RuntimeException::class, $structure['class']);
        self::assertSame('Payment failed', $structure['message']);
        self::assertSame(42, $structure['code']);
        self::assertSame(__FILE__, $structure['file']);
        self::assertSame($line, $structure['line']);
        self::assertIsArray($structure['trace']);
        self::assertMatchesRegularExpression('/\A#0 .+:\d+ .+\z/', self::text($structure['trace'][0]));
        self::assertIsArray($structure['previous']);
        self::assertSame('cause', $structure['previous']['message']);
        self::assertSame(9, $entry->context['order']);
    }

    /** The body of a request can be the context itself, and a copy of all its fields could take the memory of the process. */
    #[Test]
    #[Group('fail-closed')]
    public function exceptionProcessorKeepsAsManyFieldsAsARecordCanHave(): void
    {
        $body = array_combine(array_map(static fn(int $i): string => "k{$i}", range(1, 12_000)), range(1, 12_000));
        $exception = new \RuntimeException('Payment failed');

        $first = new ExceptionProcessor()->process(Entries::at(context: ['exception' => $exception] + $body))->context;
        $last = new ExceptionProcessor()->process(Entries::at(context: $body + ['exception' => $exception]))->context;

        self::assertIsArray($first['exception']);
        self::assertSame('Payment failed', $first['exception']['message']);
        self::assertSame($first['exception'], $last['exception']);
        self::assertSame('k10002', array_key_last($first), 'the exception and more others than a record has');
        self::assertSame('k10003', array_key_last(array_diff_key($last, ['exception' => 0])));
        self::assertSame('exception', array_key_last($last), 'the exception is never the one that is left out');
    }

    #[Test]
    public function exceptionProcessorLimitsFramesAndSaysHowManyWereLeftOut(): void
    {
        $exception = $this->nested(5);
        $total = count($exception->getTrace());
        $structure = new ExceptionProcessor(maxTraceDepth: 2)->process(Entries::at(context: ['exception' => $exception]))->context['exception'];

        self::assertIsArray($structure);
        self::assertIsArray($structure['trace']);
        self::assertCount(3, $structure['trace']);
        self::assertStringStartsWith('#0 ', self::text($structure['trace'][0]));
        self::assertStringStartsWith('#1 ', self::text($structure['trace'][1]));
        self::assertSame('... ' . ($total - 2) . ' more frames', $structure['trace'][2]);
    }

    #[Test]
    public function exceptionProcessorWithEnoughDepthLeavesNothingOut(): void
    {
        $exception = new \RuntimeException('x');
        $total = count($exception->getTrace());
        $structure = new ExceptionProcessor(maxTraceDepth: $total)->process(Entries::at(context: ['exception' => $exception]))->context['exception'];

        self::assertIsArray($structure);
        self::assertIsArray($structure['trace']);
        self::assertCount($total, $structure['trace']);
        self::assertStringNotContainsString('more frames', self::text(end($structure['trace'])));
    }

    #[Test]
    public function exceptionProcessorFollowsTheCausesUpToTheirLimit(): void
    {
        $exception = new \RuntimeException('0', 0, new \RuntimeException('1', 0, new \RuntimeException('2', 0, new \RuntimeException('3'))));

        $two = new ExceptionProcessor(maxPreviousDepth: 2)->process(Entries::at(context: ['exception' => $exception]))->context['exception'];
        $none = new ExceptionProcessor(includePrevious: false)->process(Entries::at(context: ['exception' => $exception]))->context['exception'];
        $zero = new ExceptionProcessor(maxPreviousDepth: 0)->process(Entries::at(context: ['exception' => $exception]))->context['exception'];

        self::assertSame(['0', '1', '2'], $this->chain($two));
        self::assertSame(['0'], $this->chain($none));
        self::assertSame(['0'], $this->chain($zero));
        self::assertSame(['0', '1', '2', '3'], $this->chain(new ExceptionProcessor()->process(Entries::at(context: ['exception' => $exception]))->context['exception']));
    }

    #[Test]
    public function exceptionProcessorLeavesOtherEntriesAlone(): void
    {
        $plain = Entries::at(context: ['order' => 1]);
        $notAThrowable = Entries::at(context: ['exception' => 'just text']);
        $processor = new ExceptionProcessor();

        self::assertSame($plain, $processor->process($plain));
        self::assertSame($notAThrowable, $processor->process($notAThrowable));
    }

    #[Test]
    public function exceptionProcessorRejectsNegativeLimits(): void
    {
        foreach ([[-1, 0], [0, -1]] as [$frames, $previous]) {
            try {
                new ExceptionProcessor(maxTraceDepth: $frames, maxPreviousDepth: $previous);
                self::fail('expected ConfigurationException');
            } catch (ConfigurationException $e) {
                self::assertSame(LogCode::InvalidSetting, $e->errorCode);
                self::assertSame('ExceptionProcessor', $e->component);
            }
        }
    }

    #[Test]
    public function hostProcessorAddsWhereTheEntryWasWritten(): void
    {
        $extra = new HostProcessor()->process(Entries::at(extra: ['kept' => 1]))->extra;
        $hostname = gethostname();

        self::assertSame(1, $extra['kept']);
        self::assertSame($hostname === false || $hostname === '' ? 'unknown' : $hostname, $extra['hostname']);
        self::assertSame(getmypid(), $extra['pid']);
        self::assertSame(\PHP_VERSION, $extra['php_version']);
        self::assertSame(\PHP_SAPI, $extra['sapi']);
    }

    #[Test]
    public function memoryProcessorAddsBytes(): void
    {
        $extra = new MemoryProcessor()->process(Entries::at())->extra;

        self::assertIsInt($extra['memory_usage_bytes']);
        self::assertIsInt($extra['memory_peak_bytes']);
        self::assertGreaterThan(0, $extra['memory_usage_bytes']);
        self::assertGreaterThanOrEqual($extra['memory_usage_bytes'], $extra['memory_peak_bytes']);
        self::assertArrayNotHasKey('memory_usage', $extra);
    }

    #[Test]
    public function memoryProcessorCanWriteReadableSizes(): void
    {
        $real = new MemoryProcessor(formatAsReadable: true)->process(Entries::at())->extra;
        $allocated = new MemoryProcessor(realUsage: false, formatAsReadable: true)->process(Entries::at())->extra;

        // Real usage comes in 2 MiB chunks, so it reads as a whole number of megabytes.
        self::assertMatchesRegularExpression('/\A\d+ MB\z/', self::text($real['memory_usage']));
        self::assertMatchesRegularExpression('/\A\d+(\.\d{1,2})? (KB|MB)\z/', self::text($allocated['memory_usage']));
        self::assertMatchesRegularExpression('/\A\d+(\.\d{1,2})? (KB|MB)\z/', self::text($allocated['memory_peak']));
        self::assertArrayNotHasKey('memory_usage_bytes', $real);
    }

    #[Test]
    public function timestampProcessorAddsTheEntryTimeInMilliseconds(): void
    {
        self::assertSame(1_795_871_655_123, new TimestampProcessor()->process(Entries::at())->extra['timestamp_unix_ms']);
    }

    #[Test]
    public function traceContextProcessorGivesEntriesTheProvidersTrace(): void
    {
        $trace = Entries::trace();
        $processor = new TraceContextProcessor(traceProvider: static fn(): TraceContext => $trace);

        self::assertSame($trace, $processor->process(Entries::at())->trace);
    }

    #[Test]
    public function traceContextProcessorKeepsATraceTheEntryHas(): void
    {
        $existing = Entries::at()->withTrace(Entries::trace(withParent: false));
        $processor = new TraceContextProcessor(traceProvider: static fn(): TraceContext => Entries::trace());

        self::assertSame($existing, $processor->process($existing));
    }

    #[Test]
    public function traceContextProcessorGeneratesWhenTheProviderHasNothing(): void
    {
        foreach ([null, 'not a trace'] as $answer) {
            $trace = new TraceContextProcessor(traceProvider: static fn(): mixed => $answer)->process(Entries::at())->trace;

            self::assertNotNull($trace);
            self::assertMatchesRegularExpression('/\A[0-9a-f]{32}\z/', $trace->traceId);
        }

        self::assertNotNull(new TraceContextProcessor()->process(Entries::at())->trace);
    }

    #[Test]
    public function traceContextProcessorCanLeaveEntriesWithoutATrace(): void
    {
        $entry = Entries::at();

        self::assertSame($entry, new TraceContextProcessor(generateIfMissing: false)->process($entry));
        self::assertSame($entry, new TraceContextProcessor(traceProvider: static fn(): mixed => null, generateIfMissing: false)->process($entry));
    }

    private static function text(mixed $value): string
    {
        self::assertIsString($value);

        return $value;
    }

    #[Test]
    public function exceptionProcessorDefaultsKeepThirtyFramesAndFiveCauses(): void
    {
        $deep = $this->nested(40);
        $structure = new ExceptionProcessor()->process(Entries::at(context: ['exception' => $deep]))->context['exception'];
        self::assertIsArray($structure);
        self::assertIsArray($structure['trace']);
        self::assertCount(31, $structure['trace']);
        self::assertSame('... ' . (count($deep->getTrace()) - 30) . ' more frames', $structure['trace'][30]);

        $chain = new \RuntimeException('0');

        for ($i = 1; $i <= 7; ++$i) {
            $chain = new \RuntimeException((string) $i, 0, $chain);
        }

        self::assertSame(['7', '6', '5', '4', '3', '2'], $this->chain(new ExceptionProcessor()->process(Entries::at(context: ['exception' => $chain]))->context['exception']));
    }

    #[Test]
    public function exceptionProcessorAcceptsZeroLimits(): void
    {
        $exception = new \RuntimeException('x', 0, new \LogicException('cause'));
        $structure = new ExceptionProcessor(maxTraceDepth: 0, maxPreviousDepth: 0)->process(Entries::at(context: ['exception' => $exception]))->context['exception'];

        self::assertIsArray($structure);
        self::assertSame(['... ' . count($exception->getTrace()) . ' more frames'], $structure['trace']);
        self::assertArrayNotHasKey('previous', $structure);
    }

    #[Test]
    public function memorySizesAreWrittenInTheLargestFittingUnit(): void
    {
        self::assertSame(
            ['0 B', '1023 B', '1 KB', '1.5 KB', '1023.99 KB', '1 MB', '1.18 MB', '12.25 MB', '1 GB', '2 TB', '2048 TB'],
            array_map(MemoryProcessor::readable(...), [0, 1_023, 1_024, 1_536, 1_048_565, 1_048_576, 1_234_567, 12_845_056, 1_073_741_824, 2 * 1_099_511_627_776, 2_048 * 1_099_511_627_776]),
        );
    }

    private function nested(int $levels): \RuntimeException
    {
        return $levels === 0 ? new \RuntimeException('deep') : $this->nested($levels - 1);
    }

    /** @return list<string> the messages along the chain of causes */
    private function chain(mixed $structure): array
    {
        $messages = [];

        while (is_array($structure)) {
            $messages[] = self::text($structure['message']);
            $structure = $structure['previous'] ?? null;
        }

        return $messages;
    }
}
