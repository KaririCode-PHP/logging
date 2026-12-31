<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Core\Sampler;

use KaririCode\Logging\Contract\Processor;
use KaririCode\Logging\Core\ChannelLogger;
use KaririCode\Logging\Core\Processor\ExceptionProcessor;
use KaririCode\Logging\Core\Processor\SanitizationProcessor;
use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Exception\ConfigurationException;
use KaririCode\Logging\Exception\InvalidLevelException;
use KaririCode\Logging\Exception\LogCode;
use KaririCode\Logging\Core\Sampler\AdaptiveSampler;
use KaririCode\Logging\Core\Sampler\AlwaysSampler;
use KaririCode\Logging\Core\Sampler\RateSampler;
use KaririCode\Logging\Tests\Unit\Double\Entries;
use KaririCode\Logging\Tests\Unit\Double\RecordingHandler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

final class SamplersTest extends TestCase
{
    private float $now = 1_000.0;

    #[Test]
    public function alwaysSamplerKeepsEverything(): void
    {
        self::assertTrue(new AlwaysSampler()->shouldSample(Entries::at(level: LogLevel::Debug)));
    }

    #[Test]
    public function rateSamplerKeepsErrorsAndExceptionsAlways(): void
    {
        $sampler = new RateSampler(levelRates: ['debug' => 0.0, 'error' => 0.0, 'critical' => 0.0], defaultRate: 0.0);

        self::assertTrue($sampler->shouldSample(Entries::at(level: LogLevel::Error)));
        self::assertTrue($sampler->shouldSample(Entries::at(level: LogLevel::Critical)));
        self::assertTrue($sampler->shouldSample(Entries::at(level: LogLevel::Debug, context: ['exception' => new \RuntimeException()])));
        self::assertFalse($sampler->shouldSample(Entries::at(level: LogLevel::Debug, context: ['exception' => 'text'])));
        self::assertFalse($sampler->shouldSample(Entries::at(level: LogLevel::Warning)));
    }

    /** @return iterable<string, array{list<Processor>}> */
    public static function pipelines(): iterable
    {
        yield 'no processor' => [[]];
        yield 'the exception processor' => [[new ExceptionProcessor()]];
        yield 'redaction, then the exception processor' => [[new SanitizationProcessor(['file']), new ExceptionProcessor()]];
        yield 'the exception processor, then redaction' => [[new ExceptionProcessor(maxTraceDepth: 0), new SanitizationProcessor(['file'])]];
    }

    /** @param list<Processor> $processors */
    #[DataProvider('pipelines')]
    #[Test]
    public function samplersKeepAnEntryWithAnExceptionWhateverTheProcessorsDoToIt(array $processors): void
    {
        $adaptive = $this->adaptive(target: 1, window: 1);
        $this->overload($adaptive, entries: 100, seconds: 1.0);

        foreach ([new RateSampler(defaultRate: 0.0), $adaptive] as $sampler) {
            $handler = new RecordingHandler();
            $logger = new ChannelLogger(channel: 'app', handlers: [$handler], processors: $processors, sampler: $sampler);

            $logger->warning('retried', ['exception' => new \RuntimeException('timeout')]);
            $logger->warning('routine', ['exception' => ['class' => 'economy']]);

            self::assertSame(['retried'], $handler->messages());
        }
    }

    /**
     * A client chooses how long the body of its request is, and must not hide by it that the request failed (CWE-223).
     *
     * @param list<Processor> $processors
     */
    #[DataProvider('pipelines')]
    #[Test]
    #[Group('fail-closed')]
    public function samplersKeepAnEntryWithAnExceptionHoweverLongTheBodyBesideItIs(array $processors): void
    {
        $adaptive = $this->adaptive(target: 1, window: 1);
        $this->overload($adaptive, entries: 100, seconds: 1.0);
        $form = array_combine(array_map(static fn(int $i): string => "k{$i}", range(1, 12_000)), range(1, 12_000));

        foreach ([new RateSampler(defaultRate: 0.0), $adaptive] as $sampler) {
            $handler = new RecordingHandler();
            $logger = new ChannelLogger(channel: 'app', handlers: [$handler], processors: $processors, sampler: $sampler);

            $logger->warning('a list', ['body' => range(1, 12_000), 'exception' => new \RuntimeException('timeout')]);
            $logger->warning('rows', ['body' => array_fill(0, 4_000, ['a' => 1, 'b' => 2]), 'exception' => new \RuntimeException('timeout')]);
            $logger->warning('a form as the context', $form + ['exception' => new \RuntimeException('timeout')]);
            $logger->warning('routine', $form);

            self::assertSame(['a list', 'rows', 'a form as the context'], $handler->messages());
        }
    }

    #[Test]
    public function rateSamplerUsesTheLevelRateOrTheDefault(): void
    {
        $sampler = new RateSampler(levelRates: ['DEBUG' => 0.0, 'info' => 1.0], defaultRate: 0.0);

        self::assertFalse($sampler->shouldSample(Entries::at(level: LogLevel::Debug)));
        self::assertTrue($sampler->shouldSample(Entries::at(level: LogLevel::Info)));
        self::assertFalse($sampler->shouldSample(Entries::at(level: LogLevel::Notice)));
        self::assertTrue(new RateSampler()->shouldSample(Entries::at(level: LogLevel::Debug)), 'the default keeps everything');
    }

    #[Test]
    public function aPartialRateKeepsThatShareAtRandom(): void
    {
        $sampler = new RateSampler(levelRates: ['debug' => 0.3], randomizer: new Randomizer(new Mt19937(2026)));
        $kept = 0;

        for ($i = 0; $i < 10_000; ++$i) {
            $kept += $sampler->shouldSample(Entries::at(level: LogLevel::Debug)) ? 1 : 0;
        }

        self::assertGreaterThan(2_850, $kept);
        self::assertLessThan(3_150, $kept);
    }

    #[Test]
    public function rateSamplerRejectsUnknownLevelsAndRatesOutOfRange(): void
    {
        try {
            new RateSampler(levelRates: ['verbose' => 0.5]);
            self::fail('expected InvalidLevelException');
        } catch (InvalidLevelException $e) {
            self::assertSame(LogCode::UnknownLevel, $e->errorCode);
        }

        foreach ([[['debug' => 1.01], 1.0], [['debug' => -0.01], 1.0], [['debug' => \NAN], 1.0], [[], 1.5], [[], -0.5], [[], \NAN]] as [$rates, $default]) {
            try {
                new RateSampler(levelRates: $rates, defaultRate: $default);
                self::fail('expected ConfigurationException');
            } catch (ConfigurationException $e) {
                self::assertSame(LogCode::InvalidSetting, $e->errorCode);
                self::assertSame('RateSampler', $e->component);
            }
        }

        self::assertTrue(new RateSampler(levelRates: ['debug' => 0.0, 'info' => 1.0], defaultRate: 0.0)->shouldSample(Entries::at(level: LogLevel::Info)));
    }

    #[Test]
    public function adaptiveSamplerKeepsEverythingUntilAWindowIsOverTheTarget(): void
    {
        $sampler = $this->adaptive(target: 10, window: 1);

        for ($i = 0; $i < 50; ++$i) {
            self::assertTrue($sampler->shouldSample(Entries::at(level: LogLevel::Debug)));
        }

        self::assertSame(1.0, $sampler->currentRate());
    }

    #[Test]
    public function adaptiveSamplerLowersTheShareToMeetTheTarget(): void
    {
        $sampler = $this->adaptive(target: 10, window: 2);

        for ($i = 0; $i < 80; ++$i) {
            $sampler->shouldSample(Entries::at(level: LogLevel::Debug));
        }

        $this->now += 2.0;
        $kept = [];

        for ($i = 0; $i < 12; ++$i) {
            $kept[] = $sampler->shouldSample(Entries::at(level: LogLevel::Debug));
        }

        // 80 entries in 2 s is 40 per second against a target of 10: one in four.
        self::assertSame(0.25, $sampler->currentRate());
        self::assertSame([true, false, false, false, true, false, false, false, true, false, false, false], $kept);
    }

    #[Test]
    public function adaptiveSamplerKeepsErrorsAndExceptionsWhenSampling(): void
    {
        $sampler = $this->adaptive(target: 1, window: 1);

        for ($i = 0; $i < 100; ++$i) {
            $sampler->shouldSample(Entries::at(level: LogLevel::Debug));
        }

        $this->now += 1.0;
        $sampler->shouldSample(Entries::at(level: LogLevel::Debug));

        self::assertLessThan(1.0, $sampler->currentRate());
        self::assertTrue($sampler->shouldSample(Entries::at(level: LogLevel::Error)));
        self::assertTrue($sampler->shouldSample(Entries::at(level: LogLevel::Info, context: ['exception' => new \LogicException()])));
        self::assertFalse($sampler->shouldSample(Entries::at(level: LogLevel::Info)));
    }

    #[Test]
    public function adaptiveSamplerNeverGoesBelowTheMinimumRate(): void
    {
        $sampler = $this->adaptive(target: 1, window: 1, minimum: 0.5);

        for ($i = 0; $i < 1_000; ++$i) {
            $sampler->shouldSample(Entries::at(level: LogLevel::Debug));
        }

        $this->now += 1.0;
        $sampler->shouldSample(Entries::at(level: LogLevel::Debug));

        self::assertSame(0.5, $sampler->currentRate());
    }

    #[Test]
    public function adaptiveSamplerRecoversWhenTheVolumeFalls(): void
    {
        $sampler = $this->adaptive(target: 10, window: 1);

        for ($i = 0; $i < 100; ++$i) {
            $sampler->shouldSample(Entries::at(level: LogLevel::Debug));
        }

        $this->now += 1.0;
        $sampler->shouldSample(Entries::at(level: LogLevel::Debug));
        self::assertSame(0.1, $sampler->currentRate());

        $this->now += 1.0;
        $sampler->shouldSample(Entries::at(level: LogLevel::Debug));

        self::assertSame(1.0, $sampler->currentRate());
    }

    #[Test]
    public function adaptiveSamplerCountsAWindowOfExactlyTheTargetAsWithinIt(): void
    {
        $sampler = $this->adaptive(target: 10, window: 1);

        for ($i = 0; $i < 10; ++$i) {
            $sampler->shouldSample(Entries::at(level: LogLevel::Debug));
        }

        $this->now += 0.999;
        $sampler->shouldSample(Entries::at(level: LogLevel::Debug));
        self::assertSame(1.0, $sampler->currentRate(), 'the window is not over yet');

        $this->now += 0.001;
        $sampler->shouldSample(Entries::at(level: LogLevel::Debug));
        self::assertSame(0.909, round($sampler->currentRate(), 3), '11 entries in 1 s against 10');
    }

    #[Test]
    public function adaptiveSamplerRejectsUnusableSettings(): void
    {
        foreach ([[0, 10, 0.01], [10, 0, 0.01], [10, 10, 0.0], [10, 10, 1.01], [10, 10, \NAN]] as [$target, $window, $minimum]) {
            try {
                new AdaptiveSampler(targetPerSecond: $target, windowSeconds: $window, minimumRate: $minimum);
                self::fail('expected ConfigurationException');
            } catch (ConfigurationException $e) {
                self::assertSame(LogCode::InvalidSetting, $e->errorCode);
                self::assertSame('AdaptiveSampler', $e->component);
            }
        }

        self::assertSame(1.0, new AdaptiveSampler(targetPerSecond: 1, windowSeconds: 1, minimumRate: 1.0)->currentRate());
    }

    #[Test]
    public function adaptiveSamplerReadsTheMonotonicClockWithoutOne(): void
    {
        $sampler = new AdaptiveSampler();

        self::assertTrue($sampler->shouldSample(Entries::at(level: LogLevel::Debug)));
        self::assertSame(1.0, $sampler->currentRate());
    }

    private function adaptive(int $target, int $window, float $minimum = 0.01): AdaptiveSampler
    {
        return new AdaptiveSampler(targetPerSecond: $target, windowSeconds: $window, minimumRate: $minimum, clock: fn(): float => $this->now);
    }


    #[Test]
    public function adaptiveSamplerDefaultsAimAtAThousandPerSecondOverTenSeconds(): void
    {
        $sampler = new AdaptiveSampler(clock: fn(): float => $this->now);

        for ($i = 0; $i < 20_000; ++$i) {
            $sampler->shouldSample(Entries::at(level: LogLevel::Debug));
        }

        $this->now += 9.5;
        $sampler->shouldSample(Entries::at(level: LogLevel::Debug));
        self::assertSame(1.0, $sampler->currentRate(), 'the ten-second window is not over');

        $this->now += 0.5;
        $sampler->shouldSample(Entries::at(level: LogLevel::Debug));
        self::assertSame(0.5, round($sampler->currentRate(), 4), '20,001 entries in 10 s against 1,000 per second');
    }

    #[Test]
    public function theStrideIsTheNearestWholeNumber(): void
    {
        // 50 entries in 2 s is 25 per second against 10: a rate of 0.4, one in 2.5, kept as one in 3.
        $sampler = $this->adaptive(target: 10, window: 2);
        $this->overload($sampler, entries: 50, seconds: 2.0);
        self::assertSame(0.4, $sampler->currentRate());
        self::assertSame([false, false, true, false, false, true], $this->decisions($sampler, 6));

        // 10 entries in 1 s against 3: a rate of 0.3, one in 3.33, kept as one in 3.
        $this->now = 1_000.0;
        $other = $this->adaptive(target: 3, window: 1);
        $this->overload($other, entries: 10, seconds: 1.0);
        self::assertSame(0.3, round($other->currentRate(), 10));
        self::assertSame([false, false, true, false, false, true], $this->decisions($other, 6));
    }

    private function overload(AdaptiveSampler $sampler, int $entries, float $seconds): void
    {
        for ($i = 0; $i < $entries; ++$i) {
            $sampler->shouldSample(Entries::at(level: LogLevel::Debug));
        }

        $this->now += $seconds;
        // The first entry of the new window is kept (the first of every stride).
        self::assertTrue($sampler->shouldSample(Entries::at(level: LogLevel::Debug)));
    }

    /** @return list<bool> */
    private function decisions(AdaptiveSampler $sampler, int $count): array
    {
        $decisions = [];

        for ($i = 0; $i < $count; ++$i) {
            $decisions[] = $sampler->shouldSample(Entries::at(level: LogLevel::Debug));
        }

        return $decisions;
    }
}
