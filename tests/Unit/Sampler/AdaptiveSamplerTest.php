<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Sampler;

use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Sampler\AdaptiveSampler;
use KaririCode\Logging\ValueObject\LogEntry;
use PHPUnit\Framework\TestCase;

final class AdaptiveSamplerTest extends TestCase
{
    public function testErrorLevelsAlwaysSampled(): void
    {
        $sampler = new AdaptiveSampler(targetEntriesPerSecond: 1);

        // Flood with entries to trigger rate reduction
        for ($i = 0; $i < 100; ++$i) {
            $sampler->shouldSample(new LogEntry(level: LogLevel::Debug, message: 'flood'));
        }

        // Error should still pass
        $entry = new LogEntry(level: LogLevel::Error, message: 'important');
        self::assertTrue($sampler->shouldSample($entry));
    }

    public function testExceptionContextAlwaysSampled(): void
    {
        $sampler = new AdaptiveSampler(targetEntriesPerSecond: 1);

        for ($i = 0; $i < 100; ++$i) {
            $sampler->shouldSample(new LogEntry(level: LogLevel::Debug, message: 'flood'));
        }

        $entry = new LogEntry(
            level: LogLevel::Info,
            message: 'test',
            context: ['exception' => new \RuntimeException('fail')],
        );
        self::assertTrue($sampler->shouldSample($entry));
    }

    public function testStartsAtFullRate(): void
    {
        $sampler = new AdaptiveSampler(targetEntriesPerSecond: 1_000);
        self::assertSame(1.0, $sampler->getCurrentRate());
    }

    public function testRateDecreaseUnderLoad(): void
    {
        $sampler = new AdaptiveSampler(
            targetEntriesPerSecond: 10,
            windowSeconds: 1,
        );

        // Generate many entries quickly
        for ($i = 0; $i < 1_000; ++$i) {
            $sampler->shouldSample(new LogEntry(level: LogLevel::Debug, message: 'load'));
        }

        // Rate should have decreased
        self::assertLessThan(1.0, $sampler->getCurrentRate());
    }

    public function testWindowEntryCountTracked(): void
    {
        $sampler = new AdaptiveSampler();

        $sampler->shouldSample(new LogEntry(level: LogLevel::Info, message: 'a'));
        $sampler->shouldSample(new LogEntry(level: LogLevel::Info, message: 'b'));
        $sampler->shouldSample(new LogEntry(level: LogLevel::Info, message: 'c'));

        self::assertSame(3, $sampler->getWindowEntryCount());
    }

    public function testMinimumRateEnforced(): void
    {
        $sampler = new AdaptiveSampler(
            targetEntriesPerSecond: 1,
            windowSeconds: 60,
            minimumRate: 0.05,
        );

        // Flood to push rate down
        for ($i = 0; $i < 10_000; ++$i) {
            $sampler->shouldSample(new LogEntry(level: LogLevel::Debug, message: 'flood'));
        }

        self::assertGreaterThanOrEqual(0.05, $sampler->getCurrentRate());
    }
}
