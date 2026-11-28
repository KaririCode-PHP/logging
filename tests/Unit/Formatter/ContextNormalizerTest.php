<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Formatter;

use KaririCode\Logging\Formatter\ContextNormalizer;
use PHPUnit\Framework\TestCase;

final class ContextNormalizerTest extends TestCase
{
    private ContextNormalizer $normalizer;

    protected function setUp(): void
    {
        $this->normalizer = new ContextNormalizer();
    }

    public function testScalarsPassThrough(): void
    {
        self::assertSame(42, $this->normalizer->normalize(42));
        self::assertSame(3.14, $this->normalizer->normalize(3.14));
        self::assertSame('hello', $this->normalizer->normalize('hello'));
        self::assertTrue($this->normalizer->normalize(true));
        self::assertNull($this->normalizer->normalize(null));
    }

    public function testArrayRecursiveNormalization(): void
    {
        $result = $this->normalizer->normalize([
            'key' => 'value',
            'nested' => ['a' => 1],
        ]);

        self::assertSame([
            'key' => 'value',
            'nested' => ['a' => 1],
        ], $result);
    }

    public function testMaxDepthProtection(): void
    {
        $normalizer = new ContextNormalizer(maxDepth: 2);

        $deepArray = ['a' => ['b' => ['c' => ['d' => 'too deep']]]];
        $result = $normalizer->normalize($deepArray);

        self::assertSame('[max depth reached]', $result['a']['b']['c']);
    }

    public function testDateTimeNormalization(): void
    {
        $date = new \DateTimeImmutable('2026-02-28T12:00:00+00:00');
        $result = $this->normalizer->normalize($date);

        self::assertIsString($result);
        self::assertStringContainsString('2026-02-28', $result);
    }

    public function testThrowableNormalization(): void
    {
        $exception = new \RuntimeException('test error', 42);
        $result = $this->normalizer->normalize($exception);

        self::assertIsArray($result);
        self::assertSame('RuntimeException', $result['class']);
        self::assertSame('test error', $result['message']);
        self::assertSame(42, $result['code']);
    }

    public function testStringableObjectNormalization(): void
    {
        $obj = new class implements \Stringable {
            public function __toString(): string
            {
                return 'stringable_output';
            }
        };

        $result = $this->normalizer->normalize($obj);
        self::assertSame('stringable_output', $result);
    }

    public function testLongStringTruncation(): void
    {
        $normalizer = new ContextNormalizer(maxStringLength: 20);
        $longString = str_repeat('a', 100);

        $result = $normalizer->normalize($longString);

        // 20 chars + '...[truncated]' = 34 chars
        self::assertSame(34, strlen($result));
        self::assertStringEndsWith('...[truncated]', $result);
        self::assertStringStartsWith(str_repeat('a', 20), $result);
    }
}
