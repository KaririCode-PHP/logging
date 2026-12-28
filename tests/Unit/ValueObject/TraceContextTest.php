<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\ValueObject;

use KaririCode\Logging\Exception\InvalidTraceContextException;
use KaririCode\Logging\Exception\LogCode;
use KaririCode\Logging\Tests\Unit\Double\Entries;
use KaririCode\Logging\ValueObject\TraceContext;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class TraceContextTest extends TestCase
{
    #[Test]
    public function keepsValidIds(): void
    {
        $trace = Entries::trace();

        self::assertSame(Entries::TRACE_ID, $trace->traceId);
        self::assertSame(Entries::SPAN_ID, $trace->spanId);
        self::assertSame(Entries::PARENT_SPAN_ID, $trace->parentSpanId);
        self::assertNull(Entries::trace(withParent: false)->parentSpanId);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidTraceIds(): iterable
    {
        yield 'uppercase' => ['4BF92F3577B34DA6A3CE929D0E0E4736'];
        yield 'too short' => ['4bf92f3577b34da6a3ce929d0e0e473'];
        yield 'too long' => ['4bf92f3577b34da6a3ce929d0e0e47360'];
        yield 'not hexadecimal' => ['4bf92f3577b34da6a3ce929d0e0e473g'];
        yield 'all zero' => [str_repeat('0', 32)];
        yield 'trailing newline' => [Entries::TRACE_ID . "\n"];
    }

    #[DataProvider('invalidTraceIds')]
    #[Group('fail-closed')]
    #[Test]
    public function rejectsTraceIdsW3cDoesNotAllow(string $traceId): void
    {
        $this->expectException(InvalidTraceContextException::class);
        $this->expectExceptionCode(LogCode::InvalidTraceId->value);

        new TraceContext(traceId: $traceId, spanId: Entries::SPAN_ID);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidSpanIds(): iterable
    {
        yield 'uppercase' => ['00F067AA0BA902B7'];
        yield 'too short' => ['00f067aa0ba902b'];
        yield 'all zero' => [str_repeat('0', 16)];
        yield 'trailing newline' => [Entries::SPAN_ID . "\n"];
    }

    #[DataProvider('invalidSpanIds')]
    #[Group('fail-closed')]
    #[Test]
    public function rejectsSpanIdsW3cDoesNotAllow(string $spanId): void
    {
        try {
            new TraceContext(traceId: Entries::TRACE_ID, spanId: $spanId);
            self::fail('expected InvalidTraceContextException');
        } catch (InvalidTraceContextException $e) {
            self::assertSame(LogCode::InvalidSpanId, $e->errorCode);
            self::assertStringContainsString('A span ID', $e->getMessage());
        }

        try {
            new TraceContext(traceId: Entries::TRACE_ID, spanId: Entries::SPAN_ID, parentSpanId: $spanId);
            self::fail('expected InvalidTraceContextException');
        } catch (InvalidTraceContextException $e) {
            self::assertSame(LogCode::InvalidSpanId, $e->errorCode);
            self::assertStringContainsString('A parent span ID', $e->getMessage());
        }
    }

    #[Test]
    public function generateStartsATraceWithRandomIds(): void
    {
        $first = TraceContext::generate();
        $second = TraceContext::generate();

        self::assertMatchesRegularExpression('/\A[0-9a-f]{32}\z/', $first->traceId);
        self::assertMatchesRegularExpression('/\A[0-9a-f]{16}\z/', $first->spanId);
        self::assertNull($first->parentSpanId);
        self::assertNotSame($first->traceId, $second->traceId);
        self::assertNotSame($first->spanId, $second->spanId);
    }

    #[Test]
    public function aTraceparentStartsAChildSpanInItsTrace(): void
    {
        $trace = TraceContext::fromTraceparent(' 00-' . Entries::TRACE_ID . '-' . Entries::SPAN_ID . '-01 ');

        self::assertNotNull($trace);
        self::assertSame(Entries::TRACE_ID, $trace->traceId);
        self::assertSame(Entries::SPAN_ID, $trace->parentSpanId);
        self::assertMatchesRegularExpression('/\A[0-9a-f]{16}\z/', $trace->spanId);
        self::assertNotSame(Entries::SPAN_ID, $trace->spanId);
    }

    #[Test]
    public function aLaterVersionMayCarryMoreFields(): void
    {
        $trace = TraceContext::fromTraceparent('cc-' . Entries::TRACE_ID . '-' . Entries::SPAN_ID . '-01-what-comes-next');

        self::assertSame(Entries::TRACE_ID, $trace?->traceId);
    }

    /** @return iterable<string, array{string}> */
    public static function unusableTraceparents(): iterable
    {
        yield 'empty' => [''];
        yield 'garbage' => ['not a header'];
        yield 'version ff' => ['ff-' . Entries::TRACE_ID . '-' . Entries::SPAN_ID . '-01'];
        yield 'version 00 with more fields' => ['00-' . Entries::TRACE_ID . '-' . Entries::SPAN_ID . '-01-extra'];
        yield 'zero trace' => ['00-' . str_repeat('0', 32) . '-' . Entries::SPAN_ID . '-01'];
        yield 'zero parent' => ['00-' . Entries::TRACE_ID . '-' . str_repeat('0', 16) . '-01'];
        yield 'uppercase' => ['00-' . strtoupper(Entries::TRACE_ID) . '-' . Entries::SPAN_ID . '-01'];
        yield 'short flags' => ['00-' . Entries::TRACE_ID . '-' . Entries::SPAN_ID . '-1'];
    }

    #[DataProvider('unusableTraceparents')]
    #[Group('fail-closed')]
    #[Test]
    public function anUnusableTraceparentGivesNull(string $header): void
    {
        self::assertNull(TraceContext::fromTraceparent($header));
    }
}
