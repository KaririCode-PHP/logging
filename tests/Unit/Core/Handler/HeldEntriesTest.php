<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Core\Handler;

use KaririCode\Logging\Contract\Formatter;
use KaririCode\Logging\Core\ChannelLogger;
use KaririCode\Logging\Core\Formatter\ContextNormalizer;
use KaririCode\Logging\Core\Formatter\JsonFormatter;
use KaririCode\Logging\Core\Formatter\LineFormatter;
use KaririCode\Logging\Core\Formatter\LogfmtFormatter;
use KaririCode\Logging\Core\Handler\BufferedHandler;
use KaririCode\Logging\Core\Handler\StreamHandler;
use KaririCode\Logging\Core\Processor\SanitizationProcessor;
use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Exception\DeliveryException;
use KaririCode\Logging\Exception\LogCode;
use KaririCode\Logging\Tests\Unit\Double\Entries;
use KaririCode\Logging\Tests\Unit\Double\RandomContext;
use KaririCode\Logging\Tests\Unit\Double\RecordingHandler;
use KaririCode\Logging\Tests\Unit\Double\RecordingSink;
use KaririCode\Logging\Tests\Unit\Double\Text;
use KaririCode\Logging\Tests\Unit\Double\Unreadable;
use KaririCode\Logging\ValueObject\LogEntry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** A buffer delays the write of an entry and changes nothing else: the record is the one of the log call (ADR-011). */
final class HeldEntriesTest extends TestCase
{
    /** @return iterable<string, array{Formatter}> */
    public static function formatters(): iterable
    {
        yield 'json' => [new JsonFormatter()];
        yield 'json with wider limits' => [new JsonFormatter(new ContextNormalizer(maxDepth: 20, maxStringLength: 50_000))];
        yield 'json with narrower limits' => [new JsonFormatter(new ContextNormalizer(maxDepth: 2, maxStringLength: 60))];
        yield 'line with its placeholders filled' => [new LineFormatter(interpolate: true)];
        yield 'logfmt' => [new LogfmtFormatter()];
    }

    #[DataProvider('formatters')]
    #[Test]
    #[Group('fail-closed')]
    public function whatTheApplicationChangesAfterTheCallIsNotWritten(Formatter $formatter): void
    {
        $count = 1;
        $address = ['city' => 'Recife'];
        $due = new \DateTime('2026-12-31T10:00:00Z');
        $order = (object) ['status' => 'pending', 'lines' => [['sku' => 'a']]];
        $entry = Entries::at(
            message: 'Order {status} at {due}',
            context: ['address' => &$address, 'request' => ['count' => &$count], 'due' => $due, 'order' => $order],
            extra: ['worker' => ['jobs' => &$count, 'order' => $order]],
        );
        $asLogged = $formatter->format($entry);
        $sink = new RecordingSink();
        $buffered = new BufferedHandler(new StreamHandler($sink, $formatter));

        self::assertTrue($buffered->handle($entry));
        $count = 2;
        $address['city'] = 'Olinda';
        $address['password'] = 'added later';
        $due->modify('+1 year');
        $order->status = 'paid';
        $order->lines[] = ['sku' => 'b'];

        self::assertTrue($buffered->flush());
        self::assertSame([$asLogged], $sink->writes);
    }

    /** The redaction ran in the log call, so what it did not see must not reach the record. */
    #[DataProvider('formatters')]
    #[Test]
    #[Group('fail-closed')]
    public function aSecretAddedAfterTheRedactionIsNotWritten(Formatter $formatter): void
    {
        $secret = bin2hex(random_bytes(16));
        $form = ['name' => 'Ana'];
        $account = new \stdClass();
        $account->bank = 'KB';
        $sink = new RecordingSink();
        $logger = new ChannelLogger(
            channel: 'app',
            handlers: [new BufferedHandler(new StreamHandler($sink, $formatter))],
            processors: [new SanitizationProcessor(['iban'])],
        );

        $logger->info('Signed up', ['form' => &$form, 'account' => $account]);
        $form['password'] = $secret;
        $account->iban = $secret;
        $logger->close();

        self::assertCount(1, $sink->writes);
        self::assertStringContainsString('Ana', $sink->writes[0]);
        self::assertStringNotContainsString($secret, $sink->writes[0]);
    }

    #[Test]
    #[Group('fail-closed')]
    public function theReportOfALossHasTheDataOfTheCall(): void
    {
        $status = 'pending';
        $customer = (object) ['name' => 'Ana'];
        $lost = [];
        $logger = new ChannelLogger(
            channel: 'app',
            handlers: [new BufferedHandler(new RecordingHandler(result: false))],
            onFailure: static function (DeliveryException $failure, ?LogEntry $entry) use (&$lost): void {
                $lost[] = $entry?->context;
            },
        );

        $logger->info('Paid', ['status' => &$status, 'customer' => $customer]);
        $status = 'changed';
        $customer->password = 'added later';
        $logger->close();

        self::assertSame([['status' => 'pending', 'customer' => ['__class' => 'stdClass', 'name' => 'Ana']]], $lost);
    }

    /** Specification §19.3: the property over generated contexts, not only over the examples above. */
    #[DataProvider('formatters')]
    #[Test]
    public function aHeldEntryGivesTheRecordOfTheCallForAnyContext(Formatter $formatter): void
    {
        foreach (range(1, 60) as $seed) {
            $entry = Entries::at(
                message: 'Charged {id} for {name}: {exception}',
                context: RandomContext::of($seed, 6),
                extra: ['worker' => RandomContext::of($seed + 1_000, 3)],
            );
            $sink = new RecordingSink();
            $buffered = new BufferedHandler(new StreamHandler($sink, $formatter));

            $buffered->handle($entry);
            $buffered->close();

            self::assertSame([self::withoutMarkers($formatter->format($entry))], array_map(self::withoutMarkers(...), $sink->writes), 'seed ' . $seed);
        }
    }

    /** @return iterable<string, array{array<array-key, mixed>, bool}> */
    public static function largeContexts(): iterable
    {
        $users = array_map(static fn(int $id): object => (object) ['id' => $id, 'friends' => []], range(1, 9));

        foreach ($users as $user) {
            $user->friends = array_values(array_filter($users, static fn(object $other): bool => $other !== $user));
        }

        yield 'fewer items than the limit at nine levels, more at thirty-two' => [['user' => $users[0]], false];
        yield 'fewer items than the limit without the classes of the objects' => [['rows' => self::rows(4_900)], false];
        yield 'more items than the limit' => [['rows' => self::rows(5_100), 'last' => 'x'], true];

        $redacted = ['__class' => \stdClass::class, 'token' => '***'];

        yield 'fewer items than the limit without the classes of redacted objects' => [['rows' => array_fill(0, 4_999, $redacted)], false];
        yield 'more items than the limit in redacted objects' => [['rows' => array_fill(0, 5_000, $redacted), 'last' => 'x'], true];

        $failed = (object) ['id' => 1, 'error' => new \RuntimeException('Card declined')];
        // Three items for the element and the two properties, and one for each frame.
        $fit = intdiv(9_999, 3 + count($failed->error->getTrace()));

        yield 'fewer items than the limit without the fields of the exceptions in objects' => [['rows' => array_fill(0, $fit, $failed)], false];
        yield 'more items than the limit in objects that hold an exception' => [['rows' => array_fill(0, $fit + 1, $failed), 'last' => 'x'], true];
        yield 'an object that builds a long text, at many places' => [['rows' => array_fill(0, 30, new Text(1_000_000)), 'last' => 'x'], false];

        yield 'an exception whose frames do not fit any more' => [['rows' => self::rows(4_998), 'exception' => $failed->error], false];
        yield 'an exception where the limit falls' => [['list' => range(1, 9_999), 'exception' => $failed->error, 'id' => 7, 'ip' => 'x'], true];
        yield 'an exception after more items than the limit' => [['list' => range(1, 10_000), 'exception' => $failed->error], true];
        yield 'an exception after more fields than the limit' => [range(1, 10_001) + ['exception' => $failed->error], true];
    }

    /** @param array<array-key, mixed> $context */
    #[DataProvider('largeContexts')]
    #[Test]
    #[Group('fail-closed')]
    public function aLargeContextIsCutWhereTheFormatterCutsIt(array $context, bool $cut): void
    {
        $sink = new RecordingSink();
        $buffered = new BufferedHandler(new StreamHandler($sink));
        $asLogged = new JsonFormatter()->format(Entries::at(context: $context));

        $buffered->handle(Entries::at(context: $context));
        $buffered->close();

        self::assertSame($cut, str_contains($asLogged, '[max items reached]'));
        self::assertSame([$asLogged], $sink->writes);
    }

    #[Test]
    public function theTargetGetsEveryEntryInOneShapeWhateverMadeTheBufferWrite(): void
    {
        $target = new RecordingHandler();
        $buffered = new BufferedHandler($target);
        $context = ['order' => (object) ['id' => 7]];

        $buffered->handle(Entries::at(level: LogLevel::Info, context: $context));
        $buffered->handle(Entries::at(level: LogLevel::Error, context: $context));

        $data = ['order' => ['__class' => 'stdClass', 'id' => 7]];
        self::assertSame([$data, $data], array_map(static fn(LogEntry $entry): array => $entry->context, $target->entries));
    }

    #[Test]
    #[Group('fail-closed')]
    public function anEntryThatCannotBeReadIsReportedWithItsCauseAndNotHeld(): void
    {
        $cause = new \RuntimeException('the ledger is closed');
        $failures = [];
        $buffered = new BufferedHandler(new RecordingHandler());
        $logger = new ChannelLogger(channel: 'app', handlers: [$buffered], onFailure: static function (DeliveryException $failure) use (&$failures): void {
            $failures[] = $failure;
        });

        $logger->info('Paid', ['balance' => new Unreadable($cause)]);
        $logger->info('Sent');

        self::assertCount(1, $failures);
        self::assertSame(LogCode::HandlerFailed, $failures[0]->errorCode);
        self::assertSame($cause, $failures[0]->getPrevious());
        self::assertCount(1, $buffered);
    }

    #[Test]
    #[Group('fail-closed')]
    public function anErrorThatCannotBeReadStillWritesTheEntriesBeforeIt(): void
    {
        $target = new RecordingHandler();
        $buffered = new BufferedHandler($target);

        $buffered->handle(Entries::at(message: 'Card read'));
        $written = $buffered->handle(Entries::at(level: LogLevel::Error, message: 'Refused', context: [new Unreadable(new \RuntimeException('x'))]));

        self::assertFalse($written);
        self::assertSame(['Card read'], $target->messages());
    }

    #[Test]
    public function aHeldEntryKeepsNoObjectOfTheApplicationAlive(): void
    {
        $connection = new \stdClass();
        $seen = \WeakReference::create($connection);
        $buffered = new BufferedHandler(new RecordingHandler());

        $buffered->handle(Entries::at(context: ['connection' => $connection, 'retry' => static fn(): object => $connection]));
        unset($connection);

        self::assertCount(1, $buffered);
        self::assertNull($seen->get());
    }

    /** @return list<object> */
    private static function rows(int $count): array
    {
        return array_map(static fn(int $id): object => (object) ['id' => $id], range(1, $count));
    }

    /**
     * One level below the last one of its formatter, a redacted value of a held object reads "[max depth reached]"
     * instead of its marker. Neither shows the value, so the property leaves both markers out.
     */
    private static function withoutMarkers(string $record): string
    {
        return str_replace(['"[max depth reached]"', '"***"', '***', '"[card]"', '[card]'], '', $record);
    }
}
