<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Core\Formatter;

use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Exception\ConfigurationException;
use KaririCode\Logging\Exception\LogCode;
use KaririCode\Logging\Core\Formatter\ContextNormalizer;
use KaririCode\Logging\Tests\Unit\Double\Customer;
use PHPUnit\Framework\TestCase;

final class ContextNormalizerTest extends TestCase
{
    public function testDefaults(): void
    {
        $normalizer = new ContextNormalizer();

        self::assertSame(9, $normalizer->maxDepth);
        self::assertSame(10_000, $normalizer->maxStringLength);
    }

    public function testRejectsADepthOrLengthBelowOne(): void
    {
        foreach ([[0, 10], [10, 0]] as [$depth, $length]) {
            try {
                new ContextNormalizer(maxDepth: $depth, maxStringLength: $length);
                self::fail('expected ConfigurationException');
            } catch (ConfigurationException $e) {
                self::assertSame(LogCode::InvalidSetting, $e->errorCode);
            }
        }

        self::assertSame(1, new ContextNormalizer(maxDepth: 1, maxStringLength: 1)->maxDepth);
    }

    public function testScalarsAndNullPassUnchanged(): void
    {
        $normalizer = new ContextNormalizer();

        self::assertSame([null, true, false, 0, -7, 1.5, 'text'], $normalizer->normalize([null, true, false, 0, -7, 1.5, 'text']));
        self::assertSame('alone', $normalizer->normalize('alone'));
    }

    public function testNonFiniteFloatsBecomeStrings(): void
    {
        self::assertSame(['INF', '-INF', 'NaN'], new ContextNormalizer()->normalize([\INF, -\INF, \NAN]));
    }

    public function testStringsAreCutAtTheLengthInCharacters(): void
    {
        $normalizer = new ContextNormalizer(maxStringLength: 4);

        self::assertSame('abcd', $normalizer->normalize('abcd'));
        self::assertSame('abcd...[truncated]', $normalizer->normalize('abcde'));
        self::assertSame('ãéîõ...[truncated]', $normalizer->normalize('ãéîõü'));
        self::assertSame('ãéîõ', $normalizer->normalize('ãéîõ'));
    }

    public function testNestingStopsAtTheMaximumDepth(): void
    {
        $normalizer = new ContextNormalizer(maxDepth: 2);

        self::assertSame(['a' => ['b' => ['c' => '[max depth reached]']]], $normalizer->normalize(['a' => ['b' => ['c' => 1]]]));
        self::assertSame(['a' => ['b' => 1]], $normalizer->normalize(['a' => ['b' => 1]]));
    }

    public function testExceptionsBecomeStructures(): void
    {
        $previous = new \LogicException('first', 3);
        $exception = new \RuntimeException('second', 7, $previous);
        $line = __LINE__ - 1;

        $normalized = new ContextNormalizer()->normalize($exception);

        self::assertIsArray($normalized);
        self::assertSame(\RuntimeException::class, $normalized['class']);
        self::assertSame('second', $normalized['message']);
        self::assertSame(7, $normalized['code']);
        self::assertSame(__FILE__ . ':' . $line, $normalized['file']);
        self::assertIsArray($normalized['trace']);
        self::assertNotSame([], $normalized['trace']);
        self::assertIsArray($normalized['previous']);
        self::assertSame('first', $normalized['previous']['message']);
        self::assertSame(3, $normalized['previous']['code']);
    }

    public function testAnExceptionAtTheMaximumDepthLeavesOutItsFramesAndCause(): void
    {
        $exception = new \RuntimeException('deep', 0, new \LogicException('cause'));
        $normalized = new ContextNormalizer(maxDepth: 1)->normalize(['error' => $exception]);

        self::assertIsArray($normalized);
        self::assertIsArray($normalized['error']);
        self::assertSame(['class', 'message', 'code', 'file'], array_keys($normalized['error']));
    }

    public function testACauseOneLevelUpStillShowsItsMessage(): void
    {
        $exception = new \RuntimeException('top', 0, new \LogicException('cause', 0, new \LogicException('root')));
        $normalized = new ContextNormalizer(maxDepth: 1)->normalize($exception);

        self::assertIsArray($normalized);
        self::assertIsArray($normalized['previous']);
        self::assertSame('cause', $normalized['previous']['message']);
        self::assertArrayNotHasKey('previous', $normalized['previous']);
    }

    public function testLongExceptionMessagesAreCut(): void
    {
        $normalized = new ContextNormalizer(maxStringLength: 3)->normalize(new \RuntimeException('abcdef'));

        self::assertIsArray($normalized);
        self::assertSame('abc...[truncated]', $normalized['message']);
    }

    public function testDatesEnumsAndStringableObjects(): void
    {
        $stringable = new class implements \Stringable {
            public function __toString(): string
            {
                return 'stringable value';
            }
        };

        self::assertSame(
            ['2026-11-28T13:14:15.123+00:00', 2901, 'Info', 'strin...[truncated]', 'Closure'],
            new ContextNormalizer(maxStringLength: 5)->normalize([
                new \DateTimeImmutable('2026-11-28T13:14:15.123+00:00'),
                LogCode::UnknownLevel,
                LogLevel::Info,
                $stringable,
                static fn(): int => 1,
            ]),
        );
    }

    public function testObjectsShowTheirPublicPropertiesAndHideSensitiveOnes(): void
    {
        $customer = new Customer(name: 'Ana', taxId: '123.456.789-09', card: '4111 1111 1111 1111');

        self::assertSame(
            ['__class' => Customer::class, 'referrer' => null, 'name' => 'Ana', 'taxId' => '***', 'card' => '[card]'],
            new ContextNormalizer()->normalize($customer),
        );
        self::assertSame('private values are not written', $customer->password());
    }

    public function testACycleIsNamedInsteadOfFollowed(): void
    {
        $customer = new Customer(name: 'Ana', taxId: 'x', card: 'y');
        $customer->referrer = $customer;

        $normalized = new ContextNormalizer()->normalize($customer);

        self::assertIsArray($normalized);
        self::assertSame('[circular ' . Customer::class . ']', $normalized['referrer']);
    }

    public function testTheSameObjectTwiceIsNotACycle(): void
    {
        $shared = new Customer(name: 'Bia', taxId: 'x', card: 'y');

        $normalized = new ContextNormalizer()->normalize(['a' => $shared, 'b' => $shared]);

        self::assertIsArray($normalized);
        self::assertIsArray($normalized['a']);
        self::assertIsArray($normalized['b']);
        self::assertSame('Bia', $normalized['b']['name']);
    }

    public function testObjectPropertiesCountTowardsTheDepth(): void
    {
        $inner = new Customer(name: 'Inner', taxId: 'x', card: 'y');
        $outer = new Customer(name: 'Outer', taxId: 'x', card: 'y');
        $outer->referrer = $inner;

        $normalized = new ContextNormalizer(maxDepth: 1)->normalize($outer);

        self::assertIsArray($normalized);
        self::assertSame('Outer', $normalized['name']);
        self::assertIsArray($normalized['referrer']);
        self::assertSame(Customer::class, $normalized['referrer']['__class']);
        self::assertSame('[max depth reached]', $normalized['referrer']['name']);
    }

    public function testResources(): void
    {
        $open = fopen('php://memory', 'r');
        $closed = fopen('php://memory', 'r');
        self::assertIsResource($open);
        self::assertIsResource($closed);
        fclose($closed);

        self::assertSame(['resource(stream)', '[resource (closed)]'], new ContextNormalizer()->normalize([$open, $closed]));

        fclose($open);
    }


    public function testEachCauseIsOneLevelDeeperThanItsEffect(): void
    {
        $exception = new \RuntimeException('top', 0, new \LogicException('cause', 0, new \LogicException('root')));
        $normalized = new ContextNormalizer(maxDepth: 2)->normalize($exception);

        self::assertIsArray($normalized);
        self::assertIsArray($normalized['previous']);
        self::assertArrayHasKey('trace', $normalized['previous']);
        self::assertIsArray($normalized['previous']['previous']);
        self::assertSame('root', $normalized['previous']['previous']['message']);
        self::assertArrayNotHasKey('trace', $normalized['previous']['previous']);
    }

    public function testEveryFrameIsWritten(): void
    {
        $exception = new \RuntimeException('x');
        $normalized = new ContextNormalizer()->normalize($exception);

        self::assertIsArray($normalized);
        self::assertGreaterThan(1, count($exception->getTrace()));
        self::assertIsArray($normalized['trace']);
        self::assertCount(count($exception->getTrace()), $normalized['trace']);
    }
}
