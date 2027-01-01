<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Core\Handler;

use KaririCode\Logging\Core\Handler\EntryCopier;
use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Exception\LogCode;
use KaririCode\Logging\Tests\Unit\Double\Customer;
use KaririCode\Logging\Tests\Unit\Double\Entries;
use KaririCode\Logging\Tests\Unit\Double\Text;
use KaririCode\Logging\Tests\Unit\Double\Unreadable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class EntryCopierTest extends TestCase
{
    #[Test]
    #[Group('fail-closed')]
    public function theCopyHoldsTheValuesOfReferencesAndTheDataOfObjects(): void
    {
        $count = 1;
        $tags = ['new', ['vip' => &$count]];
        $customer = new Customer(name: 'Ana', taxId: '123.456.789-09', card: '4111');
        $customer->referrer = $customer;

        $copy = new EntryCopier()->copyOf(Entries::at(context: ['tags' => &$tags, 'customer' => $customer], extra: ['jobs' => &$count]));
        $count = 2;
        $tags[] = 'changed';
        $customer->name = 'Bia';

        self::assertSame(
            [
                'tags' => ['new', ['vip' => 1]],
                'customer' => ['__class' => Customer::class, 'referrer' => '[circular ' . Customer::class . ']', 'name' => 'Ana', 'taxId' => '***', 'card' => '[card]'],
            ],
            $copy->context,
        );
        self::assertSame(['jobs' => 1], $copy->extra);
    }

    #[Test]
    public function theCallerKeepsItsVariablesItsObjectsAndItsEntry(): void
    {
        $count = 1;
        $customer = new Customer(name: 'Ana', taxId: 'x', card: 'y');
        $entry = Entries::at(context: ['count' => &$count, 'customer' => $customer])->withTrace(Entries::trace());

        $copy = new EntryCopier()->copyOf($entry);

        self::assertSame(['count' => 1, 'customer' => $customer], $entry->context);
        self::assertSame('x', $customer->taxId);
        self::assertSame(
            [$entry->level, $entry->message, $entry->channel, $entry->timestamp, $entry->trace],
            [$copy->level, $copy->message, $copy->channel, $copy->timestamp, $copy->trace],
        );
    }

    /** An enum never changes, a date is a copy, and a handler of the application may look for the exception (PSR-3 §1.3). */
    #[Test]
    public function exceptionsEnumsAndDatesStayWhatTheyAre(): void
    {
        $exception = new \RuntimeException('Card declined');
        $due = new \DateTime('2026-12-31T10:00:00Z');

        $context = new EntryCopier()->copyOf(Entries::at(context: [
            'exception' => $exception,
            'errors' => [$exception],
            'level' => LogLevel::Info,
            'code' => LogCode::UnknownLevel,
            'due' => $due,
        ]))->context;

        self::assertSame([$exception, [$exception], LogLevel::Info, LogCode::UnknownLevel], [$context['exception'], $context['errors'], $context['level'], $context['code']]);
        self::assertEquals($due, $context['due']);
        self::assertNotSame($due, $context['due']);
    }

    /** Written as data, an exception would cost a record more items than in the log call. */
    #[Test]
    public function exceptionsEnumsAndDatesInsideAnObjectStayWhatTheyAreToo(): void
    {
        $exception = new \RuntimeException('Card declined');
        $due = new \DateTime('2026-12-31T10:00:00Z');
        $charge = (object) ['errors' => [$exception], 'error' => $exception, 'level' => LogLevel::Info, 'due' => $due];

        $copy = new EntryCopier()->copyOf(Entries::at(context: ['charge' => $charge]))->context['charge'];

        self::assertIsArray($copy);
        self::assertSame(['__class', 'errors', 'error', 'level', 'due'], array_keys($copy));
        self::assertSame([[$exception], $exception, LogLevel::Info], [$copy['errors'], $copy['error'], $copy['level']]);
        self::assertEquals($due, $copy['due']);
        self::assertNotSame($due, $copy['due']);
    }

    #[Test]
    public function valuesWithATextOfTheirOwnBecomeIt(): void
    {
        $open = fopen('php://memory', 'r');
        self::assertIsResource($open);

        $copy = new EntryCopier()->copyOf(Entries::at(context: [new \SplFileInfo('/var/log/app.log'), static fn(): int => 1, $open, [], null, 1.5]));
        fclose($open);

        self::assertSame(['/var/log/app.log', 'Closure', 'resource(stream)', [], null, 1.5], $copy->context);
    }

    /** An object may build its text again at each place, so what does not fit is cut as a formatter cuts it by default (CWE-770). */
    #[Test]
    #[Group('fail-closed')]
    public function theTextsThatObjectsGiveStayWholeUpToEightMegabytes(): void
    {
        $cut = 10_000 + strlen('...[truncated]');

        self::assertSame([7_999_999], self::lengths([new Text(7_999_999)]));
        self::assertSame([$cut], self::lengths([new Text(8_000_000)]));
        self::assertSame([3_999_999, 3_999_999], self::lengths([new Text(3_999_999), new Text(3_999_999)]));
        self::assertSame([4_000_000, $cut], self::lengths([new Text(4_000_000), new Text(4_000_000)]));
    }

    /** Where the texts take the place of the items, the context is read again, with the texts cut and without counting them. */
    #[Test]
    #[Group('fail-closed')]
    public function theTextsOfObjectsLeaveOutNoItem(): void
    {
        $cut = 10_000 + strlen('...[truncated]');

        self::assertSame([$cut, 1, 20_000], self::lengths([new Text(7_999_999), 'x', str_repeat('y', 20_000)]));
        self::assertSame([...array_fill(0, 2_000, $cut), 1], self::lengths([...array_fill(0, 2_000, new Text(20_000)), 'x']));
    }

    #[Test]
    public function stringsAreLeftToTheFormatterToCut(): void
    {
        $long = str_repeat('é', 20_000);

        $copy = new EntryCopier()->copyOf(Entries::at(context: ['text' => $long, 'form' => (object) ['text' => $long]]));

        self::assertSame(['text' => $long, 'form' => ['__class' => 'stdClass', 'text' => $long]], $copy->context);
    }

    #[Test]
    #[Group('fail-closed')]
    public function arraysAreHeldThirtyTwoLevelsDeep(): void
    {
        $nested = ['leaf' => 'value', 'none' => null];

        for ($i = 1; $i < 32; ++$i) {
            $nested = ['level' => $nested];
        }

        $copy = new EntryCopier()->copyOf(Entries::at(context: ['root' => $nested]));
        $deeper = new EntryCopier()->copyOf(Entries::at(context: ['root' => ['level' => $nested]]));

        self::assertSame(['root' => $nested], $copy->context);
        self::assertStringEndsWith('{"level":"[max depth reached]"' . str_repeat('}', 33), json_encode($deeper->context, \JSON_THROW_ON_ERROR));
    }

    /** @return iterable<string, array{\Closure(?object): object}> how to make an object that holds another one, or none */
    public static function objectsThatHoldOthers(): iterable
    {
        yield 'what json_decode() makes' => [static fn(?object $held): object => (object) ['level' => $held]];
        yield 'of a class' => [static function (?object $held): object {
            $customer = new Customer(name: 'Ana', taxId: 'x', card: 'y');
            $customer->referrer = $held instanceof Customer ? $held : null;

            return $customer;
        }];
    }

    /** @param \Closure(?object): object $holding */
    #[DataProvider('objectsThatHoldOthers')]
    #[Test]
    #[Group('fail-closed')]
    public function objectsAreHeldThirtyTwoLevelsDeep(\Closure $holding): void
    {
        $nested = $holding(null);

        for ($i = 1; $i < 32; ++$i) {
            $nested = $holding($nested);
        }

        $copy = new EntryCopier()->copyOf(Entries::at(context: ['root' => $nested]));
        $deeper = new EntryCopier()->copyOf(Entries::at(context: ['root' => $holding($nested)]));

        self::assertSame(32, substr_count(serialize($copy->context), '__class'));
        self::assertStringNotContainsString('[max depth reached]', serialize($copy->context));
        self::assertSame(32, substr_count(serialize($deeper->context), '__class'));
        self::assertStringContainsString('[max depth reached]', serialize($deeper->context));
    }

    #[Test]
    #[Group('fail-closed')]
    public function tenThousandItemsAreHeldAndTheRestIsLeftOut(): void
    {
        $list = range(1, 9_998);
        $whole = ['a' => 1, 'list' => $list];

        $copy = new EntryCopier()->copyOf(Entries::at(context: $whole, extra: $whole));
        $cut = new EntryCopier()->copyOf(Entries::at(context: $whole + ['b' => 2, 'c' => 3]));

        self::assertSame($whole, $copy->context);
        self::assertSame($whole, $copy->extra, 'the extra fields have their own items');
        self::assertSame($whole + ['b' => '[max items reached]'], $cut->context);
    }

    #[Test]
    public function tenThousandItemsAreHeldWithTheirDeepestLevels(): void
    {
        $nested = 'value';

        for ($i = 0; $i < 12; ++$i) {
            $nested = ['level' => $nested];
        }

        // Twelve items for the levels, and the key and the elements of the list.
        $context = $nested + ['list' => range(1, 9_987)];

        self::assertSame($context, new EntryCopier()->copyOf(Entries::at(context: $context))->context);
    }

    /** Below nine levels most formatters write nothing, so what is there must not take the place of what they write. */
    #[Test]
    public function aContextOverTheLimitIsReadAsDeepAsAFormatterWritesByDefault(): void
    {
        $deep = range(1, 6_000);
        $fits = range(1, 100);

        for ($i = 0; $i < 9; ++$i) {
            $deep = ['level' => $deep];
            $fits = ['level' => $fits];
        }

        $context = new EntryCopier()->copyOf(Entries::at(context: ['first' => $deep, 'second' => $deep, 'last' => 'x']))->context;

        self::assertSame(['first', 'second', 'last'], array_keys($context));
        self::assertSame('x', $context['last']);
        self::assertSame(2, substr_count((string) json_encode($context, \JSON_THROW_ON_ERROR), '[max depth reached]'));
        self::assertSame(['fits' => $fits], new EntryCopier()->copyOf(Entries::at(context: ['fits' => $fits]))->context);
    }

    #[Test]
    public function anExceptionStaysWhatItIsInAContextOverTheLimitToo(): void
    {
        $exception = new \RuntimeException('Card declined');

        $context = new EntryCopier()->copyOf(Entries::at(context: ['charge' => (object) ['error' => $exception], 'list' => range(1, 10_000)]))->context;

        self::assertSame(['__class' => 'stdClass', 'error' => $exception], $context['charge']);
        self::assertIsArray($context['list']);
        self::assertSame('[max items reached]', end($context['list']));
    }

    #[Test]
    #[Group('fail-closed')]
    public function arraysThatReferToThemselvesAndObjectsThatShareOthersHaveAnEnd(): void
    {
        $order = ['id' => 1];
        $order['order'] = &$order;
        $node = (object) ['id' => 1];

        for ($i = 0; $i < 25; ++$i) {
            $node = (object) ['left' => $node, 'right' => $node];
        }

        $copy = new EntryCopier()->copyOf(Entries::at(context: ['order' => &$order], extra: ['node' => $node]));

        self::assertSame(1, substr_count((string) json_encode($copy->context, \JSON_THROW_ON_ERROR), '[max depth reached]'));
        self::assertLessThan(20_100, count($copy->extra, \COUNT_RECURSIVE));
    }

    #[Test]
    public function aValueThatCannotBeReadIsNotHidden(): void
    {
        $cause = new \RuntimeException('the ledger is closed');

        $this->expectExceptionObject($cause);

        new EntryCopier()->copyOf(Entries::at(context: ['balance' => new Unreadable($cause)]));
    }

    /**
     * @param list<string|Text> $texts
     *
     * @return list<int> the lengths of the texts in the copy of a context that holds them
     */
    private static function lengths(array $texts): array
    {
        $lengths = [];

        foreach (new EntryCopier()->copyOf(Entries::at(context: $texts))->context as $text) {
            self::assertIsString($text);
            $lengths[] = strlen($text);
        }

        return $lengths;
    }
}
