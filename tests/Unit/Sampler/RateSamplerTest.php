<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Sampler;

use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Sampler\RateSampler;
use KaririCode\Logging\ValueObject\LogEntry;
use PHPUnit\Framework\TestCase;

final class RateSamplerTest extends TestCase
{
    public function testErrorLevelsAlwaysSampled(): void
    {
        // Set all rates to 0% — errors should still pass
        $sampler = new RateSampler(
            levelRates: [
                LogLevel::Emergency => 0.0,
                LogLevel::Alert => 0.0,
                LogLevel::Critical => 0.0,
                LogLevel::Error => 0.0,
            ],
            defaultRate: 0.0,
        );

        foreach ([LogLevel::Emergency, LogLevel::Alert, LogLevel::Critical, LogLevel::Error] as $level) {
            $entry = new LogEntry(level: $level, message: 'test');
            self::assertTrue($sampler->shouldSample($entry), "{$level->name} must always be sampled");
        }
    }

    public function testExceptionContextAlwaysSampled(): void
    {
        $sampler = new RateSampler(defaultRate: 0.0);
        $entry = new LogEntry(
            level: LogLevel::Info,
            message: 'test',
            context: ['exception' => new \RuntimeException('fail')],
        );

        self::assertTrue($sampler->shouldSample($entry));
    }

    public function testZeroRateNeverSamples(): void
    {
        $sampler = new RateSampler(
            levelRates: [LogLevel::Debug => 0.0],
        );

        $entry = new LogEntry(level: LogLevel::Debug, message: 'test');

        // Run many times to verify
        $sampled = 0;
        for ($i = 0; $i < 100; ++$i) {
            if ($sampler->shouldSample($entry)) {
                ++$sampled;
            }
        }

        self::assertSame(0, $sampled);
    }

    public function testFullRateAlwaysSamples(): void
    {
        $sampler = new RateSampler(
            levelRates: [LogLevel::Info => 1.0],
        );

        $entry = new LogEntry(level: LogLevel::Info, message: 'test');

        for ($i = 0; $i < 100; ++$i) {
            self::assertTrue($sampler->shouldSample($entry));
        }
    }

    public function testPartialRateSamplesStatistically(): void
    {
        $sampler = new RateSampler(
            levelRates: [LogLevel::Debug => 0.5],
        );

        $entry = new LogEntry(level: LogLevel::Debug, message: 'test');

        $sampled = 0;
        $iterations = 10_000;
        for ($i = 0; $i < $iterations; ++$i) {
            if ($sampler->shouldSample($entry)) {
                ++$sampled;
            }
        }

        // Should be roughly 50% — accept 30%-70% range for statistical safety
        $rate = $sampled / $iterations;
        self::assertGreaterThan(0.30, $rate, 'Sampling rate too low');
        self::assertLessThan(0.70, $rate, 'Sampling rate too high');
    }

    public function testDefaultRateAppliesForUnconfiguredLevels(): void
    {
        $sampler = new RateSampler(defaultRate: 0.0);
        $entry = new LogEntry(level: LogLevel::Info, message: 'test');

        // 0% default — should never sample non-error entries
        $sampled = 0;
        for ($i = 0; $i < 100; ++$i) {
            if ($sampler->shouldSample($entry)) {
                ++$sampled;
            }
        }

        self::assertSame(0, $sampled);
    }

    public function testRatesClampedToValidRange(): void
    {
        $sampler = new RateSampler(
            levelRates: [
                LogLevel::Debug => -5.0,   // Should clamp to 0.0
                LogLevel::Info => 999.0,   // Should clamp to 1.0
            ],
        );

        // Debug at 0.0 — never
        $entry = new LogEntry(level: LogLevel::Debug, message: 'test');
        $sampled = 0;
        for ($i = 0; $i < 100; ++$i) {
            if ($sampler->shouldSample($entry)) {
                ++$sampled;
            }
        }
        self::assertSame(0, $sampled);

        // Info at 1.0 — always
        $entry = new LogEntry(level: LogLevel::Info, message: 'test');
        for ($i = 0; $i < 100; ++$i) {
            self::assertTrue($sampler->shouldSample($entry));
        }
    }
}
