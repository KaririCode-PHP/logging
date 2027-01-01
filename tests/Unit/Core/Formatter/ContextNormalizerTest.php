<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Core\Formatter;

use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Exception\ConfigurationException;
use KaririCode\Logging\Exception\LogCode;
use KaririCode\Logging\Core\Formatter\ContextNormalizer;
use KaririCode\Logging\Tests\Unit\Double\Customer;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ContextNormalizerTest extends TestCase
{
    #[Test]
    public function defaults(): void
    {
        $normalizer = new ContextNormalizer();

        self::assertSame(9, $normalizer->maxDepth);
        self::assertSame(10_000, $normalizer->maxStringLength);
    }

    #[Test]
    public function rejectsADepthOrLengthBelowOne(): void
    {
        foreach ([[0, 10], [10, 0]] as [$depth, $length]) {
            try {
                new ContextNormalizer(maxDepth: $depth, maxStringLength: $length);
                self::fail('expected ConfigurationException');
            } catch (ConfigurationException $e) {
                self::assertSame(LogCode::InvalidSetting, $e->errorCode);
                self::assertSame('ContextNormalizer', $e->component);
            }
        }

        self::assertSame(1, new ContextNormalizer(maxDepth: 1, maxStringLength: 1)->maxDepth);
    }

    #[Test]
    public function scalarsAndNullPassUnchanged(): void
    {
        $normalizer = new ContextNormalizer();

        self::assertSame([null, true, false, 0, -7, 1.5, 'text'], $normalizer->normalize([null, true, false, 0, -7, 1.5, 'text']));
        self::assertSame('alone', $normalizer->normalize('alone'));
    }

    #[Test]
    public function nonFiniteFloatsBecomeStrings(): void
    {
        self::assertSame(['INF', '-INF', 'NaN'], new ContextNormalizer()->normalize([\INF, -\INF, \NAN]));
    }

    #[Test]
    public function stringsAreCutAtTheLengthInCharacters(): void
    {
        $normalizer = new ContextNormalizer(maxStringLength: 4);

        self::assertSame('abcd', $normalizer->normalize('abcd'));
        self::assertSame('abcd...[truncated]', $normalizer->normalize('abcde'));
        self::assertSame('ãéîõ...[truncated]', $normalizer->normalize('ãéîõü'));
        self::assertSame('ãéîõ', $normalizer->normalize('ãéîõ'));
    }

    #[Test]
    public function nestingStopsAtTheMaximumDepth(): void
    {
        $normalizer = new ContextNormalizer(maxDepth: 2);

        self::assertSame(['a' => ['b' => ['c' => '[max depth reached]']]], $normalizer->normalize(['a' => ['b' => ['c' => 1]]]));
        self::assertSame(['a' => ['b' => 1]], $normalizer->normalize(['a' => ['b' => 1]]));
    }

    #[Test]
    public function exceptionsBecomeStructures(): void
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

    #[Test]
    public function anExceptionAtTheMaximumDepthLeavesOutItsFramesAndCause(): void
    {
        $exception = new \RuntimeException('deep', 0, new \LogicException('cause'));
        $normalized = new ContextNormalizer(maxDepth: 1)->normalize(['error' => $exception]);

        self::assertIsArray($normalized);
        self::assertIsArray($normalized['error']);
        self::assertSame(['class', 'message', 'code', 'file'], array_keys($normalized['error']));
    }

    #[Test]
    public function aCauseOneLevelUpStillShowsItsMessage(): void
    {
        $exception = new \RuntimeException('top', 0, new \LogicException('cause', 0, new \LogicException('root')));
        $normalized = new ContextNormalizer(maxDepth: 1)->normalize($exception);

        self::assertIsArray($normalized);
        self::assertIsArray($normalized['previous']);
        self::assertSame('cause', $normalized['previous']['message']);
        self::assertArrayNotHasKey('previous', $normalized['previous']);
    }

    #[Test]
    public function longExceptionMessagesAreCut(): void
    {
        $normalized = new ContextNormalizer(maxStringLength: 3)->normalize(new \RuntimeException('abcdef'));

        self::assertIsArray($normalized);
        self::assertSame('abc...[truncated]', $normalized['message']);
    }

    #[Test]
    public function datesEnumsAndStringableObjects(): void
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

    #[Test]
    #[Group('fail-closed')]
    public function objectsShowTheirPublicPropertiesAndHideSensitiveOnes(): void
    {
        $customer = new Customer(name: 'Ana', taxId: '123.456.789-09', card: '4111 1111 1111 1111');

        self::assertSame(
            ['__class' => Customer::class, 'referrer' => null, 'name' => 'Ana', 'taxId' => '***', 'card' => '[card]'],
            new ContextNormalizer()->normalize($customer),
        );
        self::assertSame('private values are not written', $customer->password());

        // The object that json_decode() makes declares nothing, so the names of its fields decide.
        self::assertSame(
            ['__class' => 'stdClass', 'name' => 'Ana', 'Password' => '***', 7 => 'x'],
            new ContextNormalizer()->normalize((object) ['name' => 'Ana', 'Password' => 'p', 7 => 'x']),
        );
    }

    #[Test]
    #[Group('fail-closed')]
    public function theKeysOfAnArrayInsideAnObjectAreCheckedAtEveryDepth(): void
    {
        $request = new \stdClass();
        $request->headers = ['Authorization' => 'Bearer x', 'Accept' => 'json'];
        $request->parts = [['name' => 'ana', 'form' => ['password' => 'p']]];
        $request->inner = (object) ['options' => ['X-Api-Key' => 'k', 'retries' => 2]];

        self::assertSame(
            ['request' => [
                '__class' => 'stdClass',
                'headers' => ['Authorization' => '***', 'Accept' => 'json'],
                'parts' => [['name' => 'ana', 'form' => ['password' => '***']]],
                'inner' => ['__class' => 'stdClass', 'options' => ['X-Api-Key' => '***', 'retries' => 2]],
            ]],
            new ContextNormalizer()->normalize(['request' => $request]),
        );
    }

    /** A channel built in code without a SanitizationProcessor writes the keys of its context as given (ADR-009). */
    #[Test]
    public function theKeysOfAnArrayOutsideAnObjectAreLeftToTheProcessor(): void
    {
        $context = ['before' => (object) ['a' => 1], 'form' => ['password' => 'p']];

        self::assertSame(
            ['before' => ['__class' => 'stdClass', 'a' => 1], 'form' => ['password' => 'p']],
            new ContextNormalizer()->normalize($context),
        );
    }

    #[Test]
    public function aCycleIsNamedInsteadOfFollowed(): void
    {
        $customer = new Customer(name: 'Ana', taxId: 'x', card: 'y');
        $customer->referrer = $customer;

        $normalized = new ContextNormalizer()->normalize($customer);

        self::assertIsArray($normalized);
        self::assertSame('[circular ' . Customer::class . ']', $normalized['referrer']);
    }

    #[Test]
    public function theSameObjectTwiceIsNotACycle(): void
    {
        $shared = new Customer(name: 'Bia', taxId: 'x', card: 'y');

        $normalized = new ContextNormalizer()->normalize(['a' => $shared, 'b' => $shared]);

        self::assertIsArray($normalized);
        self::assertIsArray($normalized['a']);
        self::assertIsArray($normalized['b']);
        self::assertSame('Bia', $normalized['b']['name']);
    }

    #[Test]
    public function objectPropertiesCountTowardsTheDepth(): void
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

    /** A processor or a buffer read the object before; the formatter writes the same record (ADR-011). */
    #[Test]
    public function theDataOfAnObjectIsWrittenLikeTheObject(): void
    {
        $customer = new Customer(name: 'Ana', taxId: 'x', card: 'y');
        $data = ['__class' => Customer::class, 'referrer' => null, 'name' => 'Ana'];
        $last = new ContextNormalizer(maxDepth: 1);

        self::assertSame(
            ['customer' => ['__class' => Customer::class, 'referrer' => '[max depth reached]', 'name' => '[max depth reached]']],
            $last->normalize(['customer' => $data]),
        );
        self::assertSame(['customer' => ['__class' => Customer::class]], $last->normalize(['customer' => ['__class' => Customer::class]]));
        self::assertSame($data, array_slice((array) new ContextNormalizer()->normalize($customer), 0, 3));
    }

    #[Test]
    public function theClassInTheDataOfAnObjectIsNoItem(): void
    {
        $rows = array_fill(0, 5_000, ['__class' => \stdClass::class, 'id' => 1]);

        self::assertSame($rows, new ContextNormalizer()->normalize($rows));
    }

    /** A key of the caller that only looks like it is an item like any other, and what it names is never loaded (CWE-470). */
    #[Test]
    #[Group('fail-closed')]
    public function aNameThatIsNoLoadedClassIsAnOrdinaryValue(): void
    {
        $asked = [];
        $loader = static function (string $class) use (&$asked): void {
            $asked[] = $class;
        };
        spl_autoload_register($loader);

        try {
            $normalized = new ContextNormalizer(maxDepth: 1, maxStringLength: 12)->normalize(['form' => ['__class' => 'App\\Unknown'], '__class' => 'App\\Unknown\\Type']);
        } finally {
            spl_autoload_unregister($loader);
        }

        self::assertSame(['form' => ['__class' => '[max depth reached]'], '__class' => 'App\\Unknown\\...[truncated]'], $normalized);
        self::assertSame([], $asked);
    }

    #[Test]
    public function resources(): void
    {
        $open = fopen('php://memory', 'r');
        $closed = fopen('php://memory', 'r');
        self::assertIsResource($open);
        self::assertIsResource($closed);
        fclose($closed);

        self::assertSame(['resource(stream)', '[resource (closed)]'], new ContextNormalizer()->normalize([$open, $closed]));

        fclose($open);
    }


    #[Test]
    public function eachCauseIsOneLevelDeeperThanItsEffect(): void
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

    #[Test]
    public function everyFrameIsWritten(): void
    {
        $exception = new \RuntimeException('x');
        $normalized = new ContextNormalizer()->normalize($exception);

        self::assertIsArray($normalized);
        self::assertGreaterThan(1, count($exception->getTrace()));
        self::assertIsArray($normalized['trace']);
        self::assertCount(count($exception->getTrace()), $normalized['trace']);
    }

    /** Objects that list each other: every path through them is another copy, so depth alone allows 40! / 31! of them. */
    #[Test]
    #[Group('fail-closed')]
    public function objectsThatReferToManyOthersCannotExhaustTheMemory(): void
    {
        $users = array_map(static fn(int $id): object => (object) ['id' => $id, 'friends' => []], range(1, 40));

        foreach ($users as $user) {
            foreach ($users as $other) {
                if ($user !== $other) {
                    $user->friends[] = $other;
                }
            }
        }

        $normalized = new ContextNormalizer()->normalize(['user' => $users[0]]);

        self::assertIsArray($normalized);
        // One marker for each level left open, and "__class", which is not an item, for each object.
        self::assertLessThan(20_100, count($normalized, \COUNT_RECURSIVE));
        self::assertStringContainsString('[max items reached]', (string) json_encode($normalized));
    }

    #[Test]
    public function theItemsOfOneValueAreCountedTogether(): void
    {
        $list = range(1, 9_998);

        $normalized = new ContextNormalizer()->normalize(['a' => 1, 'list' => $list]);
        self::assertSame(['a' => 1, 'list' => $list], $normalized, 'ten thousand items are written');

        $normalized = new ContextNormalizer()->normalize(['a' => 1, 'list' => $list, 'cut' => 'x', 'dropped' => 'y']);
        self::assertSame(['a' => 1, 'list' => $list, 'cut' => '[max items reached]'], $normalized);

        $object = (object) ['a' => 1, 'list' => $list, 'cut' => 'x', 'dropped' => 'y'];
        self::assertSame(['__class' => 'stdClass', 'a' => 1, 'list' => $list, 'cut' => '[max items reached]'], new ContextNormalizer()->normalize($object));

        $list = range(1, 9_997);
        $normalized = new ContextNormalizer()->normalize(['list' => $list, 'customer' => new Customer(name: 'Ana', taxId: 'x', card: 'y')]);
        self::assertSame(['list' => $list, 'customer' => ['__class' => Customer::class, 'referrer' => null, 'name' => '[max items reached]']], $normalized);
    }

    /** Whoever sends a long body must not hide what failed, so the exception of an entry does not share its items. */
    #[Test]
    #[Group('fail-closed')]
    public function theExceptionOfAnEntryIsWrittenAfterTenThousandItems(): void
    {
        $exception = new \RuntimeException('Card declined');
        $written = new ContextNormalizer()->normalize(['exception' => $exception]);
        self::assertIsArray($written);
        $list = range(1, 9_998);
        $form = array_combine(array_map(static fn(int $i): string => "k{$i}", range(1, 10_000)), range(1, 10_000));

        $contexts = [
            'its frames do not fit' => [['list' => $list, 'exception' => $exception], ['list' => $list] + $written],
            'nothing fits' => [['list' => [...$list, 0, 0], 'exception' => $exception], ['list' => [...$list, 0, '[max items reached]']] + $written],
            'its name comes too late' => [$form + ['cut' => 'x', 'exception' => $exception, 'dropped' => 'y'], $form + ['cut' => '[max items reached]'] + $written],
            'a body has one of its own' => [['list' => [...$list, 0], 'body' => ['exception' => $exception]], ['list' => [...$list, 0], 'body' => '[max items reached]']],
        ];

        foreach ($contexts as $name => [$context, $expected]) {
            self::assertSame($expected, new ContextNormalizer()->normalize($context), $name);
        }

        // It is one level deep there too: with this depth, its frames are left out in both.
        $flat = new ContextNormalizer(maxDepth: 1);
        $written = $flat->normalize(['exception' => $exception]);
        self::assertIsArray($written);
        self::assertSame($form + $written, $flat->normalize($form + ['exception' => $exception]));
    }

    #[Test]
    public function theCausesOfAnExceptionAndTheirFramesAreItemsToo(): void
    {
        $exception = new \RuntimeException('Card declined', previous: new \LogicException('No funds'));
        // The list and the exception, its cause, and the frames of both.
        $items = 3 + 2 * count($exception->getTrace());

        foreach ([10_000 => false, 10_001 => true] as $total => $cut) {
            $record = (string) json_encode(new ContextNormalizer()->normalize(['list' => range(1, $total - $items), 'error' => $exception]));

            self::assertSame($cut, str_contains($record, '[max items reached]'), "{$total} items");
        }
    }

    /** A record never leaves out a field without saying so, also when the limit falls on the exception, which is written anyway. */
    #[Test]
    #[Group('fail-closed')]
    public function theFieldAfterTheExceptionHasTheMarkWhenTheLimitFallsOnIt(): void
    {
        $failed = ['exception' => new \RuntimeException('Card declined')];
        $written = new ContextNormalizer()->normalize($failed);
        self::assertIsArray($written);
        $list = ['list' => range(1, 9_999)];
        $class = ['__class' => 'stdClass'];

        $contexts = [
            'fields follow it' => [$list + $failed + ['id' => 7, 'ip' => 'x'], $list + $written + ['id' => '[max items reached]']],
            'none follows it' => [$list + $failed, $list + $written],
            'only the class follows it' => [$list + $failed + $class, $class + $list + $written],
            'the limit falls on the field before it' => [['list' => range(1, 9_998), 'a' => 1, 'b' => 2] + $failed + ['id' => 7], ['list' => range(1, 9_998), 'a' => 1, 'b' => '[max items reached]'] + $written],
        ];

        foreach ($contexts as $name => [$context, $expected]) {
            self::assertSame($expected, new ContextNormalizer()->normalize($context), $name);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function theExceptionOfAnEntryHasTenThousandItemsToo(): void
    {
        $context = ['list' => range(1, 12_000), 'exception' => ['class' => 'x', 'password' => 'p', 'trace' => range(1, 12_000)]];

        self::assertSame(
            ['list' => [...range(1, 9_999), '[max items reached]'], 'exception' => ['class' => 'x', 'password' => 'p', 'trace' => [...range(1, 9_996), '[max items reached]']]],
            new ContextNormalizer()->normalize($context),
        );
    }

    /** A client can send such a map, with the name of a class that the application has loaded. */
    #[Test]
    #[Group('fail-closed')]
    public function theClassOfAMapIsNoItemHoweverLongTheMapIs(): void
    {
        $fields = array_combine(array_map(static fn(int $i): string => "k{$i}", range(1, 12_000)), range(1, 12_000));
        $written = ['__class' => 'stdClass'] + array_slice(array: $fields, offset: 0, length: 10_000) + ['k10001' => '[max items reached]'];
        $normalizer = new ContextNormalizer();

        self::assertSame($written, $normalizer->normalize(['__class' => 'stdClass'] + $fields));
        self::assertSame($written, $normalizer->normalize($fields + ['__class' => 'stdClass']), 'also where the class comes last');
        self::assertSame($written, $normalizer->normalize((object) $fields), 'as for the object itself');
    }

    #[Test]
    #[Group('fail-closed')]
    public function theFramesAndCausesOfExceptionsAreItemsToo(): void
    {
        $exception = new \RuntimeException('effect', 0, new \RuntimeException('cause'));
        $frames = count($exception->getTrace());
        self::assertGreaterThan(1, $frames);

        $normalizer = new ContextNormalizer();
        // The list and the exception are two items; what is left is one frame, or all frames and no cause.
        $oneFrame = $normalizer->normalize(['list' => range(1, 9_997), 'error' => $exception]);
        $noCause = $normalizer->normalize(['list' => range(1, 9_998 - $frames), 'error' => $exception]);
        self::assertIsArray($oneFrame);
        self::assertIsArray($oneFrame['error']);
        self::assertIsArray($oneFrame['error']['trace']);
        self::assertCount(2, $oneFrame['error']['trace']);
        self::assertSame('[max items reached]', $oneFrame['error']['trace'][1]);
        self::assertSame('[max items reached]', $oneFrame['error']['previous']);
        self::assertIsArray($noCause);
        self::assertIsArray($noCause['error']);
        self::assertIsArray($noCause['error']['trace']);
        self::assertCount($frames, $noCause['error']['trace']);
        self::assertSame('[max items reached]', $noCause['error']['previous']);

        $errors = $normalizer->normalize(array_fill(0, 5_000, $exception));
        self::assertIsArray($errors);
        // Besides its items, an exception writes its class, message, code, file and the keys of its trace.
        self::assertLessThan(80_000, count($errors, \COUNT_RECURSIVE));
    }

    #[Test]
    public function eachValueHasItsOwnItems(): void
    {
        $normalizer = new ContextNormalizer();
        $list = range(1, 10_000);

        self::assertSame($list, $normalizer->normalize($list));
        self::assertSame($list, $normalizer->normalize($list));
    }
}
