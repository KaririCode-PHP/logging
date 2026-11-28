<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\ValueObject;

use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\ValueObject\LogEntry;
use KaririCode\Logging\ValueObject\TraceContext;
use PHPUnit\Framework\TestCase;

final class LogEntryTest extends TestCase
{
    // ── Construction ──────────────────────────────────────────────────

    public function testMinimalConstruction(): void
    {
        $entry = new LogEntry(
            level: LogLevel::Info,
            message: 'Test message',
        );

        self::assertSame(LogLevel::Info, $entry->getLevel());
        self::assertSame('Test message', $entry->getMessage());
        self::assertSame('default', $entry->getChannel());
        self::assertSame([], $entry->getContext());
        self::assertNull($entry->getTrace());
        self::assertSame([], $entry->getExtra());
        self::assertInstanceOf(\DateTimeImmutable::class, $entry->getTimestamp());
    }

    public function testFullConstruction(): void
    {
        $timestamp = new \DateTimeImmutable('2026-01-15T10:30:00+00:00');
        $trace = new TraceContext(traceId: 'aabb', spanId: 'ccdd');

        $entry = new LogEntry(
            level: LogLevel::Error,
            message: 'Something failed',
            channel: 'http',
            context: ['code' => 500],
            trace: $trace,
            extra: ['pid' => 1234],
            timestamp: $timestamp,
        );

        self::assertSame(LogLevel::Error, $entry->getLevel());
        self::assertSame('Something failed', $entry->getMessage());
        self::assertSame('http', $entry->getChannel());
        self::assertSame(['code' => 500], $entry->getContext());
        self::assertSame($trace, $entry->getTrace());
        self::assertSame(['pid' => 1234], $entry->getExtra());
        self::assertSame($timestamp, $entry->getTimestamp());
    }

    public function testTimestampDefaultsToUtcNow(): void
    {
        $before = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $entry = new LogEntry(level: LogLevel::Debug, message: 'test');
        $after = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        self::assertGreaterThanOrEqual($before, $entry->getTimestamp());
        self::assertLessThanOrEqual($after, $entry->getTimestamp());
        self::assertSame('UTC', $entry->getTimestamp()->getTimezone()->getName());
    }

    // ── Immutability (ARFA P1) ────────────────────────────────────────

    public function testWithContextReturnsNewInstance(): void
    {
        $original = new LogEntry(
            level: LogLevel::Info,
            message: 'test',
            context: ['a' => 1],
        );

        $modified = $original->withContext(['b' => 2]);

        self::assertNotSame($original, $modified);
        self::assertSame(['a' => 1], $original->getContext(), 'Original must not change');
        self::assertSame(['a' => 1, 'b' => 2], $modified->getContext());
    }

    public function testWithContextMergesOverExistingKeys(): void
    {
        $original = new LogEntry(
            level: LogLevel::Info,
            message: 'test',
            context: ['key' => 'old'],
        );

        $modified = $original->withContext(['key' => 'new']);
        self::assertSame(['key' => 'new'], $modified->getContext());
        self::assertSame(['key' => 'old'], $original->getContext());
    }

    public function testWithTraceReturnsNewInstance(): void
    {
        $original = new LogEntry(level: LogLevel::Info, message: 'test');
        $trace = new TraceContext(traceId: 'aabb', spanId: 'ccdd');

        $modified = $original->withTrace($trace);

        self::assertNotSame($original, $modified);
        self::assertNull($original->getTrace(), 'Original must not change');
        self::assertSame($trace, $modified->getTrace());
    }

    public function testWithExtraReturnsNewInstance(): void
    {
        $original = new LogEntry(
            level: LogLevel::Info,
            message: 'test',
            extra: ['host' => 'web-01'],
        );

        $modified = $original->withExtra(['pid' => 12345]);

        self::assertNotSame($original, $modified);
        self::assertSame(['host' => 'web-01'], $original->getExtra());
        self::assertSame(['host' => 'web-01', 'pid' => 12345], $modified->getExtra());
    }

    public function testWithMethodsPreserveAllOtherFields(): void
    {
        $timestamp = new \DateTimeImmutable('2026-01-01T00:00:00Z');
        $trace = new TraceContext(traceId: 'a', spanId: 'b');

        $original = new LogEntry(
            level: LogLevel::Warning,
            message: 'preserve test',
            channel: 'security',
            context: ['ip' => '10.0.0.1'],
            trace: $trace,
            extra: ['node' => 'us-east'],
            timestamp: $timestamp,
        );

        $modified = $original->withContext(['user' => 'admin']);

        self::assertSame(LogLevel::Warning, $modified->getLevel());
        self::assertSame('preserve test', $modified->getMessage());
        self::assertSame('security', $modified->getChannel());
        self::assertSame($trace, $modified->getTrace());
        self::assertSame(['node' => 'us-east'], $modified->getExtra());
        self::assertSame($timestamp, $modified->getTimestamp());
    }

    // ── PSR-3 Message Interpolation ───────────────────────────────────

    public function testInterpolatedMessageReplacesPlaceholders(): void
    {
        $entry = new LogEntry(
            level: LogLevel::Info,
            message: 'User {user_id} logged in from {ip}',
            context: ['user_id' => 42, 'ip' => '10.0.0.1'],
        );

        self::assertSame('User 42 logged in from 10.0.0.1', $entry->interpolatedMessage());
    }

    public function testInterpolatedMessageHandlesEmptyContext(): void
    {
        $entry = new LogEntry(
            level: LogLevel::Info,
            message: 'No placeholders here',
        );

        self::assertSame('No placeholders here', $entry->interpolatedMessage());
    }

    public function testInterpolatedMessageIgnoresNonScalarValues(): void
    {
        $entry = new LogEntry(
            level: LogLevel::Info,
            message: 'Data: {array_val}',
            context: ['array_val' => [1, 2, 3]],
        );

        self::assertSame('Data: {array_val}', $entry->interpolatedMessage());
    }

    public function testInterpolatedMessageHandlesStringableObjects(): void
    {
        $stringable = new class implements \Stringable {
            public function __toString(): string
            {
                return 'stringable_value';
            }
        };

        $entry = new LogEntry(
            level: LogLevel::Info,
            message: 'Object: {obj}',
            context: ['obj' => $stringable],
        );

        self::assertSame('Object: stringable_value', $entry->interpolatedMessage());
    }

    public function testInterpolatedMessageHandlesNullValues(): void
    {
        $entry = new LogEntry(
            level: LogLevel::Info,
            message: 'Value: {val}',
            context: ['val' => null],
        );

        self::assertSame('Value: ', $entry->interpolatedMessage());
    }

    public function testInterpolatedMessageHandlesBooleans(): void
    {
        $entry = new LogEntry(
            level: LogLevel::Info,
            message: 'Flag: {enabled}',
            context: ['enabled' => true],
        );

        self::assertSame('Flag: 1', $entry->interpolatedMessage());
    }

    // ── Readonly Class ────────────────────────────────────────────────

    public function testClassIsReadonly(): void
    {
        $reflection = new \ReflectionClass(LogEntry::class);
        self::assertTrue($reflection->isReadOnly());
    }

    public function testClassIsFinal(): void
    {
        $reflection = new \ReflectionClass(LogEntry::class);
        self::assertTrue($reflection->isFinal());
    }

    public function testImplementsLogEntryContract(): void
    {
        $entry = new LogEntry(level: LogLevel::Info, message: 'test');
        self::assertInstanceOf(\KaririCode\Logging\Contract\LogEntry::class, $entry);
    }
}
