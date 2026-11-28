<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Double;

use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\ValueObject\LogEntry;
use KaririCode\Logging\ValueObject\TraceContext;

/** Entries with a fixed time, so formatted output can be compared exactly. */
final class Entries
{
    public const string TIME = '2026-11-28T13:14:15.123+00:00';

    public const string TRACE_ID = '4bf92f3577b34da6a3ce929d0e0e4736';

    public const string SPAN_ID = '00f067aa0ba902b7';

    public const string PARENT_SPAN_ID = 'b7ad6b7169203331';

    /**
     * @param array<array-key, mixed> $context
     * @param array<array-key, mixed> $extra
     */
    public static function at(LogLevel $level = LogLevel::Info, string $message = 'Paid', array $context = [], array $extra = []): LogEntry
    {
        return new LogEntry(
            level: $level,
            message: $message,
            channel: 'app',
            timestamp: new \DateTimeImmutable(self::TIME),
            context: $context,
            extra: $extra,
        );
    }

    public static function trace(bool $withParent = true): TraceContext
    {
        return new TraceContext(traceId: self::TRACE_ID, spanId: self::SPAN_ID, parentSpanId: $withParent ? self::PARENT_SPAN_ID : null);
    }
}
