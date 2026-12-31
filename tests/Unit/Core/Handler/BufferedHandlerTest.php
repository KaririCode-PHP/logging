<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Core\Handler;

use KaririCode\Logging\Contract\Handler;
use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Exception\ConfigurationException;
use KaririCode\Logging\Exception\DeliveryException;
use KaririCode\Logging\Exception\LogCode;
use KaririCode\Logging\Core\Handler\BufferedHandler;
use KaririCode\Logging\Core\Processor\SanitizationProcessor;
use KaririCode\Logging\Tests\Unit\Double\Entries;
use KaririCode\Logging\Tests\Unit\Double\RecordingHandler;
use KaririCode\Logging\ValueObject\LogEntry;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class BufferedHandlerTest extends TestCase
{
    #[Test]
    #[Group('fail-closed')]
    public function aHeldEntryKeepsTheDataAtTheTimeOfTheCall(): void
    {
        $target = new RecordingHandler();
        $buffered = new BufferedHandler($target);
        $customer = (object) ['name' => 'Ana', 'password' => 'private'];
        $fields = ['city' => 'Recife'];
        $count = 1;
        $entry = Entries::at(context: ['customer' => $customer, 'address' => &$fields], extra: ['request' => ['count' => &$count]]);
        $processed = (new SanitizationProcessor())->process($entry);

        self::assertTrue($buffered->handle($processed));
        $customer->name = 'Jo';
        $fields['password'] = 'added later';
        $count = 2;
        self::assertTrue($buffered->flush());

        $written = $target->entries[0];
        self::assertSame(['__class' => 'stdClass', 'name' => 'Ana', 'password' => '***'], $written->context['customer']);
        self::assertSame(['city' => 'Recife'], $written->context['address']);
        self::assertSame(['request' => ['count' => 1]], $written->extra);
        self::assertSame('private', $customer->password);
        self::assertSame($entry->timestamp, $written->timestamp);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aValueThatCannotBeReadIsNotHeld(): void
    {
        $buffered = new BufferedHandler(new RecordingHandler());
        $value = new class implements \Stringable {
            public function __toString(): string
            {
                throw new \RuntimeException('unreadable');
            }
        };

        self::assertFalse($buffered->handle(Entries::at(context: [$value])));
        self::assertCount(0, $buffered);
    }

    #[Test]
    public function aDeferredLossReportsTheDataThatWasHeld(): void
    {
        $buffered = new BufferedHandler(new RecordingHandler(result: false));
        $value = 'original';
        $lost = [];
        $buffered->handleDeferred(Entries::at(context: ['value' => &$value]), static function (DeliveryException $failure, LogEntry $entry) use (&$lost): void {
            $lost[] = $entry->context;
        });
        $value = 'changed';

        self::assertFalse($buffered->flush());
        self::assertSame([['value' => 'original']], $lost);
    }

    #[Test]
    public function holdsEntriesUntilTheBufferIsFull(): void
    {
        $target = new RecordingHandler();
        $buffered = new BufferedHandler(target: $target, bufferSize: 3);

        self::assertTrue($buffered->handle(Entries::at(message: 'one')));
        self::assertTrue($buffered->handle(Entries::at(message: 'two')));
        self::assertSame([], $target->entries);
        self::assertCount(2, $buffered);

        self::assertTrue($buffered->handle(Entries::at(message: 'three')));
        self::assertSame(['one', 'two', 'three'], $target->messages());
        self::assertCount(0, $buffered);
    }

    #[Test]
    public function aSeriousEntryWritesTheBufferWithIt(): void
    {
        $target = new RecordingHandler();
        $buffered = new BufferedHandler(target: $target, bufferSize: 100, flushLevel: LogLevel::Warning);

        $buffered->handle(Entries::at(level: LogLevel::Info, message: 'context'));
        $buffered->handle(Entries::at(level: LogLevel::Notice, message: 'more context'));
        self::assertSame([], $target->entries);

        $buffered->handle(Entries::at(level: LogLevel::Warning, message: 'warning'));
        self::assertSame(['context', 'more context', 'warning'], $target->messages());
    }

    #[Test]
    public function defaultsFlushOnErrorsAndAtFiftyEntries(): void
    {
        $target = new RecordingHandler();
        $buffered = new BufferedHandler(target: $target);

        $buffered->handle(Entries::at(level: LogLevel::Warning));
        self::assertSame([], $target->entries);
        $buffered->handle(Entries::at(level: LogLevel::Error));
        self::assertCount(2, $target->entries);

        for ($i = 0; $i < 49; ++$i) {
            $buffered->handle(Entries::at(level: LogLevel::Debug));
        }

        self::assertCount(2, $target->entries);
        $buffered->handle(Entries::at(level: LogLevel::Debug));
        self::assertCount(52, $target->entries);
    }

    #[Test]
    public function entriesTheTargetDoesNotWantAreNotHeld(): void
    {
        $target = new RecordingHandler(minimumLevel: LogLevel::Error);
        $buffered = new BufferedHandler(target: $target, bufferSize: 10);

        self::assertFalse($buffered->handle(Entries::at(level: LogLevel::Info)));
        self::assertFalse($buffered->isHandling(Entries::at(level: LogLevel::Info)));
        self::assertTrue($buffered->isHandling(Entries::at(level: LogLevel::Error)));
        self::assertCount(0, $buffered);
    }

    #[Test]
    public function flushWritesEveryEntryAndReportsAnyLoss(): void
    {
        $target = new RecordingHandler(result: false);
        $buffered = new BufferedHandler(target: $target, bufferSize: 10);
        $buffered->handle(Entries::at(message: 'one'));
        $buffered->handle(Entries::at(message: 'two'));

        self::assertFalse($buffered->flush());
        self::assertSame(['one', 'two'], $target->messages());
        self::assertTrue($buffered->flush(), 'an empty buffer has nothing to lose');
    }

    #[Test]
    public function flushGoesOnPastATargetThatThrows(): void
    {
        $target = new RecordingHandler(failure: new \RuntimeException('disk full'));
        $buffered = new BufferedHandler(target: $target, bufferSize: 10);
        $buffered->handle(Entries::at(message: 'one'));
        $buffered->handle(Entries::at(message: 'two'));

        self::assertFalse($buffered->flush());
        self::assertSame(['one', 'two'], $target->messages());
        self::assertCount(0, $buffered);
    }

    #[Test]
    public function aFlushTriggeredByAnEntryReportsItsResult(): void
    {
        $buffered = new BufferedHandler(target: new RecordingHandler(result: false), bufferSize: 1);

        self::assertFalse($buffered->handle(Entries::at()));
    }

    #[Test]
    public function oneLostEntryMakesTheFlushFailEvenIfLaterOnesAreWritten(): void
    {
        $flaky = new class implements Handler {
            /** @var list<string> */
            public array $written = [];

            #[\Override]
            public function handle(LogEntry $entry): bool
            {
                if ($entry->message === 'lost') {
                    return false;
                }

                $this->written[] = $entry->message;

                return true;
            }

            #[\Override]
            public function isHandling(LogEntry $entry): bool
            {
                return true;
            }

            #[\Override]
            public function close(): void {}
        };
        $buffered = new BufferedHandler(target: $flaky, bufferSize: 10);
        $buffered->handle(Entries::at(message: 'lost'));
        $buffered->handle(Entries::at(message: 'written'));

        self::assertFalse($buffered->flush());
        self::assertSame(['written'], $flaky->written);
    }

    #[Test]
    public function closeWritesTheBufferAndClosesTheTarget(): void
    {
        $target = new RecordingHandler();
        $buffered = new BufferedHandler(target: $target, bufferSize: 10);
        $buffered->handle(Entries::at(message: 'pending'));

        $buffered->close();

        self::assertSame(['pending'], $target->messages());
        self::assertSame(1, $target->closed);
    }

    #[Test]
    public function theBufferIsWrittenWhenTheHandlerGoesAway(): void
    {
        $target = new RecordingHandler();
        $buffered = new BufferedHandler(target: $target, bufferSize: 10);
        $buffered->handle(Entries::at(message: 'pending'));

        unset($buffered);

        self::assertSame(['pending'], $target->messages());
    }

    #[Test]
    public function aTargetThatThrowsDoesNotEscapeTheDestructor(): void
    {
        $target = new RecordingHandler(failure: new \RuntimeException('disk full'));
        $buffered = new BufferedHandler(target: $target, bufferSize: 10);
        $buffered->handle(Entries::at(message: 'pending'));

        unset($buffered);

        self::assertSame(['pending'], $target->messages());
    }

    #[Test]
    public function rejectsABufferSmallerThanOne(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(LogCode::InvalidSetting->value);
        $this->expectExceptionMessage('Invalid BufferedHandler setting');

        new BufferedHandler(target: new RecordingHandler(), bufferSize: 0);
    }

    #[Test]
    public function aBufferOfOneWritesEachEntry(): void
    {
        $target = new RecordingHandler();
        new BufferedHandler(target: $target, bufferSize: 1)->handle(Entries::at(level: LogLevel::Debug));

        self::assertCount(1, $target->entries);
    }
}
