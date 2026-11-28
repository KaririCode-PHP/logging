<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\ValueObject;

use KaririCode\Logging\ValueObject\TraceContext;
use PHPUnit\Framework\TestCase;

final class TraceContextTest extends TestCase
{
    public function testConstructionWithAllFields(): void
    {
        $trace = new TraceContext(
            traceId: '4bf92f3577b34da6a3ce929d0e0e4736',
            spanId: '00f067aa0ba902b7',
            parentSpanId: 'abcdef1234567890',
        );

        self::assertSame('4bf92f3577b34da6a3ce929d0e0e4736', $trace->traceId);
        self::assertSame('00f067aa0ba902b7', $trace->spanId);
        self::assertSame('abcdef1234567890', $trace->parentSpanId);
    }

    public function testConstructionWithoutParentSpan(): void
    {
        $trace = new TraceContext(
            traceId: 'aabbccdd11223344aabbccdd11223344',
            spanId: '1122334455667788',
        );

        self::assertNull($trace->parentSpanId);
    }

    public function testGenerateProducesValidLengths(): void
    {
        $trace = TraceContext::generate();

        self::assertSame(32, strlen($trace->traceId), 'trace_id must be 32 hex chars');
        self::assertSame(16, strlen($trace->spanId), 'span_id must be 16 hex chars');
        self::assertNull($trace->parentSpanId);
    }

    public function testGenerateProducesHexStrings(): void
    {
        $trace = TraceContext::generate();

        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $trace->traceId);
        self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $trace->spanId);
    }

    public function testGenerateProducesUniqueIds(): void
    {
        $trace1 = TraceContext::generate();
        $trace2 = TraceContext::generate();

        self::assertNotSame($trace1->traceId, $trace2->traceId);
        self::assertNotSame($trace1->spanId, $trace2->spanId);
    }

    public function testToArrayContainsAllFields(): void
    {
        $trace = new TraceContext(
            traceId: 'aabb',
            spanId: 'ccdd',
            parentSpanId: 'eeff',
        );

        $expected = [
            'trace_id' => 'aabb',
            'span_id' => 'ccdd',
            'parent_span_id' => 'eeff',
        ];

        self::assertSame($expected, $trace->toArray());
    }

    public function testToArrayWithNullParent(): void
    {
        $trace = new TraceContext(traceId: 'aabb', spanId: 'ccdd');

        self::assertNull($trace->toArray()['parent_span_id']);
    }

    public function testIsReadonly(): void
    {
        $trace = new TraceContext(traceId: 'a', spanId: 'b');
        $reflection = new \ReflectionClass($trace);

        self::assertTrue($reflection->isReadOnly());
    }
}
