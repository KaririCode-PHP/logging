<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Core\Handler;

use KaririCode\Logging\Core\Handler\EntryCopier;
use KaririCode\Logging\Core\Handler\EntrySize;
use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Tests\Unit\Double\Entries;
use KaririCode\Logging\ValueObject\LogEntry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The size by which a buffer decides that its entries are enough (ADR-011). */
final class EntrySizeTest extends TestCase
{
    /** @return iterable<string, array{LogEntry, int}> an entry without context takes 800 bytes and its message */
    public static function entries(): iterable
    {
        yield 'a message alone' => [Entries::at(message: 'Paid'), 804];
        yield 'numbers, booleans and null take no more than their array' => [Entries::at(message: '', context: [1, 2.5, true, null]), 800];
        yield 'five fields still fit in a small array' => [Entries::at(message: '', context: [1, 2, 3, 4, 5]), 800];
        yield 'six do not' => [Entries::at(message: '', context: [1, 2, 3, 4, 5, 6]), 880];
        yield 'a name and a text take their length' => [Entries::at(message: '', context: ['name' => 'Ana', 7 => 'x']), 808];
        yield 'an array takes its own size' => [Entries::at(message: '', context: ['a' => ['b' => ['cd']]]), 1_604];
        yield 'an enum and a date take that of a small array each' => [Entries::at(message: '', context: [LogLevel::Info, new \DateTimeImmutable()]), 1_600];
        yield 'the extra fields count like the context' => [Entries::at(message: '', extra: ['host' => 'web-1', 'ids' => [1, 2, 3, 4, 5, 6]]), 1_292];
    }

    #[DataProvider('entries')]
    #[Test]
    public function addsUpWhatAnEntryHolds(LogEntry $entry, int $bytes): void
    {
        self::assertSame($bytes, EntrySize::of($entry));
    }

    #[Test]
    public function anExceptionCountsWithItsMessageItsCausesItsFramesAndTheTextsAmongTheArguments(): void
    {
        $setting = ini_set('zend.exception_ignore_args', '1');
        self::assertIsString($setting);

        try {
            $without = new \RuntimeException('Card declined');
            ini_set('zend.exception_ignore_args', '0');
            $fail = static fn(mixed $argument, ?\Throwable $cause = null): \Throwable => new \RuntimeException('Card declined', previous: $cause);
            [$plain, $text, $list, $caused, $deeper] = [$fail(null), $fail('12345'), $fail(['12345']), $fail(null, $without), (static fn(): \Throwable => $fail(null))()];
        } finally {
            ini_set('zend.exception_ignore_args', $setting);
        }

        // Without arguments, only the frame of an included file has a text: its path.
        $paths = array_sum(array_map(static fn(array $frame): int => array_sum(array_map(strlen(...), array_filter($frame['args'] ?? [], is_string(...)))), $without->getTrace()));

        self::assertSame(400 + 13 + 400 * count($without->getTrace()) + $paths, self::sizeOf($without));
        self::assertSame(self::sizeOf($plain) + 5, self::sizeOf($text));
        self::assertSame(self::sizeOf($plain), self::sizeOf($list), 'the arrays that it holds do not count');
        self::assertSame(self::sizeOf($plain) + self::sizeOf($without), self::sizeOf($caused));
        self::assertSame(self::sizeOf($plain) + 400, self::sizeOf($deeper));
    }

    /** @return iterable<string, array{mixed}> */
    public static function values(): iterable
    {
        yield 'small objects' => [array_map(static fn(int $id): object => (object) ['id' => $id], range(1, 4_900))];
        yield 'a map of numbers' => [array_combine(array_map(static fn(int $id): string => 'k' . $id, range(1, 4_097)), range(1, 4_097))];
        yield 'dates' => [array_map(static fn(int $day): \DateTimeImmutable => new \DateTimeImmutable()->setDate(2026, 1, $day), range(1, 2_000))];
        yield 'a text that an object builds' => [new class implements \Stringable {
            #[\Override]
            public function __toString(): string
            {
                return str_repeat('x', 500_000);
            }
        }];
    }

    #[DataProvider('values')]
    #[Test]
    public function isNearTheMemoryThatACopyTakes(mixed $value): void
    {
        $entry = Entries::at(context: ['value' => $value]);
        $copier = new EntryCopier();
        // The first copy also loads the classes.
        $copier->copyOf($entry);
        $before = memory_get_usage();

        $copy = $copier->copyOf($entry);

        $memory = memory_get_usage() - $before;
        self::assertGreaterThan(0.5 * $memory, EntrySize::of($copy));
        self::assertLessThan(4 * $memory, EntrySize::of($copy));
    }

    /** What the exception adds to an entry of 800 bytes. */
    private static function sizeOf(\Throwable $throwable): int
    {
        return EntrySize::of(Entries::at(message: '', context: [$throwable])) - 800;
    }
}
