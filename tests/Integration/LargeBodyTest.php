<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Integration;

use KaririCode\Logging\Contract\Handler;
use KaririCode\Logging\Contract\Processor;
use KaririCode\Logging\Core\ChannelLogger;
use KaririCode\Logging\Core\Formatter\JsonFormatter;
use KaririCode\Logging\Core\Formatter\LineFormatter;
use KaririCode\Logging\Core\Formatter\LogfmtFormatter;
use KaririCode\Logging\Core\Handler\BufferedHandler;
use KaririCode\Logging\Core\Handler\StreamHandler;
use KaririCode\Logging\Core\Processor\ExceptionProcessor;
use KaririCode\Logging\Core\Processor\SanitizationProcessor;
use KaririCode\Logging\Core\Sink\NullSink;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Whoever sends a request chooses how many items its body has, so a log call must not take memory for all of them (CWE-770). */
final class LargeBodyTest extends TestCase
{
    /** A copy of so many items takes 8.4 MB in a list, and 18.9 MB with names. */
    private const int ITEMS = 300_000;

    /** What a log call may add to the memory of the request: most of it is the record, of up to 10,000 items. */
    private const int BYTES = 8_000_000;

    /** @return iterable<string, array{\Closure(): array<array-key, mixed>}> what json_decode() makes of such bodies */
    public static function bodies(): iterable
    {
        yield 'a list of empty arrays' => [static fn(): array => array_fill(0, self::ITEMS, [])];
        yield 'numbers as names' => [static fn(): array => array_fill(1, self::ITEMS, 1)];

        foreach (['sensitive names' => ['token', []], 'the name of a class' => ['k', ['__class' => \stdClass::class]]] as $kind => [$ending, $first]) {
            yield $kind => [static fn(): array => $first + array_fill_keys(array_map(static fn(int $i): string => $i . $ending, range(1, self::ITEMS)), 1)];
        }
    }

    /** @param \Closure(): array<array-key, mixed> $body */
    #[DataProvider('bodies')]
    #[Test]
    #[Group('fail-closed')]
    public function aLogCallTakesNoMemoryForAllTheItemsOfABody(\Closure $body): void
    {
        $array = $body();
        $object = (object) $body();

        self::assertLessThan(self::BYTES, self::added(['body' => $array], [new SanitizationProcessor()], new StreamHandler(new NullSink(), new JsonFormatter())));
        self::assertLessThan(self::BYTES, self::added(['body' => $array], [], new BufferedHandler(new StreamHandler(new NullSink(), new LogfmtFormatter()))));
        self::assertLessThan(self::BYTES, self::added(['body' => $object], [], new StreamHandler(new NullSink(), new LogfmtFormatter())));
        self::assertLessThan(self::BYTES, self::added(['body' => $object], [new SanitizationProcessor(['iban'])], new BufferedHandler(new StreamHandler(new NullSink(), new JsonFormatter()))));
        self::assertLessThan(self::BYTES, self::added(['exception' => new \RuntimeException('x')] + $array, [new ExceptionProcessor(), new SanitizationProcessor()], new StreamHandler(new NullSink(), new JsonFormatter())), 'the body is the context, with an exception');
    }

    /** A message can name a field that the client sent, and the name can repeat a placeholder. */
    #[Test]
    #[Group('fail-closed')]
    public function aMessageDoesNotRepeatALongValueAsOftenAsAClientAsks(): void
    {
        $body = ['name' => str_repeat('x', 20_000), str_repeat('{name}', 3_000) => 1];

        self::assertLessThan(self::BYTES, self::added(
            context: $body,
            processors: [new SanitizationProcessor()],
            handler: new StreamHandler(new NullSink(), new LineFormatter(interpolate: true)),
            message: 'Unknown field ' . array_key_last($body),
        ));
    }

    /** To the reader of a message, each small object of a JSON body is a placeholder with a name of its own. */
    #[Test]
    #[Group('fail-closed')]
    public function theNamesThatNothingFillsTakeNoMemory(): void
    {
        self::assertLessThan(self::BYTES, self::added(
            context: ['id' => 7],
            processors: [new SanitizationProcessor()],
            handler: new StreamHandler(new NullSink(), new LineFormatter(interpolate: true)),
            message: 'Invalid body: [{"i":' . implode('},{"i":', range(100_000, 200_000)) . '}]',
        ));
    }

    /**
     * @param array<array-key, mixed> $context
     * @param list<Processor>         $processors
     */
    private static function added(array $context, array $processors, Handler $handler, string $message = 'Request'): int
    {
        $logger = new ChannelLogger(channel: 'app', handlers: [$handler], processors: $processors);
        $before = memory_get_usage();
        memory_reset_peak_usage();

        $logger->info($message, $context);
        $logger->close();

        return memory_get_peak_usage() - $before;
    }
}
