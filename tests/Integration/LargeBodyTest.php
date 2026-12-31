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

    /** @return iterable<string, array{\Closure(): string}> */
    public static function bodies(): iterable
    {
        yield 'a list of empty arrays' => [static fn(): string => '[' . str_repeat('[],', self::ITEMS) . '0]'];

        foreach (['names' => 'k%d', 'numbers as names' => '%d', 'sensitive names' => '%dtoken'] as $kind => $name) {
            yield $kind => [static fn(): string => '{' . implode(',', array_map(static fn(int $i): string => sprintf('"' . $name . '":1', $i), range(1, self::ITEMS))) . '}'];
        }

        yield 'the name of a class' => [static fn(): string => '{"__class":"stdClass",' . implode(',', array_map(static fn(int $i): string => sprintf('"k%d":1', $i), range(1, self::ITEMS))) . '}'];
    }

    /** @param \Closure(): string $body */
    #[DataProvider('bodies')]
    #[Test]
    #[Group('fail-closed')]
    public function aLogCallTakesNoMemoryForAllTheItemsOfABody(\Closure $body): void
    {
        $json = $body();
        $array = json_decode($json, true);
        $object = json_decode($json);

        self::assertIsArray($array);
        self::assertLessThan(self::BYTES, self::added(['body' => $array], [new SanitizationProcessor()], new StreamHandler(new NullSink(), new JsonFormatter())));
        self::assertLessThan(self::BYTES, self::added(['body' => $array], [], new BufferedHandler(new StreamHandler(new NullSink(), new LogfmtFormatter()))));
        self::assertLessThan(self::BYTES, self::added(['body' => $object], [], new StreamHandler(new NullSink(), new LogfmtFormatter())));
        self::assertLessThan(self::BYTES, self::added(['body' => $object], [new SanitizationProcessor(['iban'])], new BufferedHandler(new StreamHandler(new NullSink(), new JsonFormatter()))));
        self::assertLessThan(self::BYTES, self::added($array, [], new StreamHandler(new NullSink(), new LineFormatter(interpolate: true))), 'the body is the context');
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

    /**
     * @param array<array-key, mixed> $context
     * @param list<Processor>         $processors
     */
    private static function added(array $context, array $processors, Handler $handler, string $message = 'Request {k1}'): int
    {
        $logger = new ChannelLogger(channel: 'app', handlers: [$handler], processors: $processors);
        $before = memory_get_usage();
        memory_reset_peak_usage();

        $logger->info($message, $context);
        $logger->close();

        return memory_get_peak_usage() - $before;
    }
}
