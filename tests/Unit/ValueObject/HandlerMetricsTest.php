<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\ValueObject;

use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\ValueObject\ChannelConfig;
use KaririCode\Logging\ValueObject\HandlerMetrics;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class HandlerMetricsTest extends TestCase
{
    #[Test]
    public function ratesOverTheEntriesReceived(): void
    {
        $metrics = new HandlerMetrics(entriesTotal: 8, entriesHandled: 6, entriesFailed: 2, lastWriteMs: 0.5, totalWriteMs: 4.0, levelCounts: ['info' => 8]);

        self::assertSame(0.25, $metrics->failureRate());
        self::assertSame(0.5, $metrics->averageWriteMs());
        self::assertSame(['info' => 8], $metrics->levelCounts);
        self::assertSame(6, $metrics->entriesHandled);
        self::assertSame(0.5, $metrics->lastWriteMs);
    }

    #[Test]
    public function ratesAreZeroBeforeTheFirstEntry(): void
    {
        $metrics = new HandlerMetrics(entriesTotal: 0, entriesHandled: 0, entriesFailed: 0, lastWriteMs: 0.0, totalWriteMs: 0.0, levelCounts: []);

        self::assertSame(0.0, $metrics->failureRate());
        self::assertSame(0.0, $metrics->averageWriteMs());
    }

    #[Test]
    public function channelConfigDefaults(): void
    {
        $config = new ChannelConfig();

        self::assertSame('default', $config->name);
        self::assertSame(LogLevel::Debug, $config->minimumLevel);
        self::assertSame([], $config->handlers);
        self::assertSame([], $config->processors);
        self::assertNull($config->sampler);
    }
}
