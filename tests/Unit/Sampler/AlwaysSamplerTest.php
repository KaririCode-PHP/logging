<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Sampler;

use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Sampler\AlwaysSampler;
use KaririCode\Logging\ValueObject\LogEntry;
use PHPUnit\Framework\TestCase;

final class AlwaysSamplerTest extends TestCase
{
    public function testAlwaysReturnsTrue(): void
    {
        $sampler = new AlwaysSampler();

        foreach (LogLevel::cases() as $level) {
            $entry = new LogEntry(level: $level, message: 'test');
            self::assertTrue($sampler->shouldSample($entry), $level->name);
        }
    }
}
