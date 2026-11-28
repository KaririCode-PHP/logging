<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Sink;

use KaririCode\Logging\Sink\NullSink;
use PHPUnit\Framework\TestCase;

final class NullSinkTest extends TestCase
{
    public function testWriteAlwaysReturnsTrue(): void
    {
        $sink = new NullSink();
        self::assertTrue($sink->write('anything'));
        self::assertTrue($sink->write(''));
    }

    public function testFlushDoesNotThrow(): void
    {
        $sink = new NullSink();
        $sink->flush();
        self::assertTrue(true); // No exception
    }

    public function testCloseDoesNotThrow(): void
    {
        $sink = new NullSink();
        $sink->close();
        self::assertTrue(true);
    }
}
